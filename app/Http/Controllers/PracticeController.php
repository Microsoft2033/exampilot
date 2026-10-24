<?php

namespace App\Http\Controllers;

use App\Models\ExamSubject;
use App\Models\ExamYear;
use App\Models\PracticeSession;
use App\Models\Topic;
use App\Models\PracticeSessionQuestion;
use App\Exceptions\QuestionOcrException;
use App\Services\Ai\QuestionOcrService;
use App\Services\Practice\PracticeSessionService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;
use Illuminate\Support\Str;

class PracticeController
{
    public function start(Request $request, PracticeSessionService $practice): RedirectResponse
    {
        $data = $request->validate([
            'exam_subject_id' => ['required', 'integer', 'exists:exam_subjects,id'],
            'exam_year_id' => ['nullable', 'integer', 'exists:exam_years,id'],
            'topic_id' => ['nullable', 'integer', 'exists:topics,id'],
            'question_type' => ['nullable', 'in:single_choice,theory'],
            'q' => ['nullable', 'string', 'max:120'],
            'question_count' => ['required', 'integer', 'min:1', 'max:40'],
        ]);
        $examSubject = ExamSubject::query()->whereKey($data['exam_subject_id'])
            ->where('status', 'active')->whereHas('subject', fn ($query) => $query->where('status', 'active'))
            ->whereHas('exam', fn ($query) => $query->where('status', 'active'))->firstOrFail();
        $examSubject->loadMissing('exam.examBody');
        if (($data['question_type'] ?? 'single_choice') === 'theory' && strtoupper((string) $examSubject->exam->examBody->code) === 'JAMB') {
            return back()->withErrors(['question_type' => 'JAMB practice is objective-only.'])->withInput();
        }
        if (! empty($data['topic_id']) && ! Topic::query()->whereKey($data['topic_id'])->where('subject_id', $examSubject->subject_id)->where('status', 'active')->exists()) {
            return back()->withErrors(['topic_id' => 'Choose a topic from the selected subject.'])->withInput();
        }
        $session = $practice->start($request->user(), $examSubject, $data['exam_year_id'] ?? null, $data['question_count'], $data['topic_id'] ?? null, $data['question_type'] ?? null, isset($data['q']) ? trim($data['q']) : null);

        return redirect()->route('practice.sessions.show', $session);
    }

    public function history(Request $request): View
    {
        $sessions = PracticeSession::query()->where('user_id', $request->user()->id)
            ->with(['examSubject.exam.examBody', 'examSubject.subject'])
            ->withCount('questions')
            ->withCount(['questions as correct_count' => fn ($query) => $query->whereHas('question', fn ($question) => $question->where('question_type', 'single_choice'))->whereHas('response', fn ($response) => $response->where('is_correct', true))])
            ->withCount(['questions as graded_count' => fn ($query) => $query->whereHas('question', fn ($question) => $question->where('question_type', 'single_choice'))->whereHas('response', fn ($response) => $response->whereNotNull('is_correct'))])
            ->latest()->paginate(15);

        return view('practice.history', compact('sessions'));
    }

    public function show(Request $request, PracticeSession $session): View|RedirectResponse
    {
        abort_unless((int) $session->user_id === (int) $request->user()->id, 404);
        if ($session->status === 'in_progress' && $session->started_at->lt(now()->subDays(14))) {
            $session->forceFill(['status' => 'abandoned'])->save();
            return redirect()->route('practice.history')->with('status', 'This practice set expired after 14 days and is now in your history.');
        }
        $session->load(['examSubject.exam.examBody', 'examSubject.subject', 'questions.question', 'questions.version.source', 'questions.version.options', 'questions.version.answerKeys.source', 'questions.version.explanations.source', 'questions.response']);

        $snapshotIsCurrentAndAllowed = $session->questions->count() === $session->question_count && $session->questions->every(function ($item): bool {
            $source = $item->version->source;
            $hasUsableAnswer = $item->version->answerKeys->contains(fn ($key) => $key->verification_status === 'verified'
                && ($key->source ?? $source)?->allows('answer_key'));

            return $item->question->status === 'published'
                && (int) $item->question->current_version_id === (int) $item->question_version_id
                && $source?->allows('display')
                && $source?->allows('practice')
                && $hasUsableAnswer;
        });

        if ($session->status === 'in_progress') {
            if (! $snapshotIsCurrentAndAllowed) {
                $session->forceFill(['status' => 'abandoned'])->save();
                return redirect()->route('practice.index')->withErrors(['session' => 'The rights or availability of questions in this set changed. Please start a new practice set.']);
            }
        }

        $canReviewAnswers = $session->status === 'submitted' && $snapshotIsCurrentAndAllowed;

        return view('practice.session', compact('session', 'canReviewAnswers'));
    }

    public function submit(Request $request, PracticeSession $session, PracticeSessionService $practice): RedirectResponse
    {
        abort_unless((int) $session->user_id === (int) $request->user()->id, 404);
        $data = $request->validate(['answers' => ['nullable', 'array'], 'answers.*' => ['nullable', 'string', 'max:20000']]);
        $practice->submit($session, $data['answers'] ?? []);

        return redirect()->route('practice.sessions.show', $session)->with('success', 'Your practice is complete. Review your answers and score below.');
    }

    public function readTheoryAnswerImage(Request $request, PracticeSession $session, PracticeSessionQuestion $sessionQuestion, QuestionOcrService $ocr): RedirectResponse
    {
        abort_unless((int) $session->user_id === (int) $request->user()->id, 404);
        abort_unless((int) $sessionQuestion->practice_session_id === (int) $session->id, 404);
        abort_unless($session->status === 'in_progress' && $sessionQuestion->question()->where('question_type', 'theory')->exists(), 404);

        $imageKey = 'answer_image.'.$sessionQuestion->id;
        $validated = $request->validate([
            'answer_image' => ['required', 'array'],
            $imageKey => ['required', 'image', 'mimes:jpg,jpeg,png,webp', 'max:8192', 'dimensions:max_width=5000,max_height=5000'],
            'answers' => ['nullable', 'array'],
            'answers.*' => ['nullable', 'string', 'max:20000'],
        ]);

        try {
            $requestLimit = (int) config('services.'.config('ai.provider', 'gemini').'.timeout', 45);
            set_time_limit(max((int) ini_get('max_execution_time'), $requestLimit + (int) config('ocr.timeout', 20) + 15));
            $recognizedText = $ocr->extract($request->file($imageKey), $request->user(), (string) Str::uuid(), 'answer');
        } catch (QuestionOcrException $exception) {
            return redirect()->route('practice.sessions.show', $session)
                ->withErrors(['answer_image.'.$sessionQuestion->id => $exception->getMessage()])
                ->withInput(['answers' => $validated['answers'] ?? []]);
        }

        return redirect()->route('practice.sessions.show', $session)
            ->with('answer_ocr_preview', ['question_id' => $sessionQuestion->id, 'text' => $recognizedText])
            ->withInput(['answers' => $validated['answers'] ?? []]);
    }
}
