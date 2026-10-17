<?php

namespace Tests\Unit;

use App\DataTransferObjects\QuestionSearchCriteria;
use App\Exceptions\PastQuestionProviderException;
use App\Providers\PastQuestions\AlocAdapter;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class AlocAdapterTest extends TestCase
{
    public function test_filtered_search_uses_server_side_key_and_normalizes_pagination(): void
    {
        config([
            'past_questions.providers.aloc.enabled' => true,
            'past_questions.providers.aloc.api_key' => 'test-secret-key',
            'past_questions.providers.aloc.base_url' => 'https://aloc.example.test/api/v1',
        ]);
        Http::fake([
            'aloc.example.test/*' => Http::response([
                'data' => [[
                    'id' => 'aloc-123',
                    'text' => 'Which number is prime?',
                    'options' => ['a' => '4', 'b' => '5'],
                    'correctAnswer' => 'b',
                    'examType' => 'JAMB',
                    'subject' => 'Mathematics',
                    'year' => 2024,
                ]],
                'pagination' => ['nextCursor' => 'cursor-next', 'hasMore' => true],
                'meta' => ['creditsUsed' => 1, 'creditsRemaining' => 999, 'requestId' => 'req-1'],
            ]),
        ]);

        $result = (new AlocAdapter)->search(new QuestionSearchCriteria(
            examType: 'JAMB',
            subject: 'Mathematics',
            year: 2024,
            limit: 10,
        ), 'cursor-current');

        $this->assertCount(1, $result->questions);
        $this->assertSame('aloc-123', $result->questions[0]->externalId);
        $this->assertSame('B', $result->questions[0]->correctOption);
        $this->assertSame('cursor-next', $result->nextCursor);
        $this->assertTrue($result->hasMore);
        $this->assertSame(999, $result->creditsRemaining);
        Http::assertSent(fn (Request $request): bool =>
            $request->url() === 'https://aloc.example.test/api/v1/questions?examType=JAMB&subject=Mathematics&year=2024&country=NG&limit=10&cursor=cursor-current'
            && $request->hasHeader('X-API-Key', 'test-secret-key')
        );
    }

    public function test_disabled_provider_never_makes_a_request(): void
    {
        config([
            'past_questions.providers.aloc.enabled' => false,
            'past_questions.providers.aloc.api_key' => null,
        ]);
        Http::fake();

        try {
            (new AlocAdapter)->search(new QuestionSearchCriteria(subject: 'Mathematics'));
            $this->fail('Expected disabled provider exception.');
        } catch (PastQuestionProviderException $exception) {
            $this->assertSame('disabled', $exception->category);
        }

        Http::assertNothingSent();
    }
}
