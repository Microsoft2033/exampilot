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
use Database\Seeders\AdditionalExamCatalogSeeder;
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

    public function test_public_landing_page_links_the_pwa_manifest_and_install_control(): void
    {
        $this->get(route('home'))
            ->assertOk()
            ->assertSee('manifest.webmanifest')
            ->assertSee('data-pwa-install', false)
            ->assertSee('data-pwa-install-dialog', false)
            ->assertSee('pwa-install.js')
            ->assertSeeText('Install app')
            ->assertSee('images/jamb.png')
            ->assertSee('images/waec.jpeg')
            ->assertSee('images/neco.jpeg')
            ->assertSee('images/nabteb.jpeg');

        $this->get(route('login'))
            ->assertOk()
            ->assertSee('data-pwa-install', false)
            ->assertSee('data-pwa-install-dialog', false);

        $this->get(route('admin.login'))
            ->assertOk()
            ->assertSee('data-pwa-install', false)
            ->assertSee('data-pwa-install-dialog', false);
    }

    public function test_landing_page_marks_waec_available_when_wassce_is_in_the_catalogue(): void
    {
        $this->seed(AdditionalExamCatalogSeeder::class);

        $this->get(route('home'))
            ->assertOk()
            ->assertSeeText('Available now')
            ->assertSee(route('exams.show', ['examBody' => 'WAEC', 'examCode' => 'WASSCE']));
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

    public function test_dashboard_offers_resume_link_for_the_students_latest_unexpired_practice_session(): void
    {
        $examSubject = $this->examSubject();
        $student = $this->createUser([
            'name' => 'Dashboard Student',
            'email' => 'dashboard@example.test',
            'password' => 'test-password',
            'status' => 'active',
            'email_verified_at' => now(),
        ]);
        $anotherStudent = $this->createUser([
            'name' => 'Another Student',
            'email' => 'another-dashboard@example.test',
            'password' => 'test-password',
            'status' => 'active',
            'email_verified_at' => now(),
        ]);

        $activeSession = $this->createPracticeSession($student, $examSubject, now()->subDays(2), 'in_progress');
        $anotherStudentsSession = $this->createPracticeSession($anotherStudent, $examSubject, now(), 'in_progress');

        $this->actingAs($student)
            ->get(route('dashboard'))
            ->assertOk()
            ->assertSee('Pick up where you left off')
            ->assertSeeText('View my progress & readiness')
            ->assertSee('Test Subject')
            ->assertSee(route('practice.sessions.show', $activeSession))
            ->assertDontSee(route('practice.sessions.show', $anotherStudentsSession));
    }

    public function test_dashboard_shows_matching_images_for_supported_examination_bodies(): void
    {
        $student = $this->createUser([
            'name' => 'Exam Icon Student',
            'email' => 'exam-icons@example.test',
            'password' => 'test-password',
            'status' => 'active',
            'email_verified_at' => now(),
        ]);

        foreach ([
            'JAMB' => 'jamb.png',
            'WAEC' => 'waec.jpeg',
            'NECO' => 'neco.jpeg',
            'NABTEB' => 'nabteb.jpeg',
        ] as $code => $image) {
            $body = ExamBody::query()->create([
                'name' => $code.' examination body',
                'code' => $code,
                'status' => 'active',
            ]);
            Exam::query()->create([
                'exam_body_id' => $body->id,
                'name' => $code.' examination',
                'code' => 'TEST',
                'status' => 'active',
            ]);
        }

        $this->actingAs($student)
            ->get(route('dashboard'))
            ->assertOk()
            ->assertSee('images/jamb.png')
            ->assertSee('images/waec.jpeg')
            ->assertSee('images/neco.jpeg')
            ->assertSee('images/nabteb.jpeg');
    }

    public function test_offline_pack_includes_only_rights_approved_questions_without_answer_keys(): void
    {
        $student = $this->createUser([
            'name' => 'Offline Student',
            'email' => 'offline@example.test',
            'password' => 'test-password',
            'status' => 'active',
            'email_verified_at' => now(),
        ]);
        $session = $this->offlinePracticeSession($student);

        $this->actingAs($student)
            ->getJson(route('offline.practice.pack', $session))
            ->assertOk()
            ->assertJsonPath('version', 1)
            ->assertJsonPath('sessionId', $session->id)
            ->assertJsonPath('questions.0.stem', 'A test question?')
            ->assertJsonPath('questions.0.options.1.key', 'B')
            ->assertJsonMissingPath('questions.0.answer')
            ->assertHeader('Cache-Control', 'no-store, private');
    }

    public function test_offline_account_scope_is_preserved_on_public_pages_only_for_the_signed_in_student(): void
    {
        $student = $this->createUser([
            'name' => 'Offline Scope Student',
            'email' => 'offline-scope@example.test',
            'password' => 'test-password',
            'status' => 'active',
            'email_verified_at' => now(),
        ]);

        $this->actingAs($student)
            ->get(route('home'))
            ->assertOk()
            ->assertSee('data-pwa-user-id="'.$student->id.'"', false);

        auth()->logout();

        $this->get(route('home'))
            ->assertOk()
            ->assertSee('data-pwa-user-id=""', false);
    }

    public function test_questions_without_explicit_offline_rights_cannot_be_downloaded(): void
    {
        $student = $this->createUser([
            'name' => 'Rights Limited Student',
            'email' => 'rights-limited@example.test',
            'password' => 'test-password',
            'status' => 'active',
            'email_verified_at' => now(),
        ]);
        $session = $this->offlinePracticeSession($student, ['display', 'practice', 'answer_key']);

        $this->actingAs($student)
            ->getJson(route('offline.practice.pack', $session))
            ->assertUnprocessable()
            ->assertJsonValidationErrors('session');
    }

    public function test_offline_sync_is_idempotent_and_server_scores_the_submitted_answers(): void
    {
        $student = $this->createUser([
            'name' => 'Offline Sync Student',
            'email' => 'offline-sync@example.test',
            'password' => 'test-password',
            'status' => 'active',
            'email_verified_at' => now(),
        ]);
        $session = $this->offlinePracticeSession($student);
        $questionId = (string) $session->questions()->value('id');
        $payload = [
            'operation_id' => 'd76f7fbd-c2a4-4a2d-b715-99ba6183bb69',
            'answers' => [$questionId => 'B'],
        ];

        $this->actingAs($student)
            ->postJson(route('offline.practice.sync', $session), $payload)
            ->assertOk()
            ->assertJsonPath('status', 'synced')
            ->assertJsonPath('correct', 1)
            ->assertJsonPath('total', 1);

        $this->postJson(route('offline.practice.sync', $session), $payload)
            ->assertOk()
            ->assertJsonPath('status', 'already_synced')
            ->assertJsonPath('correct', 1);
        $this->postJson(route('offline.practice.sync', $session), [
            'operation_id' => $payload['operation_id'],
            'answers' => [$questionId => 'A'],
        ])->assertStatus(409)->assertJsonPath('status', 'conflict');

        $this->assertSame('submitted', $session->fresh()->status);
        $this->assertDatabaseCount('offline_sync_operations', 1);
        $this->assertDatabaseCount('practice_responses', 1);
    }

    public function test_offline_sync_rechecks_current_offline_rights_before_submitting(): void
    {
        $owner = $this->createUser([
            'name' => 'Offline Pack Owner',
            'email' => 'offline-owner@example.test',
            'password' => 'test-password',
            'status' => 'active',
            'email_verified_at' => now(),
        ]);
        $session = $this->offlinePracticeSession($owner);

        $this->actingAs($owner)
            ->getJson(route('offline.practice.pack', $session))
            ->assertOk();

        $source = ContentSource::query()->where('name', 'Offline test source')->firstOrFail();
        $source->forceFill(['permitted_uses' => ['display', 'practice', 'answer_key']])->save();
        $questionId = (string) $session->questions()->value('id');

        $this->postJson(route('offline.practice.sync', $session), [
            'operation_id' => '19f891f8-d9fd-43da-8717-7fe27cc1ab54',
            'answers' => [$questionId => 'B'],
        ])->assertUnprocessable();

        $this->assertSame('in_progress', $session->fresh()->status);
        $this->assertDatabaseCount('offline_sync_operations', 0);
    }

    public function test_student_cannot_download_another_students_offline_pack(): void
    {
        $owner = $this->createUser([
            'name' => 'Offline Pack Owner',
            'email' => 'offline-owner@example.test',
            'password' => 'test-password',
            'status' => 'active',
            'email_verified_at' => now(),
        ]);
        $otherStudent = $this->createUser([
            'name' => 'Offline Pack Visitor',
            'email' => 'offline-visitor@example.test',
            'password' => 'test-password',
            'status' => 'active',
            'email_verified_at' => now(),
        ]);
        $session = $this->offlinePracticeSession($owner);

        $this->actingAs($otherStudent)
            ->getJson(route('offline.practice.pack', $session))
            ->assertNotFound();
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

    private function offlinePracticeSession(User $student, ?array $permittedUses = null): PracticeSession
    {
        $source = ContentSource::query()->create([
            'name' => 'Offline test source',
            'source_type' => 'original',
            'rights_status' => 'permission_granted',
            'permitted_uses' => $permittedUses ?? ['display', 'practice', 'answer_key', 'offline'],
        ]);
        $question = $this->question('published');
        $version = $question->currentVersion;
        $version->forceFill(['source_id' => $source->id])->save();
        QuestionOption::query()->create(['question_version_id' => $version->id, 'option_key' => 'A', 'option_text' => 'Four', 'sort_order' => 1]);
        QuestionOption::query()->create(['question_version_id' => $version->id, 'option_key' => 'B', 'option_text' => 'Five', 'sort_order' => 2]);
        QuestionAnswerKey::query()->create([
            'question_version_id' => $version->id,
            'answer_type' => 'option',
            'answer_payload' => ['option' => 'B'],
            'verification_status' => 'verified',
            'source_id' => $source->id,
        ]);
        $session = $this->createPracticeSession($student, $question->examSubject, now(), 'in_progress');
        $session->questions()->create([
            'question_id' => $question->id,
            'question_version_id' => $version->id,
            'position' => 1,
        ]);

        return $session;
    }
}
