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
        $questions = [];
        $gradableCount = 0;
        $searchId = null;

        if ($results !== null) {
            $searchId = (string) Str::uuid();
            Cache::put(
                $this->searchCacheKey((int) $request->user()->id, $searchId),
                ['user_id' => (int) $request->user()->id, 'providers' => $results->providers],
                now()->addMinutes((int) config('past_questions.external_search_cache_minutes', 15)),
            );

            foreach ($results->providers as $result) {
                foreach ($result->questions as $question) {
                    if ($question->correctOption !== null && array_key_exists($question->correctOption, $question->options)) {
                        $gradableCount++;
                    }

                    // Build a source-neutral public projection. Answer keys and explanations
                    // stay server-side until the learner submits the temporary practice set.
                    $questions[] = [
                        'stem' => $question->stem,
                        'options' => $question->options,
                        'exam_type' => $question->examType,
                        'subject' => $question->subject,
                        'year' => $question->year,
                        'passage' => $question->passage,
                        'image_url' => $question->imageUrl,
                        'institution' => $question->institution,
                        'attribution' => $question->attribution,
                        'attribution_url' => $question->provider === 'aloc' && filled($question->attribution)
                            ? 'https://aloc.com.ng'
                            : null,
                    ];
                }
            }
        }

        $errors = $results?->errors ?? [];
        $activeSourceCount = collect($providerDefinitions)->filter(static fn (array $definition): bool => (bool) ($definition['enabled'] ?? false)
            && (bool) ($definition['rights_approved'] ?? false)
            && filled($definition['api_key'] ?? null))->count();

        return view('practice.external', [
            'examType' => $data['exam_type'] ?? '',
            'subject' => $data['subject'] ?? '',
            'year' => $data['year'] ?? '',
            'hasSearch' => $hasSearch,
            'searchId' => $searchId,
            'questions' => $questions,
            'gradableCount' => $gradableCount,
            'hasSearchIssues' => $hasSearch && (count($errors) > 0 || $activeSourceCount === 0),
            'activeSourceCount' => $activeSourceCount,
        ]);
    }

    private function searchCacheKey(int $userId, string $searchId): string
    {
        return "external-question-search:{$userId}:{$searchId}";
    }
}
