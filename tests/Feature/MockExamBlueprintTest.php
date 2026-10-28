<?php

namespace Tests\Feature;

use App\Models\ContentSource;
use App\Models\ExamSubject;
use App\Models\MockExamBlueprint;
use App\Models\Question;
use App\Models\QuestionAnswerKey;
use App\Models\QuestionOption;
use App\Models\QuestionVersion;
use App\Models\User;
use App\Models\UserEntitlement;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class MockExamBlueprintTest extends TestCase
{
    use RefreshDatabase;

    private function createUser(array $attributes): User
    {
        $verifiedAt = $attributes['email_verified_at'] ?? null;
        unset($attributes['email_verified_at']);
        $user = User::query()->create($attributes);
        if ($verifiedAt !== null) {
            $user->forceFill(['email_verified_at' => $verifiedAt])->save();
        }
        $role = \App\Models\Role::query()->firstOrCreate(['name' => 'student'], ['label' => 'Student']);
        $user->roles()->syncWithoutDetaching([$role->id]);
        return $user->fresh();
    }

    private function examSubject(): ExamSubject
    {
        $body = \App\Models\ExamBody::query()->create(['name' => 'JAMB', 'code' => 'JAMB', 'status' => 'active']);
        $exam = \App\Models\Exam::query()->create(['exam_body_id' => $body->id, 'name' => 'UTME', 'code' => 'UTME', 'status' => 'active']);
        $subject = \App\Models\Subject::query()->create(['name' => 'Mathematics', 'code' => 'MTH', 'slug' => 'mathematics', 'status' => 'active']);
        return ExamSubject::query()->create(['exam_id' => $exam->id, 'subject_id' => $subject->id, 'status' => 'active']);
    }

    private function seedQuestions(ExamSubject $subject, int $count): void
    {
        $reviewer = $this->createUser(['name' => 'R', 'email' => 'r@example.test', 'password' => 'x', 'status' => 'active']);
        $source = ContentSource::query()->create(['name' => 'Src', 'source_type' => 'editorial', 'rights_status' => 'permission_granted', 'permitted_uses' => ['display', 'practice', 'answer_key']]);
        for ($i = 0; $i < $count; $i++) {
            $question = Question::query()->create(['exam_subject_id' => $subject->id, 'question_type' => 'single_choice', 'status' => 'published']);
            $version = QuestionVersion::query()->create(['question_id' => $question->id, 'version_number' => 1, 'stem' => 'Q?', 'source_id' => $source->id, 'created_at' => now()]);
            $question->forceFill(['current_version_id' => $version->id])->save();
            QuestionOption::query()->create(['question_version_id' => $version->id, 'option_key' => 'A', 'option_text' => 'Yes', 'sort_order' => 1]);
            QuestionOption::query()->create(['question_version_id' => $version->id, 'option_key' => 'B', 'option_text' => 'No', 'sort_order' => 2]);
            QuestionAnswerKey::query()->create(['question_version_id' => $version->id, 'answer_type' => 'option', 'answer_payload' => ['option' => 'A'], 'verification_status' => 'verified', 'verified_by' => $reviewer->id, 'verified_at' => now(), 'source_id' => $source->id]);
        }
    }

    public function test_student_can_start_paper_from_published_blueprint_and_review_history(): void
    {
        $subject = $this->examSubject();
        $this->seedQuestions($subject, 5);
        $student = $this->createUser(['name' => 'S', 'email' => 's@example.test', 'password' => 'x', 'status' => 'active', 'email_verified_at' => now()]);
        $blueprint = MockExamBlueprint::query()->create(['name' => 'JAMB Maths Paper', 'exam_type' => 'jamb', 'duration_minutes' => 30, 'status' => 'published']);
        $blueprint->sections()->create(['exam_subject_id' => $subject->id, 'exam_year_id' => null, 'question_count' => 3, 'position' => 1]);

        UserEntitlement::query()->create(['user_id' => $student->id, 'entitlement_key' => 'mock_exams', 'value' => ['enabled' => true], 'source_type' => 'test', 'source_id' => 'test-1', 'starts_at' => now()->subMinute(), 'ends_at' => null, 'status' => 'active']);

        $start = $this->actingAs($student)->post(route('local-mock-exams.start', $blueprint));
        if ($start->status() === 302 && str_contains((string) $start->headers->get('Location'), 'billing')) {
            $this->fail('Entitlement check failed; mock_exams grant not recognized.');
        }
        if ($start->status() !== 302 || $start->headers->get('Location') === url()->previous()) {
            $this->fail('Start failed with status '.$start->status().': '.$start->getContent());
        }
        $start->assertRedirect();
        $attemptId = basename($start->headers->get('Location'));
        $this->assertDatabaseHas('exam_attempts', ['user_id' => $student->id, 'mode' => 'blueprint', 'status' => 'in_progress']);

        $show = $this->actingAs($student)->get(route('local-mock-exams.show', $attemptId));
        $show->assertOk();

        $history = $this->actingAs($student)->post(route('local-mock-exams.submit', $attemptId));
        $history->assertRedirect(route('local-mock-exams.show', $attemptId));

        $this->actingAs($student)->get(route('local-mock-exams.history'))->assertOk();
    }

    public function test_unpublished_blueprint_is_not_launchable(): void
    {
        $student = $this->createUser(['name' => 'S2', 'email' => 's2@example.test', 'password' => 'x', 'status' => 'active', 'email_verified_at' => now()]);
        $blueprint = MockExamBlueprint::query()->create(['name' => 'Draft', 'exam_type' => 'waec', 'duration_minutes' => 30, 'status' => 'draft']);
        UserEntitlement::query()->create(['user_id' => $student->id, 'entitlement_key' => 'mock_exams', 'value' => ['enabled' => true], 'source_type' => 'test', 'source_id' => 'test-2', 'starts_at' => now()->subMinute(), 'ends_at' => null, 'status' => 'active']);

        $this->actingAs($student)->post(route('local-mock-exams.start', $blueprint))->assertNotFound();
    }
}