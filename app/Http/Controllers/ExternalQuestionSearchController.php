<?php

namespace App\Http\Controllers;

use App\DataTransferObjects\QuestionSearchCriteria;
use App\Services\Questions\PastQuestionProviderRegistry;
use Illuminate\Validation\Rule;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Illuminate\View\View;

final class ExternalQuestionSearchController
{
    public function __invoke(Request $request, PastQuestionProviderRegistry $providers): View
    {
        $requestedExamType = is_string($request->input('exam_type')) ? strtolower($request->input('exam_type')) : null;
        $subjects = $providers->subjectCatalog($requestedExamType);
        $availableSubjects = $this->availableSubjects($subjects, $requestedExamType);
        $subjectInput = $request->input('subject');
        if (is_string($subjectInput) && filled($subjectInput)) {
            $request->merge(['subject' => $this->canonicalSubject($subjectInput, $subjects)]);
        }

        $data = $request->validate([
            'exam_type' => ['nullable', 'string', 'in:jamb,waec,neco,post_utme,state'],
            'subject' => ['nullable', 'string', 'max:80', Rule::in(array_column($availableSubjects, 'name'))],
            'year' => ['nullable', 'integer', 'between:1990,2030'],
            'page_cursor' => ['nullable', 'string', 'max:200'],
        ]);

        $hasSearch = filled($data['exam_type'] ?? null)
            || filled($data['subject'] ?? null)
            || filled($data['year'] ?? null);
        $results = null;
        $pageCursor = $data['page_cursor'] ?? null;
        $pageNumber = is_string($pageCursor) && ctype_digit($pageCursor) ? max(1, (int) $pageCursor) : 1;

        if ($hasSearch) {
            $criteria = new QuestionSearchCriteria(
                examType: $data['exam_type'] ?? null,
                subject: $data['subject'] ?? null,
                year: isset($data['year']) ? (int) $data['year'] : null,
                country: 'NG',
                limit: 20,
            );
            $cursorKey = match ($criteria->examType) {
                'jamb' => 'aloc',
                'waec', 'neco' => 'sdashapi',
                default => null,
            };
            $results = $providers->searchAll($criteria, $cursorKey !== null && $pageCursor !== null
                ? [$cursorKey => $pageCursor]
                : []);

            $providerQuestionCounts = [];
            foreach ($results->providers as $providerKey => $providerResult) {
                $providerQuestionCounts[$providerKey] = count($providerResult->questions);
            }

            if (count($results->errors) > 0 || array_sum($providerQuestionCounts) === 0) {
                $alocDefinition = config('past_questions.providers.aloc', []);
                Log::warning('External question search returned no usable questions.', [
                    'exam_type' => $criteria->examType,
                    'subject' => $criteria->subject,
                    'year' => $criteria->year,
                    'provider_errors' => $results->errors,
                    'provider_question_counts' => $providerQuestionCounts,
                    'registry_enabled_keys' => $providers->enabledKeys(),
                    'aloc_enabled' => (bool) ($alocDefinition['enabled'] ?? false),
                    'aloc_rights_approved' => (bool) ($alocDefinition['rights_approved'] ?? false),
                    'aloc_key_present' => filled($alocDefinition['api_key'] ?? null),
                    'aloc_base_url' => $alocDefinition['base_url'] ?? null,
                ]);
            }
        }

        $providerDefinitions = config('past_questions.providers', []);
        $questions = [];
        $gradableCount = 0;
        $searchId = null;
        $nextPageCursor = null;
        $previousPageCursor = $pageNumber > 1 ? (string) ($pageNumber - 1) : null;

        if ($results !== null) {
            $searchId = (string) Str::uuid();
            Cache::put(
                $this->searchCacheKey((int) $request->user()->id, $searchId),
                ['user_id' => (int) $request->user()->id, 'providers' => $results->providers],
                now()->addMinutes((int) config('past_questions.external_search_cache_minutes', 15)),
            );

            foreach ($results->providers as $result) {
                if ($result->hasMore && is_string($result->nextCursor)) {
                    $nextPageCursor = $result->nextCursor;
                }
                foreach ($result->questions as $question) {
                    if ($question->correctOption !== null && array_key_exists($question->correctOption, $question->options)) {
                        $gradableCount++;
                    }

                    // Build a source-neutral public projection. Answer keys and explanations
                    // stay server-side until the learner submits the temporary practice set.
                    $questions[] = [
                        'stem' => $question->stem,
                        'options' => $question->options,
                        'gradable' => $question->correctOption !== null
                            && array_key_exists($question->correctOption, $question->options),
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
            'subjects' => $subjects,
            'year' => $data['year'] ?? '',
            'hasSearch' => $hasSearch,
            'searchId' => $searchId,
            'pageNumber' => $pageNumber,
            'nextPageCursor' => $nextPageCursor,
            'previousPageCursor' => $previousPageCursor,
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

    private function canonicalSubject(string $subject, array $subjects): string
    {
        $value = Str::lower(trim($subject));
        foreach ($subjects as $candidate) {
            if (($candidate['name'] ?? null) === $value) {
                return $value;
            }
            foreach ($candidate['aliases'] ?? [] as $alias) {
                if (is_string($alias) && Str::slug($alias) === Str::slug($value)) {
                    return (string) $candidate['name'];
                }
            }
        }

        $normalized = Str::slug($subject);

        return match ($normalized) {
            'math', 'maths' => 'mathematics',
            'english' => 'english-language',
            'literature' => 'literature-in-english',
            'crs' => 'christian-religious-studies',
            'irs', 'irk' => 'islamic-religious-studies',
            default => $normalized,
        };
    }

    /** @param list<array{name: string, display_name: string, aliases: list<string>, exam_types: list<string>}> $subjects
     * @return list<array{name: string, display_name: string, aliases: list<string>, exam_types: list<string>}>
     */
    private function availableSubjects(array $subjects, ?string $examType): array
    {
        if ($examType === null || $examType === '') {
            return $subjects;
        }

        return array_values(array_filter($subjects, static fn (array $subject): bool => ($subject['exam_types'] ?? []) === []
            || in_array($examType, $subject['exam_types'], true)));
    }
}
