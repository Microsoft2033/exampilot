<?php

namespace App\Http\Controllers;

use App\Models\ExamSubject;
use App\Models\ExamYear;
use App\Models\PracticeSession;
use App\Models\Topic;
use App\Services\Practice\PracticeSessionService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class PracticeController
{
    public function index(Request $request, PracticeSessionService $practice): View
    {
        $examSubjects = ExamSubject::query()->where('status', 'active')
            ->whereHas('exam', fn ($query) => $query->where('status', 'active'))
            ->whereHas('subject', fn ($query) => $query->where('status', 'active'))
            ->with(['exam.examBody', 'subject'])->get()
            ->sortBy(fn (ExamSubject $item) => $item->exam->examBody->code.' '.$item->exam->code.' '.$item->subject->name);
        $years = ExamYear::query()->orderByDesc('year')->get();
        $selectedSubjectId = $request->integer('exam_subject_id') ?: null;
        $selectedYearId = $request->integer('exam_year_id') ?: null;
        $selectedTopicId = $request->integer('topic_id') ?: null;
        $selectedQuestionType = $request->query('question_type') === 'single_choice' ? 'single_choice' : null;
        $search = mb_substr(trim((string) $request->query('q', '')), 0, 120);
        $selectedExamSubject = $selectedSubjectId ? $examSubjects->firstWhere('id', $selectedSubjectId) : null;
        $topics = $selectedExamSubject
            ? Topic::query()->where('subject_id', $selectedExamSubject->subject_id)->where('status', 'active')->orderBy('sort_order')->orderBy('name')->get()
            : collect();
        if ($selectedTopicId && ! $topics->contains('id', $selectedTopicId)) {
            $selectedTopicId = null;
        }
        $questionTypes = $selectedSubjectId
            ? $practice->availableQuestions($selectedSubjectId, $selectedYearId, $selectedTopicId, null, $search)->select('question_type')->distinct()->pluck('question_type')
            : collect();
        $availableCount = $selectedSubjectId
            ? $practice->availableQuestions($selectedSubjectId, $selectedYearId, $selectedTopicId, $selectedQuestionType, $search)->count()
            : null;
        $results = $selectedSubjectId
            ? $practice->availableQuestions($selectedSubjectId, $selectedYearId, $selectedTopicId, $selectedQuestionType, $search)
                ->with(['examYear', 'topics', 'currentVersion'])->latest()->paginate(10)->withQueryString()
            : null;

        return view('practice.index', compact('examSubjects', 'years', 'topics', 'questionTypes', 'selectedSubjectId', 'selectedYearId', 'selectedTopicId', 'selectedQuestionType', 'search', 'availableCount', 'results'));
    }

    public function start(Request $request, PracticeSessionService $practice): RedirectResponse
    {
        $data = $request->validate([
            'exam_subject_id' => ['required', 'integer', 'exists:exam_subjects,id'],
            'exam_year_id' => ['nullable', 'integer', 'exists:exam_years,id'],
            'topic_id' => ['nullable', 'integer', 'exists:topics,id'],
            'question_type' => ['nullable', 'in:single_choice'],
            'q' => ['nullable', 'string', 'max:120'],
            'question_count' => ['required', 'integer', 'in:5,10,20,40'],
        ]);
        $examSubject = ExamSubject::query()->whereKey($data['exam_subject_id'])
            ->where('status', 'active')->whereHas('subject', fn ($query) => $query->where('status', 'active'))
            ->whereHas('exam', fn ($query) => $query->where('status', 'active'))->firstOrFail();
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
            ->withCount(['questions as correct_count' => fn ($query) => $query->whereHas('response', fn ($response) => $response->where('is_correct', true))])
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
        $data = $request->validate(['answers' => ['nullable', 'array'], 'answers.*' => ['nullable', 'string', 'max:12']]);
        $practice->submit($session, $data['answers'] ?? []);

        return redirect()->route('practice.sessions.show', $session)->with('success', 'Your practice is complete. Review your answers and score below.');
    }
}
