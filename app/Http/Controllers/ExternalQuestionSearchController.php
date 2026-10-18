<?php

namespace App\Http\Controllers;

use App\DataTransferObjects\ExternalQuestion;
use App\DataTransferObjects\QuestionSearchCriteria;
use App\Services\Questions\PastQuestionProviderRegistry;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;
use Illuminate\View\View;

final class ExternalQuestionSearchController
{
    public function __invoke(Request $request, PastQuestionProviderRegistry $providers): View
    {
        $data = $request->validate([
            'exam_type' => ['nullable', 'string', 'in:jamb,waec,neco,post_utme,university'],
            'subject' => ['nullable', 'string', 'max:80'],
            'year' => ['nullable', 'integer', 'between:1900,2100'],
        ]);

        $hasSearch = filled($data['exam_type'] ?? null)
            || filled($data['subject'] ?? null)
            || filled($data['year'] ?? null);
        $results = null;

        if ($hasSearch) {
            $criteria = new QuestionSearchCriteria(
                examType: $data['exam_type'] ?? null,
                subject: isset($data['subject']) ? trim($data['subject']) : null,
                year: isset($data['year']) ? (int) $data['year'] : null,
                country: 'NG',
                limit: 20,
            );
            $results = $providers->searchAll($criteria);
        }

        $providerDefinitions = config('past_questions.providers', []);
        $sourceNames = collect($providerDefinitions)
            ->mapWithKeys(fn (array $definition, string $key) => [$key => (string) ($definition['name'] ?? ucfirst($key))]);
        $questionsByProvider = [];
        $providerMeta = [];
        $searchId = null;

        if ($results !== null) {
            $searchId = (string) Str::uuid();
            Cache::put(
                $this->searchCacheKey((int) $request->user()->id, $searchId),
                ['user_id' => (int) $request->user()->id, 'providers' => $results->providers],
                now()->addMinutes((int) config('past_questions.external_search_cache_minutes', 15)),
            );

            foreach ($results->providers as $key => $result) {
                $providerMeta[$key] = [
                    'name' => $sourceNames[$key] ?? ucfirst($key),
                    'count' => count($result->questions),
                    'gradable_count' => count(array_filter($result->questions, static fn (ExternalQuestion $question): bool => $question->correctOption !== null && array_key_exists($question->correctOption, $question->options))),
                    'attribution' => $result->questions[0]->attribution ?? null,
                    'has_more' => $result->hasMore,
                ];

                // Build an explicit public projection. Answer keys and explanations stay
                // server-side until the learner submits a temporary practice attempt.
                $questionsByProvider[$key] = array_map(static fn (ExternalQuestion $question): array => [
                    'stem' => $question->stem,
                    'options' => $question->options,
                    'exam_type' => $question->examType,
                    'subject' => $question->subject,
                    'year' => $question->year,
                    'passage' => $question->passage,
                    'image_url' => $question->imageUrl,
                    'institution' => $question->institution,
                ], $result->questions);
            }
        }

        $errors = $results?->errors ?? [];
        $errorMessages = [
            'disabled' => 'This source is not configured yet.',
            'rights_not_confirmed' => 'Usage rights have not been approved for this source.',
            'authentication' => 'The source rejected its API credentials.',
            'forbidden' => 'The source denied access for the current account or plan.',
            'rate_limited' => 'The source limit was reached. Try again later.',
            'unavailable' => 'The source is temporarily unavailable.',
            'invalid_response' => 'The source returned data in an unexpected format.',
            'invalid_configuration' => 'The source is not configured correctly.',
            'not_supported' => 'The source does not support these search filters.',
            'request_failed' => 'The source could not complete this search.',
        ];

        return view('practice.external', [
            'examType' => $data['exam_type'] ?? '',
            'subject' => $data['subject'] ?? '',
            'year' => $data['year'] ?? '',
            'hasSearch' => $hasSearch,
            'searchId' => $searchId,
            'providerMeta' => $providerMeta,
            'questionsByProvider' => $questionsByProvider,
            'providerErrors' => collect($errors)->mapWithKeys(fn (string $category, string $key) => [
                $key => $errorMessages[$category] ?? 'This source could not return questions.',
            ])->all(),
            'activeSourceCount' => collect($providerDefinitions)->filter(static fn (array $definition): bool => (bool) ($definition['enabled'] ?? false)
                && (bool) ($definition['rights_approved'] ?? false)
                && filled($definition['api_key'] ?? null))->count(),
            'configuredSources' => collect($providerDefinitions)->map(fn (array $definition, string $key) => [
                'key' => $key,
                'name' => (string) ($definition['name'] ?? ucfirst($key)),
                'enabled' => (bool) ($definition['enabled'] ?? false),
                'rights_approved' => (bool) ($definition['rights_approved'] ?? false),
                'available' => (bool) ($definition['enabled'] ?? false)
                    && (bool) ($definition['rights_approved'] ?? false)
                    && filled($definition['api_key'] ?? null),
            ])->values(),
        ]);
    }

    private function searchCacheKey(int $userId, string $searchId): string
    {
        return "external-question-search:{$userId}:{$searchId}";
    }
}
