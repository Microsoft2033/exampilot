<?php

namespace App\Http\Controllers;

use App\Models\ExamBody;
use App\Models\ExamSubject;
use App\Models\ExamYear;
use App\Services\Practice\PracticeSessionService;
use Illuminate\Http\Request;
use Illuminate\View\View;

final class QuestionBankSearchController
{
    public function __invoke(Request $request, PracticeSessionService $practice): View
    {
        $examBodies = ExamBody::query()->where('status', 'active')->orderBy('name')->get();
        $data = $request->validate([
            'exam_body' => ['nullable', 'string', 'max:40', 'in:'.implode(',', $examBodies->pluck('code')->all())],
            'subject' => ['nullable', 'string', 'max:80'],
            'year' => ['nullable', 'integer', 'between:1900,2100'],
            'question_type' => ['nullable', 'in:single_choice,theory'],
            'q' => ['nullable', 'string', 'max:120'],
            'question_count' => ['nullable', 'integer', 'in:5,10,20,40'],
        ]);

        $examYearId = null;
        $yearWasNotFound = false;
        if (filled($data['year'] ?? null)) {
            $examYearId = ExamYear::query()->where('year', (int) $data['year'])->value('id');
            $yearWasNotFound = $examYearId === null;
        }

        $examSubjects = ExamSubject::query()
            ->where('status', 'active')
            ->whereHas('exam', fn ($query) => $query->where('status', 'active')
                ->when(filled($data['exam_body'] ?? null), fn ($exams) => $exams->whereHas('examBody', fn ($body) => $body->where('code', $data['exam_body'])->where('status', 'active'))))
            ->whereHas('subject', fn ($query) => $query->where('status', 'active')
                ->when(filled($data['subject'] ?? null), fn ($subjects) => $subjects->where('name', 'like', '%'.trim($data['subject']).'%')))
            ->with(['exam.examBody', 'subject'])
            ->orderBy('exam_id')->orderBy('subject_id')->get();

        $questionType = $data['question_type'] ?? 'single_choice';
        $matches = $yearWasNotFound ? collect() : $examSubjects->map(function (ExamSubject $examSubject) use ($practice, $examYearId, $questionType, $data): array {
            return [
                'exam_subject' => $examSubject,
                'count' => $practice->availableQuestions(
                    $examSubject->id,
                    $examYearId,
                    questionType: $questionType,
                    search: isset($data['q']) ? trim($data['q']) : null,
                )->count(),
            ];
        })->filter(fn (array $match) => $match['count'] > 0)->values();

        $questions = $practice->availableQuestionsInExamSubjects(
            $matches->pluck('exam_subject.id')->map(fn ($id) => (int) $id)->all(),
            $examYearId,
            questionType: $questionType,
            search: isset($data['q']) ? trim($data['q']) : null,
        )
            ->with(['examSubject.exam.examBody', 'examSubject.exam', 'examSubject.subject', 'examYear', 'currentVersion.options'])
            ->orderBy('exam_subject_id')->orderBy('id')
            ->paginate(30)->withQueryString();

        return view('practice.index', [
            'examBodies' => $examBodies,
            'years' => ExamYear::query()->orderByDesc('year')->get(),
            'matches' => $matches,
            'questions' => $questions,
            'filters' => $data,
            'questionType' => $questionType,
            'questionCount' => (int) ($data['question_count'] ?? 10),
        ]);
    }
}
