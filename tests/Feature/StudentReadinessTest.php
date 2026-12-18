<?php

namespace Tests\Feature;

use App\Models\Exam;
use App\Models\ExamAttempt;
use App\Models\ExamAttemptQuestion;
use App\Models\ExamBody;
use App\Models\ExamSubject;
use App\Models\PracticeResponse;
use App\Models\PracticeSession;
use App\Models\Question;
use App\Models\QuestionVersion;
use App\Models\Role;
use App\Models\Subject;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class StudentReadinessTest extends TestCase
{
    use RefreshDatabase;

    public function test_student_overview_calculates_exam_readiness_from_owned_scored_practice_and_mock_results(): void
    {
        [$exam, $firstSubject, $secondSubject] = $this->createExam('JAMB', 'UTME', ['English Language', 'Mathematics']);
        [$emptyExam] = $this->createExam('NECO', 'SSCE', ['Biology']);
        $student = $this->createStudent('readiness@example.test');
        $otherStudent = $this->createStudent('other-readiness@example.test');

        $practice = $this->createPracticeSession($student, $firstSubject, 'submitted', 4);
        foreach ([true, true, true, false] as $position => $isCorrect) {
            $this->addPracticeResponse($practice, $firstSubject, $position + 1, $isCorrect);
        }

        $attempt = ExamAttempt::query()->create([
            'user_id' => $student->id,
            'exam_subject_id' => $secondSubject->id,
            'mode' => 'timed',
            'duration_seconds' => 1800,
            'status' => 'auto_submitted',
            'started_at' => now()->subHour(),
            'deadline_at' => now()->subMinutes(30),
            'submitted_at' => now()->subMinutes(30),
            'score' => 1,
            'max_score' => 2,
            'percentage' => 50,
        ]);
        foreach ([true, false] as $position => $isCorrect) {
            $question = $this->createQuestion($secondSubject);
            $attemptQuestion = ExamAttemptQuestion::query()->create([
                'exam_attempt_id' => $attempt->id,
                'question_id' => $question->id,
                'question_version_id' => $question->current_version_id,
                'position' => $position + 1,
                'marks_available' => 1,
            ]);
            $attemptQuestion->response()->create([
                'is_correct' => $isCorrect,
                'marks_awarded' => $isCorrect ? 1 : 0,
                'evaluation_status' => 'auto_graded',
                'evaluated_at' => now(),
            ]);
        }

        $otherPractice = $this->createPracticeSession($otherStudent, $firstSubject, 'submitted', 1);
        $this->addPracticeResponse($otherPractice, $firstSubject, 1, true);

        $this->actingAs($student)
            ->get(route('workspace.section', 'progress'))
            ->assertOk()
            ->assertSeeText('Student overview')
            ->assertSeeText('Exam readiness')
            ->assertSeeText('JAMB · UTME')
            ->assertSeeText('77')
            ->assertSeeText('67%')
            ->assertSeeText('2 / 2')
            ->assertSeeText('1')
            ->assertSeeText('NECO · SSCE')
            ->assertSeeText('No scored practice yet')
            ->assertSeeText('4')
            ->assertSeeText('Practice accuracy');
    }

    private function createExam(string $bodyCode, string $examCode, array $subjectNames): array
    {
        $body = ExamBody::query()->create([
            'code' => $bodyCode,
            'name' => $bodyCode.' Examination Board',
            'status' => 'active',
        ]);
        $exam = Exam::query()->create([
            'exam_body_id' => $body->id,
            'code' => $examCode,
            'name' => $examCode.' Examination',
            'status' => 'active',
        ]);
        $examSubjects = collect($subjectNames)->map(function (string $name) use ($exam): ExamSubject {
            $subject = Subject::query()->create([
                'name' => $name,
                'code' => strtoupper(substr($name, 0, 4)),
                'slug' => strtolower(str_replace(' ', '-', $name)),
                'status' => 'active',
            ]);

            return ExamSubject::query()->create([
                'exam_id' => $exam->id,
                'subject_id' => $subject->id,
                'status' => 'active',
            ]);
        });

        return [$exam, ...$examSubjects];
    }

    private function createStudent(string $email): User
    {
        $student = User::query()->create([
            'name' => 'Readiness Student',
            'email' => $email,
            'password' => 'test-password',
            'status' => 'active',
        ]);
        $student->forceFill(['email_verified_at' => now()])->save();
        $student->roles()->attach(Role::query()->firstOrCreate(['name' => 'student'], ['label' => 'Student']));

        return $student;
    }

    private function createPracticeSession(User $student, ExamSubject $examSubject, string $status, int $questionCount): PracticeSession
    {
        return PracticeSession::query()->create([
            'user_id' => $student->id,
            'exam_subject_id' => $examSubject->id,
            'session_type' => 'custom',
            'question_count' => $questionCount,
            'status' => $status,
            'started_at' => now()->subHour(),
            'submitted_at' => $status === 'submitted' ? now()->subMinutes(30) : null,
        ]);
    }

    private function addPracticeResponse(PracticeSession $session, ExamSubject $examSubject, int $position, bool $isCorrect): void
    {
        $question = $this->createQuestion($examSubject);
        $sessionQuestion = $session->questions()->create([
            'question_id' => $question->id,
            'question_version_id' => $question->current_version_id,
            'position' => $position,
            'marks_available' => 1,
        ]);
        PracticeResponse::query()->create([
            'practice_session_question_id' => $sessionQuestion->id,
            'is_correct' => $isCorrect,
            'marks_awarded' => $isCorrect ? 1 : 0,
            'answered_at' => now(),
            'evaluated_at' => now(),
        ]);
    }

    private function createQuestion(ExamSubject $examSubject): Question
    {
        $question = Question::query()->create([
            'exam_subject_id' => $examSubject->id,
            'question_type' => 'single_choice',
            'status' => 'published',
        ]);
        $version = QuestionVersion::query()->create([
            'question_id' => $question->id,
            'version_number' => 1,
            'stem' => 'A sample question?',
            'created_at' => now(),
        ]);
        $question->forceFill(['current_version_id' => $version->id])->save();

        return $question;
    }
}
