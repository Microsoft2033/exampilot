<?php

namespace App\Http\Controllers;

use App\DataTransferObjects\ExternalQuestion;
use App\DataTransferObjects\ProviderFetchResult;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

final class ExternalQuestionPracticeController
{
    public function start(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'search_id' => ['required', 'uuid'],
            'answers' => ['nullable', 'array'],
            'answers.*' => ['nullable', 'string', 'max:8'],
        ]);

        $userId = (int) $request->user()->id;
        $search = Cache::get($this->searchCacheKey($userId, $data['search_id']));
        if (! is_array($search) || ($search['user_id'] ?? null) !== $userId) {
            return redirect()->route('practice.index')->withErrors(['external' => 'This search expired. Run it again to start a practice set.']);
        }

        $questions = [];
        $attemptAnswers = [];
        $submittedAnswers = $data['answers'] ?? [];
        $searchQuestionIndex = 0;
        foreach ($search['providers'] ?? [] as $providerResult) {
            if (! $providerResult instanceof ProviderFetchResult) {
                continue;
            }
            foreach ($providerResult->questions as $question) {
                if (! $question instanceof ExternalQuestion) {
                    continue;
                }

                $isGradable = $question->correctOption !== null
                    && array_key_exists($question->correctOption, $question->options);
                if ($isGradable) {
                    $submittedAnswer = $submittedAnswers[$searchQuestionIndex] ?? null;
                    $selected = filled($submittedAnswer) ? Str::upper(trim($submittedAnswer)) : null;
                    if ($selected !== null && ! array_key_exists($selected, $question->options)) {
                        throw ValidationException::withMessages([
                            "answers.{$searchQuestionIndex}" => 'Choose one of the listed answer options.',
                        ]);
                    }

                    $attemptIndex = count($questions);
                    $questions[] = $question;
                    $attemptAnswers[$attemptIndex] = $selected;
                }

                $searchQuestionIndex++;
            }
        }
        $questions = array_values($questions);

        if ($questions === []) {
            return redirect()->route('practice.index')->withErrors([
                'external' => 'No questions with answer keys are available for this practice set.',
            ]);
        }

        $attemptId = (string) Str::uuid();
        $attemptKey = $this->attemptCacheKey($userId, $attemptId);
        Cache::put($attemptKey, [
            'user_id' => $userId,
            'questions' => $questions,
            'submitted' => false,
            'answers' => $attemptAnswers,
            'score' => null,
            'results' => [],
        ], now()->addMinutes((int) config('past_questions.external_attempt_cache_minutes', 120)));

        return redirect()->route('practice.attempts.show', $attemptId);
    }

    public function show(Request $request, string $attempt): View|RedirectResponse
    {
        $data = $this->attempt($request, $attempt);
        if ($data === null) {
            return redirect()->route('practice.index')->with('status', 'This practice attempt expired. Start a new search to continue.');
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

        return view('practice.external-attempt', [
            'attemptId' => $attempt,
            'questions' => $questions,
            'submitted' => $data['submitted'],
            'score' => $data['score'],
        ]);
    }

    public function submit(Request $request, string $attempt): RedirectResponse
    {
        $data = $this->attempt($request, $attempt);
        if ($data === null) {
            return redirect()->route('practice.index')->with('status', 'This practice attempt expired. Start a new search to continue.');
        }
        abort_if($data['submitted'], 409, 'This practice attempt has already been submitted.');

        $validated = $request->validate([
            'answers' => ['nullable', 'array'],
            'answers.*' => ['nullable', 'string', 'max:8'],
        ]);
        $answers = $validated['answers'] ?? [];
        $correctCount = 0;
        $rows = [];

        foreach ($data['questions'] as $index => $question) {
            abort_unless($question instanceof ExternalQuestion, 404);
            $selected = isset($answers[$index]) ? Str::upper(trim((string) $answers[$index])) : null;
            if ($selected !== null && ! array_key_exists($selected, $question->options)) {
                throw ValidationException::withMessages(["answers.{$index}" => 'Choose one of the listed answer options.']);
            }

            $isCorrect = $selected !== null && $selected === $question->correctOption;
            $correctCount += $isCorrect ? 1 : 0;
            $rows[$index] = $selected;
        }

        $data['answers'] = $rows;
        $data['submitted'] = true;
        $data['score'] = ['correct' => $correctCount, 'total' => count($data['questions'])];
        $data['results'] = [];
        Cache::put(
            $this->attemptCacheKey((int) $request->user()->id, $attempt),
            $data,
            now()->addMinutes((int) config('past_questions.external_attempt_cache_minutes', 120)),
        );

        return redirect()->route('practice.attempts.show', $attempt)->with('success', 'Your answers have been scored. Review the verified answers below.');
    }

    /** @return array<string, mixed>|null */
    private function attempt(Request $request, string $attempt): ?array
    {
        abort_unless(Str::isUuid($attempt), 404);
        $userId = (int) $request->user()->id;
        $data = Cache::get($this->attemptCacheKey($userId, $attempt));
        if (! is_array($data) || ($data['user_id'] ?? null) !== $userId) {
            return null;
        }

        return $data;
    }

    private function searchCacheKey(int $userId, string $searchId): string
    {
        return "external-question-search:{$userId}:{$searchId}";
    }

    private function attemptCacheKey(int $userId, string $attemptId): string
    {
        return "external-question-attempt:{$userId}:{$attemptId}";
    }
}
