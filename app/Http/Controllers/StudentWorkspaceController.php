<?php

namespace App\Http\Controllers;

use App\Models\Exam;
use App\Models\ExamBody;
use App\Models\PracticeResponse;
use App\Models\PracticeSession;
use App\Services\Questions\PastQuestionProviderRegistry;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

class StudentWorkspaceController
{
    public function index(Request $request, PastQuestionProviderRegistry $providers): View
    {
        $userId = $request->user()->id;
        $practiceSummary = PracticeResponse::query()
            ->whereHas('sessionQuestion.session', fn ($query) => $query->where('user_id', $userId)->where('status', 'submitted'))
            ->whereNotNull('is_correct')
            ->selectRaw('COUNT(*) as response_count, SUM(CASE WHEN is_correct = 1 THEN 1 ELSE 0 END) as correct_count')
            ->first();
        $completedSessionCount = PracticeSession::query()->where('user_id', $userId)->where('status', 'submitted')->count();
        $recentPracticeSessions = PracticeSession::query()->where('user_id', $userId)
            ->with(['examSubject.exam.examBody', 'examSubject.subject'])->latest()->limit(4)->get();
        $activePracticeSession = PracticeSession::query()->where('user_id', $userId)
            ->where('status', 'in_progress')
            ->where('started_at', '>=', now()->subDays(14))
            ->with(['examSubject.exam.examBody', 'examSubject.subject'])
            ->latest('started_at')->latest('id')->first();

        $providerSubjectCounts = [
            'JAMB' => $this->countProviderSubjects($providers->subjectCatalog('jamb'), ['jamb', 'utme']),
            'WAEC' => $this->countProviderSubjects($providers->subjectCatalog('waec'), ['waec', 'wassce']),
            'NECO' => $this->countProviderSubjects($providers->subjectCatalog('neco'), ['neco']),
        ];
        $examBodies = ExamBody::query()
            ->where('status', 'active')
            ->with(['exams' => fn ($query) => $query->where('status', 'active')->withCount('subjects')])
            ->orderBy('name')
            ->get();

        foreach ($examBodies as $examBody) {
            foreach ($examBody->exams as $exam) {
                $exam->provider_subjects_count = $providerSubjectCounts[strtoupper($examBody->code)] ?? 0;
            }
        }

        return view('dashboard', [
            'examCount' => Exam::query()->where('status', 'active')->count(),
            'subjectCount' => count($providers->subjectCatalog('jamb')),
            'examBodies' => $examBodies,
            'completedSessionCount' => $completedSessionCount,
            'responseCount' => (int) ($practiceSummary->response_count ?? 0),
            'correctCount' => (int) ($practiceSummary->correct_count ?? 0),
            'recentPracticeSessions' => $recentPracticeSessions,
            'activePracticeSession' => $activePracticeSession,
        ]);
    }

    /** @param list<array{name: string, display_name: string, aliases: list<string>, exam_types: list<string>}> $subjects
     * @param list<string> $examTypes
     */
    private function countProviderSubjects(array $subjects, array $examTypes): int
    {
        $examTypes = array_map(static fn (string $type): string => strtolower(str_replace(['-', '_', ' '], '', $type)), $examTypes);

        return count(array_filter($subjects, static function (array $subject) use ($examTypes): bool {
            foreach ($subject['exam_types'] ?? [] as $subjectExamType) {
                if (is_string($subjectExamType)
                    && in_array(strtolower(str_replace(['-', '_', ' '], '', $subjectExamType)), $examTypes, true)) {
                    return true;
                }
            }

            return false;
        }));
    }

    public function section(Request $request, string $section): View|RedirectResponse
    {
        if ($section === 'ai-tutor') {
            return redirect()->route('ai-tutor.index');
        }

        if ($section === 'progress') {
            $userId = $request->user()->id;
            $summary = PracticeResponse::query()
                ->whereHas('sessionQuestion.session', fn ($query) => $query->where('user_id', $userId)->where('status', 'submitted'))
                ->whereNotNull('is_correct')
                ->selectRaw('COUNT(*) as response_count, SUM(CASE WHEN is_correct = 1 THEN 1 ELSE 0 END) as correct_count')
                ->first();
            $sessions = PracticeSession::query()->where('user_id', $userId)
                ->with(['examSubject.exam.examBody', 'examSubject.subject'])->withCount('questions')
                ->withCount(['questions as correct_count' => fn ($query) => $query->whereHas('response', fn ($response) => $response->where('is_correct', true))])
                ->latest()->paginate(10);
            $subjectProgress = DB::table('practice_responses as responses')
                ->join('practice_session_questions as session_questions', 'session_questions.id', '=', 'responses.practice_session_question_id')
                ->join('practice_sessions as sessions', 'sessions.id', '=', 'session_questions.practice_session_id')
                ->join('exam_subjects', 'exam_subjects.id', '=', 'sessions.exam_subject_id')
                ->join('subjects', 'subjects.id', '=', 'exam_subjects.subject_id')
                ->join('exams', 'exams.id', '=', 'exam_subjects.exam_id')
                ->join('exam_bodies', 'exam_bodies.id', '=', 'exams.exam_body_id')
                ->where('sessions.user_id', $userId)->where('sessions.status', 'submitted')
                ->whereNotNull('responses.is_correct')
                ->groupBy('exam_subjects.id', 'subjects.name', 'exams.code', 'exam_bodies.code')
                ->select('exam_subjects.id', 'subjects.name as subject_name', 'exams.code as exam_code', 'exam_bodies.code as body_code')
                ->selectRaw('COUNT(*) as response_count, SUM(CASE WHEN responses.is_correct = 1 THEN 1 ELSE 0 END) as correct_count')
                ->orderBy('subjects.name')->get();

            $practiceExamProgress = DB::table('practice_responses as responses')
                ->join('practice_session_questions as session_questions', 'session_questions.id', '=', 'responses.practice_session_question_id')
                ->join('practice_sessions as sessions', 'sessions.id', '=', 'session_questions.practice_session_id')
                ->join('exam_subjects', 'exam_subjects.id', '=', 'sessions.exam_subject_id')
                ->where('sessions.user_id', $userId)->where('sessions.status', 'submitted')
                ->whereNotNull('responses.is_correct')
                ->groupBy('exam_subjects.exam_id')
                ->select('exam_subjects.exam_id')
                ->selectRaw('COUNT(*) as response_count, SUM(CASE WHEN responses.is_correct = 1 THEN 1 ELSE 0 END) as correct_count')
                ->get()->keyBy('exam_id');

            $mockExamProgress = DB::table('exam_attempt_responses as responses')
                ->join('exam_attempt_questions as attempt_questions', 'attempt_questions.id', '=', 'responses.exam_attempt_question_id')
                ->join('exam_attempts as attempts', 'attempts.id', '=', 'attempt_questions.exam_attempt_id')
                ->join('exam_subjects', 'exam_subjects.id', '=', 'attempts.exam_subject_id')
                ->where('attempts.user_id', $userId)->whereIn('attempts.status', ['submitted', 'auto_submitted'])
                ->whereNotNull('responses.is_correct')
                ->groupBy('exam_subjects.exam_id')
                ->select('exam_subjects.exam_id')
                ->selectRaw('COUNT(*) as response_count, SUM(CASE WHEN responses.is_correct = 1 THEN 1 ELSE 0 END) as correct_count, COUNT(DISTINCT attempts.id) as mock_exam_count')
                ->get()->keyBy('exam_id');

            $practicedSubjectCounts = DB::table('practice_sessions as sessions')
                ->join('exam_subjects', 'exam_subjects.id', '=', 'sessions.exam_subject_id')
                ->where('sessions.user_id', $userId)->where('sessions.status', 'submitted')
                ->select('exam_subjects.exam_id', 'exam_subjects.subject_id')
                ->distinct()->get();
            $mockSubjectCounts = DB::table('exam_attempts as attempts')
                ->join('exam_subjects', 'exam_subjects.id', '=', 'attempts.exam_subject_id')
                ->where('attempts.user_id', $userId)->whereIn('attempts.status', ['submitted', 'auto_submitted'])
                ->select('exam_subjects.exam_id', 'exam_subjects.subject_id')
                ->distinct()->get();
            $coveredSubjectCounts = $practicedSubjectCounts->concat($mockSubjectCounts)
                ->groupBy('exam_id')
                ->map(fn ($rows) => $rows->pluck('subject_id')->unique()->count());

            $examReadiness = Exam::query()
                ->where('status', 'active')
                ->whereHas('examBody', fn ($query) => $query->where('status', 'active'))
                ->with('examBody')->withCount('subjects')->orderBy('name')->get()
                ->map(function (Exam $exam) use ($practiceExamProgress, $mockExamProgress, $coveredSubjectCounts): array {
                    $practice = $practiceExamProgress->get($exam->id);
                    $mock = $mockExamProgress->get($exam->id);
                    $responseCount = (int) ($practice->response_count ?? 0) + (int) ($mock->response_count ?? 0);
                    $correctCount = (int) ($practice->correct_count ?? 0) + (int) ($mock->correct_count ?? 0);
                    $subjectCount = (int) $exam->subjects_count;
                    $coveredSubjects = (int) ($coveredSubjectCounts->get($exam->id) ?? 0);
                    $accuracy = $responseCount > 0 ? (int) round($correctCount / $responseCount * 100) : null;
                    $coverage = $subjectCount > 0 ? (int) round(min($coveredSubjects, $subjectCount) / $subjectCount * 100) : 0;
                    $readiness = $accuracy === null ? null : (int) round($accuracy * 0.7 + $coverage * 0.3);

                    return [
                        'exam' => $exam,
                        'response_count' => $responseCount,
                        'correct_count' => $correctCount,
                        'accuracy' => $accuracy,
                        'subject_count' => $subjectCount,
                        'covered_subjects' => min($coveredSubjects, $subjectCount),
                        'coverage' => $coverage,
                        'mock_exam_count' => (int) ($mock->mock_exam_count ?? 0),
                        'readiness' => $readiness,
                        'confidence' => $responseCount >= 20 ? 'More data' : 'Early estimate',
                    ];
                });

            return view('workspace.progress', [
                'responseCount' => (int) ($summary->response_count ?? 0),
                'correctCount' => (int) ($summary->correct_count ?? 0),
                'completedSessionCount' => PracticeSession::query()->where('user_id', $userId)->where('status', 'submitted')->count(),
                'sessions' => $sessions,
                'subjectProgress' => $subjectProgress,
                'examReadiness' => $examReadiness,
            ]);
        }

        if ($section === 'mock-exams') {
            return redirect()->route('mock-exams.index');
        }

        if ($section === 'subscriptions') {
            return redirect()->route('billing.entitlements');
        }

        $sections = [
            'study-resources' => ['Study resources', 'Reviewed study notes and revision resources will be listed here.'],
        ];

        abort_unless(isset($sections[$section]), 404);

        return view('workspace.coming-soon', [
            'section' => $section,
            'title' => $sections[$section][0],
            'description' => $sections[$section][1],
        ]);
    }
}
