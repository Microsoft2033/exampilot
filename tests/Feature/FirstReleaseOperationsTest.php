<?php

namespace Tests\Feature;

use App\Models\Exam;
use App\Models\ExamBody;
use App\Models\ExamSubject;
use App\Models\ExamAttempt;
use App\Models\ContentSource;
use App\Models\PracticeSession;
use App\Models\QuestionAnswerKey;
use App\Models\QuestionOption;
use App\Models\Question;
use App\Models\QuestionVersion;
use App\Models\Role;
use App\Models\Subject;
use App\Models\User;
use App\Services\Practice\PracticeSessionService;
use App\Services\Exams\MockExamService;
use Database\Seeders\ContentPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

class FirstReleaseOperationsTest extends TestCase
{
    use RefreshDatabase;

    public function test_framework_health_endpoint_is_available(): void
    {
        $this->get('/up')->assertOk();
    }

    public function test_expiry_command_abandons_only_old_in_progress_sessions(): void
    {
        $examSubject = $this->examSubject();
        $student = $this->createUser([
            'name' => 'Student One',
            'email' => 'student@example.test',
            'password' => 'test-password',
            'status' => 'active',
            'email_verified_at' => now(),
        ]);

        $expired = $this->createPracticeSession($student, $examSubject, now()->subDays(15), 'in_progress');
        $recent = $this->createPracticeSession($student, $examSubject, now()->subDays(2), 'in_progress');
        $submitted = $this->createPracticeSession($student, $examSubject, now()->subDays(20), 'submitted');

        $this->artisan('practice:sessions:expire')
            ->expectsOutput('Marked 1 expired practice session(s) as abandoned.')
            ->assertExitCode(0);

        $this->assertSame('abandoned', $expired->fresh()->status);
        $this->assertSame('in_progress', $recent->fresh()->status);
        $this->assertSame('submitted', $submitted->fresh()->status);
    }

    public function test_content_reviewer_can_retire_a_question_with_an_auditable_reason(): void
    {
        $reviewer = $this->reviewer();
        $question = $this->question('published');

        $response =         $this->actingAs($reviewer, 'admin')
            ->withSession(['admin_session_version' => (int) $reviewer->admin_session_version])->post(route('admin.content.questions.retire', $question), [
            'reason' => 'The source permission was withdrawn.',
        ]);

        $response->assertRedirect();
        $this->assertSame('retired', $question->fresh()->status);
        $this->assertDatabaseHas('question_reviews', [
            'question_id' => $question->id,
            'question_version_id' => $question->current_version_id,
            'reviewer_id' => $reviewer->id,
            'decision' => 'retired',
            'comments' => 'The source permission was withdrawn.',
        ]);
    }

    public function test_non_reviewer_cannot_retire_a_question(): void
    {
        $student = $this->createUser([
            'name' => 'Student Two',
            'email' => 'student2@example.test',
            'password' => 'test-password',
            'status' => 'active',
            'email_verified_at' => now(),
        ]);
        $question = $this->question('published');

        $this->actingAs($student, 'admin')
            ->withSession(['admin_session_version' => (int) $student->admin_session_version])
            ->post(route('admin.content.questions.retire', $question), ['reason' => 'Not authorized.'])
            ->assertForbidden();

        $this->assertSame('published', $question->fresh()->status);
    }

    public function test_student_cannot_open_another_students_practice_session(): void
    {
        $examSubject = $this->examSubject();
        $owner = $this->createUser([
            'name' => 'Session Owner',
            'email' => 'owner@example.test',
            'password' => 'test-password',
            'status' => 'active',
            'email_verified_at' => now(),
        ]);
        $otherStudent = $this->createUser([
            'name' => 'Other Student',
            'email' => 'other@example.test',
            'password' => 'test-password',
            'status' => 'active',
            'email_verified_at' => now(),
        ]);
        $session = $this->createPracticeSession($owner, $examSubject, now(), 'in_progress');

        $this->actingAs($otherStudent)
            ->get(route('practice.sessions.show', $session))
            ->assertNotFound();
    }

    public function test_practice_submission_rejects_an_option_not_in_the_question_snapshot(): void
    {
        $student = $this->createUser([
            'name' => 'Practice Student',
            'email' => 'practice@example.test',
            'password' => 'test-password',
            'status' => 'active',
            'email_verified_at' => now(),
        ]);
        $reviewer = $this->createUser([
            'name' => 'Answer Reviewer',
            'email' => 'answer-reviewer@example.test',
            'password' => 'test-password',
            'status' => 'active',
            'email_verified_at' => now(),
        ]);
        $source = ContentSource::query()->create([
            'name' => 'Cleared test source',
            'source_type' => 'editorial',
            'rights_status' => 'permission_granted',
            'permitted_uses' => ['display', 'practice', 'answer_key'],
        ]);
        $question = $this->question('published');
        $examSubject = $question->examSubject;
        $version = $question->currentVersion;
        $version->forceFill(['source_id' => $source->id])->save();
        QuestionOption::query()->create(['question_version_id' => $version->id, 'option_key' => 'A', 'option_text' => 'Four', 'sort_order' => 1]);
        QuestionOption::query()->create(['question_version_id' => $version->id, 'option_key' => 'B', 'option_text' => 'Five', 'sort_order' => 2]);
        QuestionAnswerKey::query()->create([
            'question_version_id' => $version->id,
            'answer_type' => 'option',
            'answer_payload' => ['option' => 'B'],
            'verification_status' => 'verified',
            'verified_by' => $reviewer->id,
            'verified_at' => now(),
            'source_id' => $source->id,
        ]);
        $session = $this->createPracticeSession($student, $examSubject, now(), 'in_progress');
        $sessionQuestion = $session->questions()->create([
            'question_id' => $question->id,
            'question_version_id' => $version->id,
            'position' => 1,
        ]);

        try {
            app(PracticeSessionService::class)->submit($session, [$sessionQuestion->id => 'Z']);
            $this->fail('Expected the unknown option to be rejected.');
        } catch (ValidationException) {
            $this->assertSame('in_progress', $session->fresh()->status);
            $this->assertDatabaseMissing('practice_responses', ['practice_session_question_id' => $sessionQuestion->id]);
        }
    }

    public function test_mock_exam_uses_server_deadline_saves_answers_and_auto_submits_once(): void
    {
        $student = $this->createUser(['name' => 'Mock Student', 'email' => 'mock@example.test', 'password' => 'test-password', 'status' => 'active', 'email_verified_at' => now()]);
        $reviewer = $this->createUser(['name' => 'Mock Reviewer', 'email' => 'mock-reviewer@example.test', 'password' => 'test-password', 'status' => 'active', 'email_verified_at' => now()]);
        $subject = $this->examSubject();
        $source = ContentSource::query()->create(['name' => 'Mock exam source', 'source_type' => 'editorial', 'rights_status' => 'permission_granted', 'permitted_uses' => ['display', 'practice', 'answer_key']]);
        for ($i = 0; $i < 10; $i++) {
            $question = Question::query()->create(['exam_subject_id' => $subject->id, 'question_type' => 'single_choice', 'status' => 'published']);
            $version = QuestionVersion::query()->create(['question_id' => $question->id, 'version_number' => 1, 'stem' => 'A mock question?', 'source_id' => $source->id, 'created_at' => now()]);
            $question->forceFill(['current_version_id' => $version->id])->save();
            QuestionOption::query()->create(['question_version_id' => $version->id, 'option_key' => 'A', 'option_text' => 'Correct', 'sort_order' => 1]);
            QuestionOption::query()->create(['question_version_id' => $version->id, 'option_key' => 'B', 'option_text' => 'Incorrect', 'sort_order' => 2]);
            QuestionAnswerKey::query()->create(['question_version_id' => $version->id, 'answer_type' => 'option', 'answer_payload' => ['option' => 'A'], 'verification_status' => 'verified', 'verified_by' => $reviewer->id, 'verified_at' => now(), 'source_id' => $source->id]);
        }

        $service = app(MockExamService::class);
        $attempt = $service->start($student, $subject, null, 10, 30);
        $this->assertSame('in_progress', $attempt->status);
        $this->assertSame(30, (int) $attempt->started_at->diffInMinutes($attempt->deadline_at));
        $firstQuestion = $attempt->questions()->first();
        $service->saveAnswer($attempt, $firstQuestion->id, 'A');
        $this->assertSame(['option' => 'A'], $firstQuestion->fresh()->response->response_payload);

        $this->travelTo($attempt->deadline_at->copy()->addSecond());
        $expired = $service->expireIfDue($attempt->fresh());
        $this->assertSame('auto_submitted', $expired->status);
        $this->assertSame(1.0, (float) $expired->score);
        $this->assertSame(10.0, (float) $expired->max_score);
        $this->assertSame('auto_submitted', $service->submit($expired)->status);
    }

    public function test_student_cannot_view_another_students_mock_exam(): void
    {
        $subject = $this->examSubject();
        $owner = $this->createUser(['name' => 'Exam Owner', 'email' => 'exam-owner@example.test', 'password' => 'test-password', 'status' => 'active', 'email_verified_at' => now()]);
        $other = $this->createUser(['name' => 'Other Exam Student', 'email' => 'other-exam@example.test', 'password' => 'test-password', 'status' => 'active', 'email_verified_at' => now()]);
        $attempt = ExamAttempt::query()->create(['user_id' => $owner->id, 'exam_subject_id' => $subject->id, 'mode' => 'timed', 'duration_seconds' => 1800, 'status' => 'in_progress', 'started_at' => now(), 'deadline_at' => now()->addMinutes(30)]);
        $this->actingAs($other)->get(route('mock-exams.attempts.show', $attempt))->assertNotFound();
    }

    private function createUser(array $attributes): User
    {
        $verifiedAt = $attributes['email_verified_at'] ?? null;
        unset($attributes['email_verified_at']);
        $user = User::query()->create($attributes);
        if ($verifiedAt !== null) {
            $user->forceFill(['email_verified_at' => $verifiedAt])->save();
        }
        $studentRole = Role::query()->firstOrCreate(
            ['name' => 'student'],
            ['label' => 'Student', 'is_system' => true],
        );
        $user->roles()->syncWithoutDetaching([$studentRole->id]);

        return $user;
    }

    private function reviewer(): User
    {
        $this->seed(ContentPermissionsSeeder::class);
        $role = Role::query()->where('name', 'content_reviewer')->firstOrFail();
        $reviewer = $this->createUser([
            'name' => 'Reviewer One',
            'email' => 'reviewer@example.test',
            'password' => 'test-password',
            'status' => 'active',
            'email_verified_at' => now(),
        ]);
        $reviewer->roles()->syncWithoutDetaching([$role->id]);

        return $reviewer;
    }

    private function question(string $status): Question
    {
        $examSubject = $this->examSubject();
        $question = Question::query()->create([
            'exam_subject_id' => $examSubject->id,
            'question_type' => 'single_choice',
            'status' => $status,
        ]);
        $version = QuestionVersion::query()->create([
            'question_id' => $question->id,
            'version_number' => 1,
            'stem' => 'A test question?',
            'created_at' => now(),
        ]);
        $question->forceFill(['current_version_id' => $version->id])->save();

        return $question;
    }

    private function examSubject(): ExamSubject
    {
        $body = ExamBody::query()->create(['name' => 'Test Examination Board', 'code' => 'TEST']);
        $exam = Exam::query()->create(['exam_body_id' => $body->id, 'name' => 'Test Exam', 'code' => 'TEST-1']);
        $subject = Subject::query()->create(['name' => 'Test Subject', 'slug' => 'test-subject']);

        return ExamSubject::query()->create(['exam_id' => $exam->id, 'subject_id' => $subject->id]);
    }

    private function createPracticeSession(User $user, ExamSubject $examSubject, $startedAt, string $status): PracticeSession
    {
        return PracticeSession::query()->create([
            'user_id' => $user->id,
            'exam_subject_id' => $examSubject->id,
            'session_type' => 'custom',
            'question_count' => 1,
            'status' => $status,
            'started_at' => $startedAt,
        ]);
    }
}
