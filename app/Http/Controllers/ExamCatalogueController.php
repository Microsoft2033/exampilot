<?php

namespace App\Http\Controllers;

use App\Models\ExamBody;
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

        $subjects = $exam->subjects()->orderBy('name')->get();

        return view('exams.show', compact('examBody', 'exam', 'subjects'));
    }
}
