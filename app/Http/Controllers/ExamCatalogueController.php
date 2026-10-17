<?php

namespace App\Http\Controllers;

use App\Models\ExamBody;
use App\Models\ExamSubject;
use Illuminate\View\View;

class ExamCatalogueController
{
    public function index(): View
    {
        $examBodies = ExamBody::query()
            ->where('status', 'active')
            ->with(['exams' => fn ($query) => $query
                ->where('status', 'active')
                ->withCount('subjects')])
            ->orderBy('name')
            ->get();

        return view('exams.index', compact('examBodies'));
    }

    public function show(ExamBody $examBody, string $examCode): View
    {
        abort_unless($examBody->status === 'active', 404);

        $exam = $examBody->exams()
            ->where('code', strtoupper($examCode))
            ->where('status', 'active')
            ->firstOrFail();

        $examSubjects = ExamSubject::query()->where('exam_id', $exam->id)->where('status', 'active')
            ->whereHas('subject', fn ($query) => $query->where('status', 'active'))
            ->with('subject')->get()->sortBy('subject.name')->values();

        return view('exams.show', compact('examBody', 'exam', 'examSubjects'));
    }
}
