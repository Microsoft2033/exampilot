<?php

namespace App\Http\Controllers;

use App\Models\Exam;
use App\Models\ExamBody;
use App\Models\PracticeResponse;
use App\Models\PracticeSession;
use App\Models\Subject;
use Illuminate\Support\Facades\DB;
use Illuminate\Http\Request;
use Illuminate\View\View;

class StudentWorkspaceController
{
    public function index(Request $request): View
    {
        $userId = $request->user()->id;
        $practiceSummary = PracticeResponse::query()
            ->whereHas('sessionQuestion.session', fn ($query) => $query->where('user_id', $userId)->where('status', 'submitted'))
            ->selectRaw('COUNT(*) as response_count, SUM(CASE WHEN is_correct = 1 THEN 1 ELSE 0 END) as correct_count')
            ->first();
        $completedSessionCount = PracticeSession::query()->where('user_id', $userId)->where('status', 'submitted')->count();
        $recentPracticeSessions = PracticeSession::query()->where('user_id', $userId)
            ->with(['examSubject.exam.examBody', 'examSubject.subject'])->latest()->limit(4)->get();

        return view('dashboard', [
            'examCount' => Exam::query()->where('status', 'active')->count(),
            'subjectCount' => Subject::query()->where('status', 'active')->count(),
            'examBodies' => ExamBody::query()
                ->where('status', 'active')
                ->with(['exams' => fn ($query) => $query->where('status', 'active')->with('subjects')])
                ->orderBy('name')
                ->get(),
            'completedSessionCount' => $completedSessionCount,
            'responseCount' => (int) ($practiceSummary->response_count ?? 0),
            'correctCount' => (int) ($practiceSummary->correct_count ?? 0),
            'recentPracticeSessions' => $recentPracticeSessions,
        ]);
    }

    public function section(Request $request, string $section): View
    {
        if ($section === 'progress') {
            $userId = $request->user()->id;
            $summary = PracticeResponse::query()
                ->whereHas('sessionQuestion.session', fn ($query) => $query->where('user_id', $userId)->where('status', 'submitted'))
                ->selectRaw('COUNT(*) as response_count, SUM(CASE WHEN is_correct = 1 THEN 1 ELSE 0 END) as correct_count')
                ->first();
            $sessions = PracticeSession::query()->where('user_id', $userId)
                ->with(['examSubject.exam.examBody', 'examSubject.subject'])->withCount('questions')
                ->withCount(['questions as correct_count' => fn ($query) => $query->whereHas('response', fn ($response) => $response->where('is_correct', true))])
                ->latest()->paginate(10);
            $subjectProgress = DB::table('practice_responses as responses')
                ->join('practice_session_questions as session_questions', 'session_questions.id', '=', 'responses.practice_session_question_id')
                ->join('practice_sessions as sessions', 'sessions.id', '=', 'session_questions.practice_session_id')
                ->join('questions', 'questions.id', '=', 'session_questions.question_id')
                ->join('exam_subjects', 'exam_subjects.id', '=', 'questions.exam_subject_id')
                ->join('subjects', 'subjects.id', '=', 'exam_subjects.subject_id')
                ->join('exams', 'exams.id', '=', 'exam_subjects.exam_id')
                ->join('examination_bodies', 'examination_bodies.id', '=', 'exams.exam_body_id')
                ->where('sessions.user_id', $userId)->where('sessions.status', 'submitted')
                ->groupBy('exam_subjects.id', 'subjects.name', 'exams.code', 'examination_bodies.code')
                ->select('exam_subjects.id', 'subjects.name as subject_name', 'exams.code as exam_code', 'examination_bodies.code as body_code')
                ->selectRaw('COUNT(*) as response_count, SUM(CASE WHEN responses.is_correct = 1 THEN 1 ELSE 0 END) as correct_count')
                ->orderBy('subjects.name')->get();

            return view('workspace.progress', [
                'responseCount' => (int) ($summary->response_count ?? 0),
                'correctCount' => (int) ($summary->correct_count ?? 0),
                'completedSessionCount' => PracticeSession::query()->where('user_id', $userId)->where('status', 'submitted')->count(),
                'sessions' => $sessions,
                'subjectProgress' => $subjectProgress,
            ]);
        }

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
