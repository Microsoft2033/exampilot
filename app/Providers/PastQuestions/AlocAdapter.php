<?php

namespace App\Providers\PastQuestions;

use App\Contracts\PastQuestionProvider;
use App\DataTransferObjects\ExternalQuestion;
use App\DataTransferObjects\ProviderFetchResult;
use App\DataTransferObjects\QuestionSearchCriteria;
use App\Exceptions\PastQuestionProviderException;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;

final class AlocAdapter implements PastQuestionProvider
{
    public function key(): string
    {
        return 'aloc';
    }

    public function search(QuestionSearchCriteria $criteria, ?string $cursor = null): ProviderFetchResult
    {
        $provider = config('past_questions.providers.aloc');

        if (! $provider['enabled'] || blank($provider['api_key'])) {
            throw new PastQuestionProviderException('ALOC question access is not configured.', 'disabled');
        }
        if (! ($provider['rights_approved'] ?? false)) {
            throw new PastQuestionProviderException('ALOC question usage rights have not been approved.', 'rights_not_confirmed');
        }

        if (app()->environment('production') && ! Str::startsWith($provider['base_url'], 'https://')) {
            throw new PastQuestionProviderException('ALOC must use HTTPS in production.', 'invalid_configuration');
        }

        try {
            $response = Http::baseUrl(rtrim($provider['base_url'], '/'))
                ->acceptJson()
                ->withHeader('X-API-Key', $provider['api_key'])
                ->connectTimeout(config('past_questions.connect_timeout'))
                ->timeout(config('past_questions.timeout'))
                ->get('/questions', array_filter([
                    'examType' => $criteria->examType,
                    'subject' => $criteria->subject,
                    'year' => $criteria->year,
                    'country' => $criteria->country,
                    'limit' => $criteria->limit,
                    'cursor' => $cursor,
                ], static fn (mixed $value): bool => $value !== null && $value !== ''));
        } catch (ConnectionException $exception) {
            throw new PastQuestionProviderException('ALOC could not be reached. Please try again later.', 'unavailable', null, $exception);
        }

        if ($response->unauthorized()) {
            throw new PastQuestionProviderException('ALOC rejected the configured API credentials.', 'authentication', 401);
        }

        if ($response->status() === 403) {
            throw new PastQuestionProviderException('ALOC denied this request. Check the account tier and request parameters.', 'forbidden', 403);
        }

        if ($response->tooManyRequests()) {
            throw new PastQuestionProviderException('ALOC rate limit reached. Retry after the provider reset window.', 'rate_limited', 429);
        }

        if ($response->serverError()) {
            throw new PastQuestionProviderException('ALOC is temporarily unavailable.', 'unavailable', $response->status());
        }

        if (! $response->successful()) {
            throw new PastQuestionProviderException('ALOC rejected the question search request.', 'request_failed', $response->status());
        }

        $payload = $response->json();
        if (! is_array($payload) || ! is_array($payload['data'] ?? null)) {
            throw new PastQuestionProviderException('ALOC returned an unexpected response format.', 'invalid_response', $response->status());
        }

        $questions = [];
        foreach ($payload['data'] as $item) {
            if (! is_array($item) || ! is_string($item['id'] ?? null) || ! is_string($item['text'] ?? null) || ! is_array($item['options'] ?? null)) {
                throw new PastQuestionProviderException('ALOC returned a question with an unexpected format.', 'invalid_response', $response->status());
            }

            $options = [];
            foreach ($item['options'] as $key => $value) {
                if (! is_string($key) || ! is_string($value)) {
                    throw new PastQuestionProviderException('ALOC returned malformed question options.', 'invalid_response', $response->status());
                }
                $options[Str::upper($key)] = $value;
            }

            $answer = is_string($item['correctAnswer'] ?? null) ? Str::upper($item['correctAnswer']) : null;

            $questions[] = new ExternalQuestion(
                provider: $this->key(),
                externalId: $item['id'],
                stem: $item['text'],
                options: $options,
                correctOption: $answer !== null && array_key_exists($answer, $options) ? $answer : null,
                examType: is_string($item['examType'] ?? null) ? $item['examType'] : null,
                subject: is_string($item['subject'] ?? null) ? $item['subject'] : null,
                year: is_numeric($item['year'] ?? null) ? (int) $item['year'] : null,
                passage: is_string($item['section'] ?? null) ? $item['section'] : null,
                country: is_string($item['country'] ?? null) ? $item['country'] : null,
                sourceName: config('past_questions.providers.aloc.name', 'ALOC Station'),
                attribution: config('past_questions.providers.aloc.attribution'),
                explanation: is_string($item['solution'] ?? null) ? $item['solution'] : null,
                imageUrl: is_string($item['image'] ?? null) && Str::startsWith($item['image'], 'https://') ? $item['image'] : null,
            );
        }

        $pagination = is_array($payload['pagination'] ?? null) ? $payload['pagination'] : [];
        $meta = is_array($payload['meta'] ?? null) ? $payload['meta'] : [];

        return new ProviderFetchResult(
            questions: $questions,
            nextCursor: is_string($pagination['nextCursor'] ?? null) ? $pagination['nextCursor'] : null,
            hasMore: (bool) ($pagination['hasMore'] ?? false),
            creditsUsed: is_numeric($meta['creditsUsed'] ?? null) ? (int) $meta['creditsUsed'] : null,
            creditsRemaining: is_numeric($meta['creditsRemaining'] ?? null) ? (int) $meta['creditsRemaining'] : null,
            requestId: is_string($meta['requestId'] ?? null) ? $meta['requestId'] : null,
        );
    }
}
