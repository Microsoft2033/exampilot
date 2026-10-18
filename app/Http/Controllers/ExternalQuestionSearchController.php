<?php

namespace App\Http\Controllers;

use App\DataTransferObjects\ExternalQuestion;
use App\DataTransferObjects\QuestionSearchCriteria;
use App\Services\Questions\PastQuestionProviderRegistry;
use Illuminate\Http\Request;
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

        $sourceNames = collect(config('past_questions.providers', []))
            ->mapWithKeys(fn (array $definition, string $key) => [$key => (string) ($definition['name'] ?? ucfirst($key))]);
        $questionsByProvider = [];
        $providerMeta = [];

        if ($results !== null) {
            foreach ($results->providers as $key => $result) {
                $providerMeta[$key] = [
                    'name' => $sourceNames[$key] ?? ucfirst($key),
                    'count' => count($result->questions),
                    'attribution' => $result->questions[0]->attribution ?? null,
                    'has_more' => $result->hasMore,
                ];

                // Build an explicit public projection. Provider answer keys and explanations
                // stay server-side until a rights-aware attempt flow is implemented.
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
            'providerMeta' => $providerMeta,
            'questionsByProvider' => $questionsByProvider,
            'providerErrors' => collect($errors)->mapWithKeys(fn (string $category, string $key) => [
                $key => $errorMessages[$category] ?? 'This source could not return questions.',
            ])->all(),
            'activeSourceCount' => count($providers->enabledKeys()),
            'configuredSources' => collect(config('past_questions.providers', []))->map(fn (array $definition, string $key) => [
                'key' => $key,
                'name' => (string) ($definition['name'] ?? ucfirst($key)),
                'enabled' => (bool) ($definition['enabled'] ?? false),
                'rights_approved' => (bool) ($definition['rights_approved'] ?? false),
            ])->values(),
        ]);
    }
}
