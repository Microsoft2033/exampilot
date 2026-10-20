<?php

namespace App\Http\Controllers\Admin;

use App\Models\ContentSource;
use App\Models\ExamSubject;
use App\Models\ExamYear;
use App\Models\Question;
use App\Models\QuestionAnswerKey;
use App\Models\QuestionExplanation;
use App\Models\Topic;
use App\Services\Questions\QuestionContentService;
use App\Support\AccountActivity;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use RuntimeException;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class QuestionController
{
    public function index(Request $request): View
    {
        $status = $request->query('status');
        $questions = Question::query()
            ->with(['examSubject.exam.examBody', 'examSubject.subject', 'currentVersion.source'])
            ->when(in_array($status, ['draft', 'in_review', 'published', 'retired', 'blocked'], true), fn ($query) => $query->where('status', $status))
            ->latest()
            ->paginate(20)
            ->withQueryString();

        return view('admin.content.questions.index', compact('questions', 'status'));
    }

    public function create(): View
    {
        $examSubjects = ExamSubject::query()
            ->join('exams', 'exams.id', '=', 'exam_subjects.exam_id')
            ->join('exam_bodies', 'exam_bodies.id', '=', 'exams.exam_body_id')
            ->join('subjects', 'subjects.id', '=', 'exam_subjects.subject_id')
            ->where('exam_subjects.status', 'active')
            ->where('exams.status', 'active')
            ->where('subjects.status', 'active')
            ->select('exam_subjects.*')
            ->with(['exam.examBody', 'subject'])
            ->orderBy('exam_bodies.code')
            ->orderBy('exams.code')
            ->orderBy('subjects.name')
            ->get();
        $sources = ContentSource::query()->orderBy('name')->get();
        $years = ExamYear::query()->orderByDesc('year')->get();
        $topics = Topic::query()->where('status', 'active')->with('subject')->orderBy('name')->get();

        return view('admin.content.questions.create', compact('examSubjects', 'sources', 'years', 'topics'));
    }

    public function store(Request $request, QuestionContentService $content): RedirectResponse
    {
        $data = $request->validate([
            'exam_subject_id' => ['required', 'integer', 'exists:exam_subjects,id'],
            'exam_year_id' => ['nullable', 'integer', 'exists:exam_years,id'],
            'source_id' => ['required', 'integer', 'exists:content_sources,id'],
            'paper_code' => ['nullable', 'string', 'max:80'],
            'question_number' => ['nullable', 'string', 'max:40'],
            'difficulty' => ['nullable', Rule::in(['easy', 'medium', 'hard'])],
            'marks' => ['nullable', 'numeric', 'min:0', 'max:99999.99'],
            'stem' => ['required', 'string', 'max:20000'],
            'explanation' => ['nullable', 'string', 'max:10000'],
            'options' => ['required', 'array', 'min:2', 'max:8'],
            'options.*' => ['required', 'string', 'max:5000'],
            'correct_option' => ['required', 'string', 'max:12'],
            'topic_ids' => ['nullable', 'array', 'max:10'],
            'topic_ids.*' => ['required', 'integer', 'distinct', 'exists:topics,id'],
        ]);

        $examSubject = ExamSubject::query()->whereKey($data['exam_subject_id'])
            ->where('status', 'active')
            ->whereHas('exam', fn ($query) => $query->where('status', 'active'))
            ->firstOrFail();
        $source = ContentSource::query()->findOrFail($data['source_id']);
        $topicIds = $data['topic_ids'] ?? [];
        if ($topicIds !== [] && Topic::query()->whereIn('id', $topicIds)->where('subject_id', $examSubject->subject_id)->where('status', 'active')->count() !== count($topicIds)) {
            return back()->withErrors(['topic_ids' => 'Select topics that belong to the chosen examination subject.'])->withInput();
        }

        try {
            $question = $content->createDraft(
            $examSubject,
            $source,
            $request->user(),
            $data,
            $data['stem'],
            $data['options'],
            $data['correct_option'],
            $topicIds,
            $data['explanation'] ?? null,
            );
        } catch (\InvalidArgumentException $exception) {
            return back()->withErrors(['options' => $exception->getMessage()])->withInput();
        }

        app(AccountActivity::class)->audit($request, 'question.draft_created', $request->user(), Question::class, $question->id, [
            'question_type' => $question->question_type,
            'source_id' => $source->id,
            'topic_ids' => $topicIds,
        ]);

        return redirect()->route('admin.content.questions.show', $question)->with('success', 'Question draft created. Its answer key is unverified until a reviewer checks it.');
    }

    public function show(Question $question): View
    {
        $question->load([
            'examSubject.exam.examBody', 'examSubject.subject', 'examYear',
            'currentVersion.source', 'currentVersion.options', 'currentVersion.answerKeys.source', 'currentVersion.explanations.source', 'currentVersion.explanations.author', 'currentVersion.explanations.reviewer',
            'reviews.reviewer', 'topics', 'versions.source', 'versions.options', 'versions.answerKeys', 'versions.explanations',
        ]);

        return view('admin.content.questions.show', compact('question'));
    }

    public function editRevision(Question $question): View
    {
        abort_unless(in_array($question->status, ['published', 'blocked', 'retired'], true), 404);
        $question->load('currentVersion.options', 'currentVersion.answerKeys', 'currentVersion.explanations');
        $sources = ContentSource::query()->orderBy('name')->get();

        return view('admin.content.questions.revise', compact('question', 'sources'));
    }

    public function storeRevision(Request $request, Question $question, QuestionContentService $content): RedirectResponse
    {
        $data = $request->validate([
            'source_id' => ['required', 'integer', 'exists:content_sources,id'],
            'stem' => ['required', 'string', 'max:20000'],
            'change_summary' => ['required', 'string', 'max:2000'],
            'explanation' => ['nullable', 'string', 'max:10000'],
            'options' => ['required', 'array', 'min:2', 'max:8'],
            'options.*' => ['nullable', 'string', 'max:5000'],
            'correct_option' => ['required', 'string', 'max:12'],
        ]);
        $source = ContentSource::query()->findOrFail($data['source_id']);

        try {
            $version = $content->createRevision(
                $question,
                $source,
                $request->user(),
                $data['stem'],
                $data['options'],
                $data['correct_option'],
                $data['change_summary'],
                $data['explanation'] ?? null,
            );
        } catch (\InvalidArgumentException|RuntimeException $exception) {
            return back()->withErrors(['revision' => $exception->getMessage()])->withInput();
        }

        app(AccountActivity::class)->audit($request, 'question.revision_created', $request->user(), Question::class, $question->id, [
            'version_id' => $version->id,
            'version_number' => $version->version_number,
            'source_id' => $source->id,
        ]);

        return redirect()->route('admin.content.questions.show', $question)->with('success', 'Correction revision submitted for independent review.');
    }

    public function submitForReview(Request $request, Question $question, QuestionContentService $content): RedirectResponse
    {
        try {
            $content->submitForReview($question);
        } catch (RuntimeException $exception) {
            return back()->withErrors(['workflow' => $exception->getMessage()]);
        }
        app(AccountActivity::class)->audit($request, 'question.submitted_for_review', $request->user(), Question::class, $question->id);

        return back()->with('success', 'Question submitted for review.');
    }

    public function verifyAnswer(Request $request, Question $question, QuestionAnswerKey $answerKey, QuestionContentService $content): RedirectResponse
    {
        abort_unless((int) $question->current_version_id === (int) $answerKey->question_version_id && $question->status === 'in_review', 404);

        try {
            $content->verifyAnswerKey($answerKey, $request->user());
        } catch (RuntimeException $exception) {
            return back()->withErrors(['answer' => $exception->getMessage()]);
        }
        app(AccountActivity::class)->audit($request, 'question.answer_verified', $request->user(), Question::class, $question->id, [
            'answer_key_id' => $answerKey->id,
            'version_id' => $answerKey->question_version_id,
        ]);

        return back()->with('success', 'Answer key verified.');
    }

    public function verifyExplanation(Request $request, Question $question, QuestionExplanation $explanation, QuestionContentService $content): RedirectResponse
    {
        abort_unless((int) $question->current_version_id === (int) $explanation->question_version_id && $question->status === 'in_review', 404);

        try {
            $content->verifyExplanation($explanation, $request->user());
        } catch (RuntimeException $exception) {
            return back()->withErrors(['explanation' => $exception->getMessage()]);
        }
        app(AccountActivity::class)->audit($request, 'question.explanation_verified', $request->user(), Question::class, $question->id, [
            'explanation_id' => $explanation->id,
            'version_id' => $explanation->question_version_id,
        ]);

        return back()->with('success', 'Explanation verified. It will be shown to students after they submit practice.');
    }

    public function publish(Request $request, Question $question, QuestionContentService $content): RedirectResponse
    {
        try {
            $published = $content->publish($question, $request->user());
        } catch (RuntimeException $exception) {
            return back()->withErrors(['publication' => $exception->getMessage()]);
        }
        app(AccountActivity::class)->audit($request, 'question.published', $request->user(), Question::class, $published->id, [
            'version_id' => $published->current_version_id,
        ]);

        return back()->with('success', 'Question published.');
    }

    public function rejectRevision(Request $request, Question $question, QuestionContentService $content): RedirectResponse
    {
        $data = $request->validate([
            'rejection_reason' => ['required', 'string', 'max:2000'],
        ]);

        try {
            $restored = $content->rejectRevision($question, $request->user(), $data['rejection_reason']);
        } catch (RuntimeException $exception) {
            return back()->withErrors(['rejection_reason' => $exception->getMessage()]);
        }

        app(AccountActivity::class)->audit($request, 'question.revision_rejected', $request->user(), Question::class, $question->id, [
            'restored_version_id' => $restored->current_version_id,
            'restored_status' => $restored->status,
            'reason' => $data['rejection_reason'],
        ]);

        return redirect()->route('admin.content.questions.show', $question)->with('success', 'Correction revision rejected. The prior version was restored to '.$restored->status.'.');
    }

    public function retire(Request $request, Question $question, QuestionContentService $content): RedirectResponse
    {
        $data = $request->validate(['reason' => ['required', 'string', 'max:2000']]);

        try {
            $retired = $content->retire($question, $request->user(), $data['reason']);
        } catch (RuntimeException $exception) {
            return back()->withErrors(['retirement' => $exception->getMessage()]);
        }

        app(AccountActivity::class)->audit($request, 'question.retired', $request->user(), Question::class, $question->id, [
            'version_id' => $retired->current_version_id,
            'reason' => $data['reason'],
        ]);

        return back()->with('success', 'Question retired. It is no longer available in new practice sets.');
    }
}
