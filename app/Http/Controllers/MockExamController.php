<?php

namespace App\Http\Controllers;

use App\Models\ExamAttempt;
use App\Models\ExamSubject;
use App\Models\ExamYear;
use App\Services\Exams\MockExamService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class MockExamController
{
    public function index(Request $request, MockExamService $exams): View
    {
        $subjects = ExamSubject::query()->where('status', 'active')->whereHas('exam', fn ($q) => $q->where('status', 'active'))
            ->whereHas('subject', fn ($q) => $q->where('status', 'active'))->with(['exam.examBody', 'subject'])->get()
            ->sortBy(fn ($item) => $item->exam->examBody->code.' '.$item->exam->code.' '.$item->subject->name);
        $years = ExamYear::query()->orderByDesc('year')->get();
        $selected = $request->integer('exam_subject_id') ?: null;
        $yearId = $request->integer('exam_year_id') ?: null;
        $availableCount = $selected ? $exams->availableCount($selected, $yearId) : 0;
        $attempts = ExamAttempt::query()->where('user_id', $request->user()->id)->with(['examSubject.exam.examBody', 'examSubject.subject'])->latest()->paginate(10);
        return view('mock-exams.index', compact('subjects', 'years', 'selected', 'yearId', 'availableCount', 'attempts'));
    }

    public function start(Request $request, MockExamService $exams): RedirectResponse
    {
        $data = $request->validate([
            'exam_subject_id' => ['required', 'integer', 'exists:exam_subjects,id'],
            'exam_year_id' => ['nullable', 'integer', 'exists:exam_years,id'],
            'question_count' => ['required', 'integer', 'in:10,20,40'],
            'duration_minutes' => ['required', 'integer', 'in:30,60,90,120'],
        ]);
        $subject = ExamSubject::query()->whereKey($data['exam_subject_id'])->where('status', 'active')
            ->whereHas('exam', fn ($q) => $q->where('status', 'active'))->whereHas('subject', fn ($q) => $q->where('status', 'active'))->firstOrFail();
        $attempt = $exams->start($request->user(), $subject, $data['exam_year_id'] ?? null, $data['question_count'], $data['duration_minutes']);
        return redirect()->route('mock-exams.attempts.show', $attempt);
    }

    public function show(Request $request, ExamAttempt $attempt, MockExamService $exams): View|RedirectResponse
    {
        abort_unless((int) $attempt->user_id === (int) $request->user()->id, 404);
        $attempt = $exams->expireIfDue($attempt);
        $attempt->load(['examSubject.exam.examBody', 'examSubject.subject', 'examYear', 'questions.version.options', 'questions.response', 'questions.version.answerKeys.source', 'questions.version.source']);
        $canReviewAnswers = in_array($attempt->status, ['submitted', 'auto_submitted'], true) && $attempt->questions->every(function ($item): bool {
            $source = $item->version->source;
            $hasKey = $item->version->answerKeys->contains(fn ($key) => $key->verification_status === 'verified' && ($key->source ?? $source)?->allows('answer_key'));
            return $item->question->status === 'published' && (int) $item->question->current_version_id === (int) $item->question_version_id
                && $source?->allows('display') && $source?->allows('practice') && $hasKey;
        });
        return view('mock-exams.attempt', compact('attempt', 'canReviewAnswers'));
    }

    public function answer(Request $request, ExamAttempt $attempt, ExamAttemptQuestion $question, MockExamService $exams): RedirectResponse
    {
        abort_unless((int) $attempt->user_id === (int) $request->user()->id, 404);
        $data = $request->validate(['option' => ['nullable', 'string', 'max:12']]);
        $exams->saveAnswer($attempt, $question->id, $data['option'] ?? null);
        return back()->with('status', 'Answer saved.');
    }

    public function submit(Request $request, ExamAttempt $attempt, MockExamService $exams): RedirectResponse
    {
        abort_unless((int) $attempt->user_id === (int) $request->user()->id, 404);
        $exams->submit($attempt);
        return redirect()->route('mock-exams.attempts.show', $attempt)->with('success', 'Your mock exam has been submitted. Review your result below.');
    }
}
