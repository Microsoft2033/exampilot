<?php

namespace App\Providers\PastQuestions;

use App\Contracts\PastQuestionProvider;
use App\Contracts\SubjectCatalogProvider;
use App\Contracts\SyllabusProvider;
use App\DataTransferObjects\ExternalQuestion;
use App\DataTransferObjects\ProviderFetchResult;
use App\DataTransferObjects\QuestionSearchCriteria;
use App\DataTransferObjects\SyllabusCriteria;
use App\DataTransferObjects\SyllabusResult;
use App\DataTransferObjects\SyllabusTopic;
use App\Exceptions\PastQuestionProviderException;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;

final class AlocAdapter implements PastQuestionProvider, SyllabusProvider, SubjectCatalogProvider
{
    public function key(): string
    {
        return 'aloc';
    }

    public function subjectCatalog(): array
    {
        $provider = config('past_questions.providers.aloc');
        $fallback = config('past_questions.subject_catalog_fallback', []);
        if (! ($provider['enabled'] ?? false) || ! ($provider['rights_approved'] ?? false) || blank($provider['api_key'] ?? null)) {
            return $fallback;
        }

        $cacheKey = 'aloc-subject-catalog:'.sha1((string) ($provider['base_url'] ?? ''));
        $cached = Cache::get($cacheKey);
        if (is_array($cached)) {
            return $cached;
        }

        try {
            $response = Http::baseUrl(rtrim($provider['base_url'], '/'))
                ->acceptJson()
                ->withHeader('X-API-Key', $provider['api_key'])
                ->connectTimeout(config('past_questions.connect_timeout'))
                ->timeout(config('past_questions.timeout'))
                ->get('/subjects');
        } catch (ConnectionException) {
            return $fallback;
        }

        $items = $response->successful() ? $response->json('data') : null;
        if (! is_array($items)) {
            return $fallback;
        }

        $subjects = [];
        foreach ($items as $item) {
            if (! is_array($item) || ! is_string($item['name'] ?? null) || ! is_string($item['displayName'] ?? null)) {
                continue;
            }

            $subjects[] = [
                'name' => Str::lower(trim($item['name'])),
                'display_name' => trim($item['displayName']),
                'aliases' => array_values(array_filter((array) ($item['aliases'] ?? []), 'is_string')),
                'exam_types' => array_values(array_filter(array_map(
                    static fn (mixed $examType): string => is_string($examType)
                        ? str_replace('-', '_', Str::lower(trim($examType)))
                        : '',
                    (array) ($item['examTypes'] ?? []),
                ))),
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
                    // ALOC rejects limit > 15 with HTTP 400; clamp here so
                    // callers can keep requesting larger logical pages.
                    'limit' => min($criteria->limit, 15),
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

        if ($response->status() === 404) {
            $notFound = $response->json();
            $error = is_array($notFound) ? (string) ($notFound['error'] ?? '') : '';
            $message = is_array($notFound) ? (string) ($notFound['message'] ?? '') : '';
            if ($error === 'not_found' || str_contains(strtolower($message), 'no questions found')) {
                Log::info('ALOC question search returned no coverage.', [
                    'exam_type' => $criteria->examType,
                    'subject' => $criteria->subject,
                    'year' => $criteria->year,
                    'hint' => substr((string) $response->body(), 0, 2000),
                ]);

                return new ProviderFetchResult(questions: [], nextCursor: null, hasMore: false);
            }
        }

        if (! $response->successful()) {
            Log::warning('ALOC question search rejected.', [
                'status' => $response->status(),
                'exam_type' => $criteria->examType,
                'subject' => $criteria->subject,
                'year' => $criteria->year,
                'hint' => substr((string) $response->body(), 0, 2000),
            ]);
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
            // Live ALOC responses carry the illustration under `imageUrl`; keep `image` as a fallback.
            $image = $item['imageUrl'] ?? $item['image'] ?? null;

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
                attribution: config('past_questions.providers.aloc.attribution_required', true)
                    ? config('past_questions.providers.aloc.attribution')
                    : null,
                explanation: is_string($item['solution'] ?? null) ? $item['solution'] : null,
                imageUrl: is_string($image) && Str::startsWith($image, 'https://') ? $image : null,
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

    public function syllabus(SyllabusCriteria $criteria): SyllabusResult
    {
        $provider = config('past_questions.providers.aloc');

        if (! $provider['enabled'] || blank($provider['api_key'])) {
            throw new PastQuestionProviderException('ALOC syllabus access is not configured.', 'disabled');
        }
        if (! ($provider['rights_approved'] ?? false)) {
            throw new PastQuestionProviderException('ALOC syllabus usage rights have not been approved.', 'rights_not_confirmed');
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
                ->get($provider['syllabus_path'] ?? '/syllabus', array_filter([
                    'examType' => $criteria->examType,
                    'subject' => $criteria->subject,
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

        if ($response->status() === 404) {
            $notFound = $response->json();
            $error = is_array($notFound) ? (string) ($notFound['error'] ?? '') : '';
            $message = is_array($notFound) ? (string) ($notFound['message'] ?? '') : '';
            if ($error === 'not_found' || str_contains(strtolower($message), 'no questions found') || str_contains(strtolower($message), 'no syllabus')) {
                Log::info('ALOC syllabus request returned no coverage.', [
                    'exam_type' => $criteria->examType,
                    'subject' => $criteria->subject,
                    'hint' => substr((string) $response->body(), 0, 2000),
                ]);

                return new SyllabusResult(topics: []);
            }
        }

        if (! $response->successful()) {
            Log::warning('ALOC syllabus request rejected.', [
                'status' => $response->status(),
                'exam_type' => $criteria->examType,
                'subject' => $criteria->subject,
                'hint' => substr((string) $response->body(), 0, 2000),
            ]);
            throw new PastQuestionProviderException('ALOC rejected the syllabus request.', 'request_failed', $response->status());
        }

        $payload = $response->json();
        if (! is_array($payload) || ! is_array($payload['data'] ?? null)) {
            throw new PastQuestionProviderException('ALOC returned an unexpected syllabus format.', 'invalid_response', $response->status());
        }

        $topics = [];
        foreach ($payload['data'] as $item) {
            $topic = $this->normalizeTopic($item, $criteria);
            if ($topic !== null) {
                $topics[] = $topic;
            }
        }

        $meta = is_array($payload['meta'] ?? null) ? $payload['meta'] : [];

        return new SyllabusResult(
            topics: $topics,
            attribution: config('past_questions.providers.aloc.attribution_required', true)
                ? config('past_questions.providers.aloc.attribution')
                : null,
            creditsUsed: is_numeric($meta['creditsUsed'] ?? null) ? (int) $meta['creditsUsed'] : null,
            creditsRemaining: is_numeric($meta['creditsRemaining'] ?? null) ? (int) $meta['creditsRemaining'] : null,
            requestId: is_string($meta['requestId'] ?? null) ? $meta['requestId'] : null,
        );
    }

    private function normalizeTopic(mixed $item, SyllabusCriteria $criteria): ?SyllabusTopic
    {
        if (! is_array($item)) {
            return null;
        }

        $title = $item['topic'] ?? $item['title'] ?? null;
        if (! is_string($title) || $title === '') {
            return null;
        }

        $objectives = [];
        foreach ((array) ($item['objectives'] ?? []) as $objective) {
            if (is_string($objective) && $objective !== '') {
                $objectives[] = $objective;
            }
        }

        $subtopics = [];
        foreach ((array) ($item['subtopics'] ?? $item['sub_topics'] ?? $item['subtopic'] ?? []) as $child) {
            $subtopic = $this->normalizeTopic($child, $criteria);
            if ($subtopic !== null) {
                $subtopics[] = $subtopic;
            }
        }

        return new SyllabusTopic(
            provider: $this->key(),
            externalId: is_string($item['id'] ?? null) ? $item['id'] : null,
            title: $title,
            description: is_string($item['description'] ?? null) ? $item['description'] : null,
            objectives: $objectives,
            subtopics: $subtopics,
            examType: is_string($item['examType'] ?? null) ? $item['examType'] : $criteria->examType,
            subject: is_string($item['subject'] ?? null) ? $item['subject'] : $criteria->subject,
        );
    }
}
