<?php

namespace Tests\Feature;

use App\Models\Role;
use App\Models\User;
use App\Models\UserEntitlement;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class AlocLearnerFlowsTest extends TestCase
{
    use RefreshDatabase;

    private function enableAloc(): void
    {
        config([
            'past_questions.providers.aloc.enabled' => true,
            'past_questions.providers.aloc.rights_approved' => true,
            'past_questions.providers.aloc.api_key' => 'test-secret-key',
            'past_questions.providers.aloc.base_url' => 'https://aloc.example.test/api/v1',
            'past_questions.providers.aloc.syllabus_path' => '/syllabus',
            'past_questions.providers.sdashapi.enabled' => false,
            'past_questions.providers.sdashapi.rights_approved' => false,
        ]);
    }

    private function verifiedStudent(bool $withMockEntitlement = false): User
    {
        $user = User::query()->create([
            'name' => 'Aloc Student',
            'email' => 'aloc-student-'.uniqid().'@example.test',
            'password' => 'secret123',
            'status' => 'active',
        ]);
        $user->forceFill(['email_verified_at' => now()])->save();
        $role = Role::query()->firstOrCreate(['name' => 'student'], ['label' => 'Student']);
        $user->roles()->syncWithoutDetaching([$role->id]);

        if ($withMockEntitlement) {
            UserEntitlement::query()->create([
                'user_id' => $user->id,
                'entitlement_key' => 'mock_exams',
                'value' => ['enabled' => true],
                'source_type' => 'test',
                'source_id' => 'aloc-flows',
                'starts_at' => now()->subMinute(),
                'ends_at' => null,
                'status' => 'active',
            ]);
        }

        return $user->fresh();
    }

    private function scoredQuestion(string $id): array
    {
        return [
            'id' => $id,
            'text' => "Question {$id}: which number is prime?",
            'options' => ['a' => '4', 'b' => '5'],
            'correctAnswer' => 'b',
            'examType' => 'JAMB',
            'subject' => 'Mathematics',
            'year' => 2024,
        ];
    }

    public function test_practice_uses_aloc_live_search(): void
    {
        $this->enableAloc();
        Http::fake([
            'aloc.example.test/*' => Http::response([
                'data' => [$this->scoredQuestion('aloc-123')],
                'pagination' => ['nextCursor' => null, 'hasMore' => false],
                'meta' => ['creditsUsed' => 1, 'creditsRemaining' => 999, 'requestId' => 'req-1'],
            ]),
        ]);

        $response = $this->actingAs($this->verifiedStudent())->get(route('practice.index', [
            'exam_type' => 'jamb',
            'subject' => 'Mathematics',
            'year' => 2024,
        ]));

        $response->assertOk();
        $response->assertSee('Question aloc-123: which number is prime?');
        $response->assertSee('1 questions available to practise');
        Http::assertSent(fn ($request): bool => str_starts_with($request->url(), 'https://aloc.example.test/api/v1/questions'));
    }

    public function test_syllabus_comes_from_aloc(): void
    {
        $this->enableAloc();
        Http::fake([
            'aloc.example.test/*' => Http::response([
                'data' => [[
                    'title' => 'Number and Numeration',
                    'description' => 'Whole numbers, fractions, and decimals.',
                    'objectives' => ['Identify prime numbers'],
                    'subtopics' => [['title' => 'Prime numbers']],
                    'examType' => 'JAMB',
                    'subject' => 'Mathematics',
                ]],
                'meta' => ['creditsUsed' => 1, 'creditsRemaining' => 999, 'requestId' => 'req-syl-1'],
            ]),
        ]);

        $response = $this->actingAs($this->verifiedStudent())->get(route('syllabus.index', [
            'exam_type' => 'jamb',
            'subject' => 'Mathematics',
        ]));

        $response->assertOk();
        $response->assertSee('Number and Numeration');
        $response->assertSee('Prime numbers');
        Http::assertSent(fn ($request): bool => str_starts_with($request->url(), 'https://aloc.example.test/api/v1/syllabus'));
    }

    public function test_mock_exam_follows_aloc_cursors_until_paper_is_full(): void
    {
        $this->enableAloc();

        $firstPage = [];
        for ($i = 1; $i <= 6; $i++) {
            $firstPage[] = $this->scoredQuestion("page1-{$i}");
        }
        $secondPage = [];
        for ($i = 1; $i <= 6; $i++) {
            $secondPage[] = $this->scoredQuestion("page2-{$i}");
        }

        Http::fake([
            'aloc.example.test/*' => Http::sequence()
                ->push([
                    'data' => $firstPage,
                    'pagination' => ['nextCursor' => 'cursor-page-2', 'hasMore' => true],
                    'meta' => ['creditsUsed' => 1, 'creditsRemaining' => 999, 'requestId' => 'req-1'],
                ])
                ->push([
                    'data' => $secondPage,
                    'pagination' => ['nextCursor' => null, 'hasMore' => false],
                    'meta' => ['creditsUsed' => 1, 'creditsRemaining' => 998, 'requestId' => 'req-2'],
                ]),
        ]);

        $response = $this->actingAs($this->verifiedStudent(true))->post(route('mock-exams.attempts.start'), [
            'exam_type' => 'jamb',
            'subject' => 'Mathematics',
            'question_count' => 10,
            'duration_minutes' => 30,
        ]);

        $response->assertRedirect();
        $this->assertSame(2, Http::recorded(fn ($request): bool => str_contains($request->url(), '/questions'))->count());
    }
}
