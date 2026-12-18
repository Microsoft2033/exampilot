<?php

namespace Tests\Unit;

use App\DataTransferObjects\SyllabusCriteria;
use App\Exceptions\PastQuestionProviderException;
use App\Providers\PastQuestions\AlocAdapter;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class AlocSyllabusTest extends TestCase
{
    public function test_syllabus_uses_server_side_key_and_normalizes_topics(): void
    {
        config([
            'past_questions.providers.aloc.enabled' => true,
            'past_questions.providers.aloc.rights_approved' => true,
            'past_questions.providers.aloc.api_key' => 'test-secret-key',
            'past_questions.providers.aloc.base_url' => 'https://aloc.example.test/api/v1',
            'past_questions.providers.aloc.syllabus_path' => '/syllabus',
        ]);
        Http::fake([
            'aloc.example.test/*' => Http::response([
                'data' => [[
                    'id' => 'topic-1',
                    'title' => 'Number and Numeration',
                    'description' => 'Whole numbers and place value.',
                    'objectives' => ['Identify prime numbers', 'Round to decimal places'],
                    'subtopics' => [[
                        'title' => 'Fractions',
                        'objectives' => ['Add fractions'],
                    ]],
                    'examType' => 'JAMB',
                    'subject' => 'Mathematics',
                ], [
                    'description' => 'Entries without a string title or topic are dropped.',
                ]],
                'meta' => ['creditsUsed' => 2, 'creditsRemaining' => 998, 'requestId' => 'syl-1'],
            ]),
        ]);

        $result = (new AlocAdapter)->syllabus(new SyllabusCriteria(
            examType: 'jamb',
            subject: 'Mathematics',
        ));

        $this->assertCount(1, $result->topics);
        $topic = $result->topics[0];
        $this->assertSame('Number and Numeration', $topic->title);
        $this->assertSame('Whole numbers and place value.', $topic->description);
        $this->assertSame(['Identify prime numbers', 'Round to decimal places'], $topic->objectives);
        $this->assertCount(1, $topic->subtopics);
        $this->assertSame('Fractions', $topic->subtopics[0]->title);
        $this->assertSame(['Add fractions'], $topic->subtopics[0]->objectives);
        $this->assertSame(2, $result->creditsUsed);
        $this->assertSame(998, $result->creditsRemaining);
        Http::assertSent(fn (Request $request): bool =>
            $request->url() === 'https://aloc.example.test/api/v1/syllabus?examType=jamb&subject=Mathematics'
            && $request->hasHeader('X-API-Key', 'test-secret-key')
        );
    }

    public function test_syllabus_without_rights_approval_never_makes_a_request(): void
    {
        config([
            'past_questions.providers.aloc.enabled' => true,
            'past_questions.providers.aloc.rights_approved' => false,
            'past_questions.providers.aloc.api_key' => 'test-secret-key',
        ]);
        Http::fake();

        try {
            (new AlocAdapter)->syllabus(new SyllabusCriteria(subject: 'Mathematics'));
            $this->fail('Expected rights-gated syllabus exception.');
        } catch (PastQuestionProviderException $exception) {
            $this->assertSame('rights_not_confirmed', $exception->category);
        }

        Http::assertNothingSent();
    }

    public function test_syllabus_treats_aloc_no_coverage_as_an_empty_result(): void
    {
        config([
            'past_questions.providers.aloc.enabled' => true,
            'past_questions.providers.aloc.rights_approved' => true,
            'past_questions.providers.aloc.api_key' => 'test-secret-key',
            'past_questions.providers.aloc.base_url' => 'https://aloc.example.test/api/v1',
            'past_questions.providers.aloc.syllabus_path' => '/syllabus',
        ]);
        Http::fake([
            'aloc.example.test/*' => Http::response([
                'error' => 'not_found',
                'message' => 'No questions found matching the requested filters.',
            ], 404),
        ]);

        $result = (new AlocAdapter)->syllabus(new SyllabusCriteria(
            examType: 'waec',
            subject: 'Mathematics',
        ));

        $this->assertCount(0, $result->topics);
    }
}
