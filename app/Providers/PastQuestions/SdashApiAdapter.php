<?php

namespace App\Providers\PastQuestions;

use App\Contracts\PastQuestionProvider;
use App\Contracts\SubjectCatalogProvider;
use App\DataTransferObjects\ExternalQuestion;
use App\DataTransferObjects\ProviderFetchResult;
use App\DataTransferObjects\QuestionSearchCriteria;
use App\Exceptions\PastQuestionProviderException;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;

final class SdashApiAdapter implements PastQuestionProvider, SubjectCatalogProvider
{
    public function key(): string
    {
        return 'sdashapi';
    }

    public function subjectCatalog(): array
    {
        $provider = config('past_questions.providers.sdashapi');
        $fallback = config('past_questions.subject_catalog_fallback', []);
        if (! ($provider['enabled'] ?? false) || ! ($provider['rights_approved'] ?? false) || blank($provider['api_key'] ?? null)) {
            return $fallback;
        }

        $cacheKey = 'sdashapi-subject-catalog:'.sha1((string) ($provider['base_url'] ?? ''));
        $cached = Cache::get($cacheKey);
        if (is_array($cached)) {
            return $cached;
        }

        try {
            $response = Http::baseUrl(rtrim($provider['base_url'], '/'))
                ->acceptJson()
                ->withHeader('AccessToken', $provider['api_key'])
                ->connectTimeout(config('past_questions.connect_timeout'))
                ->timeout(config('past_questions.timeout'))
                ->get('/v1/subjects');
        } catch (ConnectionException) {
            return $fallback;
        }

        $items = $response->successful() ? $response->json('data') : null;
        if (! is_array($items)) {
            return $fallback;
        }

        $subjects = [];
        foreach ($items as $item) {
            if (! is_array($item) || ! is_string($item['slug'] ?? null) || ! is_string($item['name'] ?? null)) {
                continue;
            }

            $subjects[] = [
                'name' => Str::lower(trim($item['slug'])),
                'display_name' => trim($item['name']),
                'aliases' => [],
                'exam_types' => ['waec', 'neco'],
            ];
        }

        if ($subjects === []) {
            return $fallback;
        }

        usort($subjects, static fn (array $left, array $right): int => strcasecmp($left['display_name'], $right['display_name']));
        Cache::put($cacheKey, $subjects, now()->addHours(12));

        return $subjects;
    }

    public function search(QuestionSearchCriteria $criteria, ?string $cursor = null): ProviderFetchResult
    {
        $provider = config('past_questions.providers.sdashapi');

        if (! $provider['enabled'] || blank($provider['api_key'])) {
            throw new PastQuestionProviderException('SdashAPI question access is not configured.', 'disabled');
        }
        if (! ($provider['rights_approved'] ?? false)) {
            throw new PastQuestionProviderException('SdashAPI question usage rights have not been approved.', 'rights_not_confirmed');
        }

        $page = 1;
        if ($cursor !== null) {
            if (! ctype_digit($cursor) || (int) $cursor < 1) {
                throw new PastQuestionProviderException('SdashAPI received an invalid page cursor.', 'invalid_cursor');
            }

            $page = (int) $cursor;
        }

        if ($criteria->country !== null && ! in_array(Str::upper($criteria->country), ['NG'], true)) {
            throw new PastQuestionProviderException('SdashAPI V1 does not support this country filter.', 'not_supported');
        }

        try {
            $response = Http::baseUrl(rtrim($provider['base_url'], '/'))
                ->acceptJson()
                ->withHeader('AccessToken', $provider['api_key'])
                ->connectTimeout(config('past_questions.connect_timeout'))
                ->timeout(config('past_questions.timeout'))
                ->get('/v1/q', array_filter([
                    'type' => $this->examType($criteria->examType),
                    'subject' => $this->subjectSlug($criteria->subject),
                    'year' => $criteria->year,
                    'limit' => $criteria->limit,
                    'page' => $page,
                ], static fn (mixed $value): bool => $value !== null && $value !== ''));
        } catch (ConnectionException $exception) {
            throw new PastQuestionProviderException('SdashAPI could not be reached. Please try again later.', 'unavailable', null, $exception);
        }

        if ($response->unauthorized()) {
            throw new PastQuestionProviderException('SdashAPI rejected the configured API credentials.', 'authentication', 401);
        }
        if ($response->status() === 403) {
            throw new PastQuestionProviderException('SdashAPI denied this request. Check the account plan and access.', 'forbidden', 403);
        }
        if ($response->tooManyRequests()) {
            throw new PastQuestionProviderException('SdashAPI quota or rate limit reached.', 'rate_limited', 429);
        }
        if ($response->status() === 404) {
            return new ProviderFetchResult(questions: [], creditsUsed: 1);
        }
        if ($response->serverError()) {
            throw new PastQuestionProviderException('SdashAPI is temporarily unavailable.', 'unavailable', $response->status());
        }
        if (! $response->successful()) {
            throw new PastQuestionProviderException('SdashAPI rejected the question search request.', 'request_failed', $response->status());
        }

        $payload = $response->json();
        if (! is_array($payload) || (int) ($payload['status'] ?? 0) !== 200 || ! array_key_exists('data', $payload)) {
            throw new PastQuestionProviderException('SdashAPI returned an unexpected response format.', 'invalid_response', $response->status());
        }

        $items = is_array($payload['data']) && array_is_list($payload['data'])
            ? $payload['data']
            : [$payload['data']];
        $questions = [];

        foreach ($items as $item) {
            if (! is_array($item)) {
                throw new PastQuestionProviderException('SdashAPI returned a question with an unexpected format.', 'invalid_response', $response->status());
            }

            $id = $item['id'] ?? null;
            $stem = $item['question'] ?? null;
            $rawOptions = $item['option'] ?? null;
            if ((! is_string($id) && ! is_int($id)) || ! is_string($stem) || ! is_array($rawOptions)) {
                throw new PastQuestionProviderException('SdashAPI returned a question with missing required fields.', 'invalid_response', $response->status());
            }

            $options = [];
            foreach ($rawOptions as $key => $value) {
                if (! is_string($key) || ! is_string($value)) {
                    throw new PastQuestionProviderException('SdashAPI returned malformed question options.', 'invalid_response', $response->status());
                }
                $options[Str::upper($key)] = $value;
            }

            $answer = is_string($item['answer'] ?? null) ? Str::upper($item['answer']) : null;
            $examType = is_string($item['examtype'] ?? null) ? $this->normalizeExamType($item['examtype']) : $this->examType($criteria->examType);
            $yearValue = $item['examyear'] ?? $item['year'] ?? $criteria->year;
            $image = is_string($item['image'] ?? null) && Str::startsWith($item['image'], 'https://') ? $item['image'] : null;

            $questions[] = new ExternalQuestion(
                provider: $this->key(),
                externalId: (string) $id,
                stem: $stem,
                options: $options,
                correctOption: $answer !== null && array_key_exists($answer, $options) ? $answer : null,
                examType: $examType,
                subject: is_string($item['subject'] ?? null) ? $item['subject'] : $criteria->subject,
                year: is_numeric($yearValue) ? (int) $yearValue : null,
                passage: is_string($item['section'] ?? null) ? $item['section'] : null,
                country: 'NG',
                sourceName: config('past_questions.providers.sdashapi.name', 'SdashAPI'),
                attribution: config('past_questions.providers.sdashapi.attribution'),
                explanation: is_string($item['solution'] ?? null) ? $item['solution'] : null,
                imageUrl: $image,
                institution: is_string($item['university'] ?? null) ? $item['university'] : null,
            );
        }

        $pagination = is_array($payload['pagination'] ?? null) ? $payload['pagination'] : [];
        $hasMore = (bool) ($pagination['has_more'] ?? false);

        return new ProviderFetchResult(
            questions: $questions,
            nextCursor: $hasMore ? (string) ($page + 1) : null,
            hasMore: $hasMore,
            creditsUsed: 1,
        );
    }

    private function examType(?string $examType): ?string
    {
        if ($examType === null) {
            return null;
        }

        return match (Str::lower(str_replace(['-', '_', ' '], '', $examType))) {
            'jamb', 'utme' => 'utme',
            'waec', 'wassce' => 'wassce',
            'postutme' => 'post-utme',
            'neco' => 'neco',
            'university' => 'university',
            default => Str::lower($examType),
        };
    }

    private function subjectSlug(?string $subject): ?string
    {
        if ($subject === null) {
            return null;
        }

        return match (Str::lower(str_replace(['_', ' '], '-', $subject))) {
            'agricultural-science' => 'agriculture',
            'christian-religious-studies' => 'crk',
            'islamic-religious-studies' => 'irk',
            'civic-education' => 'civiledu',
            'computer-studies' => 'computer',
            'english-language' => 'english',
            'literature-in-english' => 'englishlit',
            default => Str::lower($subject),
        };
    }

    private function normalizeExamType(string $examType): string
    {
        return match (Str::lower(str_replace(['-', '_', ' '], '', $examType))) {
            'jamb', 'utme' => 'jamb',
            'waec', 'wassce' => 'waec',
            'postutme' => 'post_utme',
            'neco' => 'neco',
            default => Str::lower($examType),
        };
    }
}
