<?php

namespace App\Http\Controllers;

use App\Models\Exam;
use App\Models\ExamBody;
use App\Models\Subject;
use Illuminate\View\View;

class StudentWorkspaceController
{
    public function index(): View
    {
        return view('dashboard', [
            'examCount' => Exam::query()->where('status', 'active')->count(),
            'subjectCount' => Subject::query()->where('status', 'active')->count(),
            'examBodies' => ExamBody::query()
                ->where('status', 'active')
                ->with(['exams' => fn ($query) => $query->where('status', 'active')->with('subjects')])
                ->orderBy('name')
                ->get(),
        ]);
    }

    public function section(string $section): View
    {
        $sections = [
            'mock-exams' => ['Mock exams', 'Timed practice papers are being prepared for the first ExamPilot release.'],
            'ai-tutor' => ['AI tutor', 'Question explanations and guided study support will appear here when this feature is available.'],
            'study-resources' => ['Study resources', 'Reviewed study notes and revision resources will be listed here.'],
            'progress' => ['Progress', 'Your practice history and subject progress will appear here after you complete practice sessions.'],
            'subscriptions' => ['Subscriptions', 'Plan and subscription options will be available here when paid learning launches.'],
        ];

        abort_unless(isset($sections[$section]), 404);

        return view('workspace.coming-soon', [
            'section' => $section,
            'title' => $sections[$section][0],
            'description' => $sections[$section][1],
        ]);
    }
}
