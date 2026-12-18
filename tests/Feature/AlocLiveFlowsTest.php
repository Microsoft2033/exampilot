<?php

namespace Tests\Feature;

use App\Models\Role;
use App\Models\User;
use App\Models\UserEntitlement;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class AlocLiveFlowsTest extends TestCase
{
    use RefreshDatabase;

    public function test_past_questions_page_searches_the_enabled_aloc_provider(): void
    {
        $this->enableAloc();
        Http::fake([
            'aloc.example.test/*' => Http::response([
                'data' => [[
                    'id' => 'aloc-101',
                    'text' => 'Which number is prime?',
                    'options' => ['a' => '4', 'b' => '5'],
                    'correctAnswer' => 'b',
                    'examType' => 'JAMB',
                    'subject' => 'Mathematics',
                    'year' => 2024,
                ]],
                'pagination' => ['nextCursor' => null, 'hasMore' => false],
                'meta' => ['creditsUsed' => 1, 'creditsRemaining' => 999, 'requestId' => 'req-live-1'],
            ]),
        ]);

        $response = $this->actingAs($this->student('live-search@example.test'))
            ->get(route('practice.index', ['exam_type' => 'jamb', 'subject' => 'Mathematics']));

        $response->assertOk()
            ->assertSeeText('Which number is prime?')
            ->assertSeeText('Powered by ALOC API');

        Http::assertSent(fn (Request $request): bool =>
            str_contains($request->url(), 'aloc.example.test/api/v1/questions')
            && $request->hasHeader('X-API-Key', 'test-secret-key')
        );
    }

    public function test_mock_exam_start_follows_aloc_cursors_until_the_paper_is_full(): void
    {
        $this->enableAloc();
        $pageOne = $this->alocQuestions(['page-one-1', 'page-one-2', 'page-one-3', 'page-one-4', 'page-one-5']);
        $pageTwo = $this->alocQuestions(['page-two-1', 'page-two-2', 'page-two-3', 'page-two-4', 'page-two-5']);
        Http::fake([
            'aloc.example.test/*' => Http::sequence()
                ->push([
                    'data' => $pageOne,
                    'pagination' => ['nextCursor' => 'cursor-page-2', 'hasMore' => true],
                    'meta' => ['creditsUsed' => 1, 'creditsRemaining' => 999],
                ])
                ->push([
                    'data' => $pageTwo,
                    'pagination' => ['nextCursor' => null, 'hasMore' => false],
                    'meta' => ['creditsUsed' => 1, 'creditsRemaining' => 998],
                ]),
        ]);

        $student = $this->student('live-mock@example.test');
        UserEntitlement::query()->create([
            'user_id' => $student->id,
            'entitlement_key' => 'mock_exams',
            'value' => ['enabled' => true],
            'source_type' => 'test',
            'source_id' => 'mock-cursor-1',
            'starts_at' => now()->subMinute(),
            'ends_at' => null,
            'status' => 'active',
        ]);

        $start = $this->actingAs($student)->post(route('mock-exams.attempts.start'), [
            'exam_type' => 'jamb',
            'subject' => 'Mathematics',
            'question_count' => 10,
            'duration_minutes' => 30,
        ]);

        $start->assertRedirect();
        $this->assertStringContainsString(
            '/mock-exams/attempts/',
            (string) $start->headers->get('Location'),
            'The mock exam should redirect to the new attempt, not back with errors.'
        );
        Http::assertSentCount(2);
        $attemptId = basename((string) $start->headers->get('Location'));

        $show = $this->actingAs($student)->get(route('mock-exams.attempts.show', $attemptId));
        $show->assertOk()
            ->assertSeeText('page-one-1')
            ->assertSeeText('page-two-5')
            ->assertSeeText('Powered by ALOC API');
    }

    public function test_syllabus_page_renders_the_aloc_topic_outline(): void
    {
        $this->enableAloc();
        Http::fake([
            'aloc.example.test/*' => Http::response([
                'data' => [[
                    'id' => 'syl-topic-1',
                    'title' => 'Number and Numeration',
                    'description' => 'Whole numbers and place value.',
                    'objectives' => ['Identify prime numbers'],
                    'subtopics' => [],
                    'examType' => 'JAMB',
                    'subject' => 'Mathematics',
                ]],
                'meta' => ['creditsUsed' => 1, 'creditsRemaining' => 999],
            ]),
        ]);

        $response = $this->actingAs($this->student('live-syllabus@example.test'))
            ->get(route('syllabus.index', ['subject' => 'Mathematics']));

        $response->assertOk()
            ->assertSeeText('Number and Numeration')
            ->assertSeeText('Identify prime numbers')
            ->assertSeeText('Practise this subject');
    }

    public function test_syllabus_page_without_a_configured_source_shows_an_empty_state(): void
    {
        config([
            'past_questions.providers.aloc.enabled' => false,
            'past_questions.providers.aloc.api_key' => null,
        ]);

        $this->actingAs($this->student('syllabus-offline@example.test'))
            ->get(route('syllabus.index', ['subject' => 'Mathematics']))
            ->assertOk()
            ->assertSeeText('Syllabus is temporarily unavailable');
    }

    /** @return list<array<string, mixed>> */
    private function alocQuestions(array $ids): array
    {
        return array_map(static fn (string $id): array => [
            'id' => $id,
            'text' => "Question {$id}?",
            'options' => ['a' => '4', 'b' => '5'],
            'correctAnswer' => 'b',
            'examType' => 'JAMB',
            'subject' => 'Mathematics',
            'year' => 2024,
        ], $ids);
    }

    private function enableAloc(): void
    {
        config([
            'past_questions.providers.aloc.enabled' => true,
            'past_questions.providers.aloc.rights_approved' => true,
            'past_questions.providers.aloc.api_key' => 'test-secret-key',
            'past_questions.providers.aloc.base_url' => 'https://aloc.example.test/api/v1',
            'past_questions.providers.aloc.syllabus_path' => '/syllabus',
            'past_questions.providers.aloc.attribution' => 'Powered by ALOC API',
        ]);
    }

    private function student(string $email): User
    {
        $user = User::query()->create([
            'name' => 'Live ALOC Student',
            'email' => $email,
            'password' => 'test-password',
            'status' => 'active',
        ]);
        $user->forceFill(['email_verified_at' => now()])->save();
        $role = Role::query()->firstOrCreate(['name' => 'student'], ['label' => 'Student']);
        $user->roles()->syncWithoutDetaching([$role->id]);

        return $user->fresh();
    }
}
