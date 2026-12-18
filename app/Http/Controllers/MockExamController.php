<?php

namespace App\Http\Controllers;

use App\DataTransferObjects\ExternalQuestion;
use App\DataTransferObjects\QuestionSearchCriteria;
use App\Services\Billing\EntitlementService;
use App\Services\Questions\PastQuestionProviderRegistry;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

final class MockExamController
{
    public function index(Request $request, EntitlementService $entitlements, PastQuestionProviderRegistry $providers): View
    {
        $providerDefinitions = config('past_questions.providers', []);
        $activeSourceCount = collect($providerDefinitions)->filter(static fn (array $definition): bool => (bool) ($definition['enabled'] ?? false)
            && (bool) ($definition['rights_approved'] ?? false)
            && filled($definition['api_key'] ?? null))->count();

        $canStartMockExam = $entitlements->allows($request->user(), 'mock_exams');
        $blueprints = \App\Models\MockExamBlueprint::query()->with('sections.examSubject.subject')
            ->where('status', 'published')->orderBy('name')->limit(20)->get();
        $requestedExamType = strtolower((string) old('exam_type', $request->query('exam_type', '')));
        $selectedExamType = in_array($requestedExamType, ['jamb', 'waec', 'neco', 'post_utme', 'state'], true)
            ? $requestedExamType
            : '';
        $subjects = $providers->subjectCatalog($selectedExamType !== '' ? $selectedExamType : null);
        $selectedSubject = Str::lower(trim((string) old('subject', $request->query('subject', ''))));

        return view('mock-exams.index', compact('activeSourceCount', 'canStartMockExam', 'blueprints', 'subjects', 'selectedSubject', 'selectedExamType'));
    }

    public function start(Request $request, PastQuestionProviderRegistry $providers, EntitlementService $entitlements): RedirectResponse
    {
        if (! $entitlements->allows($request->user(), 'mock_exams')) {
            return redirect()->route('billing.entitlements')->with('status', 'Timed mock exams require an active plan that includes mock exams. Basic question practice remains free.');
        }

        $data = $request->validate([
            'exam_type' => ['required', 'string', 'in:jamb,waec,neco,post_utme,state'],
            'subject' => ['required', 'string', 'max:80'],
            'year' => ['nullable', 'integer', 'between:1990,2030'],
            'question_count' => ['required', 'integer', 'in:10,20,40'],
            'duration_minutes' => ['required', 'integer', 'in:30,60,90,120'],
        ]);

        $result = $providers->searchAll(new QuestionSearchCriteria(
            examType: $data['exam_type'],
            subject: $this->normalizeSubject($data['subject']),
            year: isset($data['year']) ? (int) $data['year'] : null,
            country: 'NG',
            limit: 15,
        ));

        $providerIssues = count($result->errors);

        $questions = [];
        $cursorsByProvider = [];
        foreach ($result->providers as $key => $providerResult) {
            $questions = array_merge($questions, $this->scoredQuestions($providerResult->questions));
            if ($providerResult->hasMore && $providerResult->nextCursor !== null) {
                $cursorsByProvider[$key] = $providerResult->nextCursor;
            }
        }

        // ALOC caps a single response at 15 questions, so follow opaque cursors
        // until the paper is full or every enabled source is exhausted.
        for ($page = 0; count($questions) < (int) $data['question_count'] * 2 && $cursorsByProvider !== [] && $page < 6; $page++) {
            $followUp = $providers->searchAll(new QuestionSearchCriteria(
                examType: $data['exam_type'],
                subject: trim($data['subject']),
                year: isset($data['year']) ? (int) $data['year'] : null,
                country: 'NG',
                limit: 15,
            ), $cursorsByProvider);

            $providerIssues += count($followUp->errors);
            $cursorsByProvider = [];
            foreach ($followUp->providers as $key => $providerResult) {
                $questions = array_merge($questions, $this->scoredQuestions($providerResult->questions));
                if ($providerResult->hasMore && $providerResult->nextCursor !== null) {
                    $cursorsByProvider[$key] = $providerResult->nextCursor;
                }
            }
        }

        $questions = collect($questions)->unique(static fn (ExternalQuestion $question): string => $question->provider.':'.$question->externalId)->shuffle()->take((int) $data['question_count'])->values()->all();
        if (count($questions) < (int) $data['question_count']) {
            $message = $questions === []
                ? 'The question providers did not return any questions with answer keys. Please try again later.'
                : 'The providers returned only '.count($questions).' scored questions. Choose a smaller paper or try another subject.';
            return back()->withInput()->withErrors(['question_count' => $message]);
        }

        $attemptId = (string) Str::uuid();
        $userId = (int) $request->user()->id;
        $startedAt = now();
        Cache::put($this->cacheKey($userId, $attemptId), [
            'user_id' => $userId,
            'exam_type' => $data['exam_type'],
            'subject' => trim($data['subject']),
            'year' => isset($data['year']) ? (int) $data['year'] : null,
            'questions' => $questions,
            'answers' => [],
            'duration_minutes' => (int) $data['duration_minutes'],
            'started_at' => $startedAt->timestamp,
            'deadline_at' => $startedAt->copy()->addMinutes((int) $data['duration_minutes'])->timestamp,
            'submitted' => false,
            'score' => null,
            'provider_issues' => $providerIssues,
        ], now()->addMinutes((int) config('past_questions.external_attempt_cache_minutes', 120)));

        return redirect()->route('mock-exams.attempts.show', $attemptId);
    }

    public function show(Request $request, string $attempt): View|RedirectResponse
    {
        $data = $this->attempt($request, $attempt);
        if ($data === null) {
            return redirect()->route('mock-exams.index')->with('status', 'This mock exam expired. Start a new paper to continue.');
        }
        if (! $data['submitted'] && time() >= $data['deadline_at']) {
            $data = $this->scoreAndSave($request, $attempt, $data);
        }

        $questions = array_map(static function (ExternalQuestion $question, int $index) use ($data): array {
            $row = [
                'stem' => $question->stem,
                'options' => $question->options,
                'passage' => $question->passage,
                'image_url' => $question->imageUrl,
                'attribution' => $question->attribution,
                'attribution_url' => $question->provider === 'aloc' && filled($question->attribution) ? 'https://aloc.com.ng' : null,
                'selected' => $data['answers'][$index] ?? null,
            ];
            if ($data['submitted']) {
                $row['correct_option'] = $question->correctOption;
                $row['explanation'] = $question->explanation;
                $row['is_correct'] = ($data['answers'][$index] ?? null) === $question->correctOption;
            }
            return $row;
        }, $data['questions'], array_keys($data['questions']));

        return view('mock-exams.attempt', [
            'attemptId' => $attempt,
            'examType' => strtoupper(str_replace('_', ' ', $data['exam_type'])),
            'subject' => $data['subject'],
            'year' => $data['year'],
            'questions' => $questions,
            'durationMinutes' => $data['duration_minutes'],
            'deadlineAt' => $data['deadline_at'],
            'submitted' => $data['submitted'],
            'score' => $data['score'],
            'providerIssues' => $data['provider_issues'] ?? 0,
        ]);
    }

    public function answer(Request $request, string $attempt, int $question): RedirectResponse
    {
        $data = $this->attempt($request, $attempt);
        if ($data === null) return redirect()->route('mock-exams.index')->with('status', 'This mock exam expired.');
        if ($data['submitted'] || time() >= $data['deadline_at']) {
            if (! $data['submitted']) $this->scoreAndSave($request, $attempt, $data);
            return redirect()->route('mock-exams.attempts.show', $attempt)->with('status', 'Time is up. Your saved answers have been submitted.');
        }
        abort_unless(array_key_exists($question, $data['questions']), 404);
        $validated = $request->validate(['option' => ['nullable', 'string', 'max:8']]);
        $option = isset($validated['option']) ? Str::upper(trim($validated['option'])) : null;
        $item = $data['questions'][$question];
        if ($option !== null && (! $item instanceof ExternalQuestion || ! array_key_exists($option, $item->options))) {
            throw ValidationException::withMessages(['option' => 'Choose one of the listed answer options.']);
        }
        $data['answers'][$question] = $option;
        Cache::put($this->cacheKey((int) $request->user()->id, $attempt), $data, now()->addSeconds(max(1, $data['deadline_at'] - time() + 7200)));
        return back()->with('status', 'Answer saved.');
    }

    public function submit(Request $request, string $attempt): RedirectResponse
    {
        $data = $this->attempt($request, $attempt);
        if ($data === null) return redirect()->route('mock-exams.index')->with('status', 'This mock exam expired.');
        if (! $data['submitted']) $this->scoreAndSave($request, $attempt, $data);
        return redirect()->route('mock-exams.attempts.show', $attempt)->with('success', 'Your mock exam has been submitted. Review the results below.');
    }

    /** @return array<string, mixed>|null */
    private function attempt(Request $request, string $attempt): ?array
    {
        abort_unless(Str::isUuid($attempt), 404);
        $userId = (int) $request->user()->id;
        $data = Cache::get($this->cacheKey($userId, $attempt));
        return is_array($data) && ($data['user_id'] ?? null) === $userId ? $data : null;
    }

    /** @param array<string, mixed> $data
     * @return array<string, mixed>
     */
    private function scoreAndSave(Request $request, string $attempt, array $data): array
    {
        $correct = 0;
        foreach ($data['questions'] as $index => $question) {
            if ($question instanceof ExternalQuestion && ($data['answers'][$index] ?? null) === $question->correctOption) $correct++;
        }
        $data['submitted'] = true;
        $data['submitted_at'] = time();
        $data['score'] = ['correct' => $correct, 'total' => count($data['questions'])];
        Cache::put($this->cacheKey((int) $request->user()->id, $attempt), $data, now()->addMinutes((int) config('past_questions.external_attempt_cache_minutes', 120)));
        return $data;
    }

    /** @param list<mixed> $candidates
     * @return list<ExternalQuestion>
     */
    private function scoredQuestions(array $candidates): array
    {
        $scored = [];
        foreach ($candidates as $question) {
            if ($question instanceof ExternalQuestion && $question->correctOption !== null
                && array_key_exists($question->correctOption, $question->options)) {
                $scored[] = $question;
            }
        }

        return $scored;
    }

    private function normalizeSubject(string $subject): string
    {
        return match (Str::slug($subject)) {
            'math', 'maths' => 'mathematics',
            'english' => 'english-language',
            'literature' => 'literature-in-english',
            'crk' => 'crs',
            'irs', 'irk' => 'islamic-religious-studies',
            default => Str::slug($subject),
        };
    }

    private function cacheKey(int $userId, string $attempt): string
    {
        return "external-mock-exam:{$userId}:{$attempt}";
    }
}
