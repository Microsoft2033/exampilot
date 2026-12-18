<?php

namespace App\Services\Questions;

use App\Contracts\PastQuestionProvider;
use App\Contracts\SubjectCatalogProvider;
use App\Contracts\SyllabusProvider;
use App\DataTransferObjects\MultiProviderFetchResult;
use App\DataTransferObjects\QuestionSearchCriteria;
use App\DataTransferObjects\SyllabusCriteria;
use App\DataTransferObjects\SyllabusResult;
use App\Exceptions\PastQuestionProviderException;
use Illuminate\Contracts\Container\Container;

final class PastQuestionProviderRegistry
{
    /** @var array<string, PastQuestionProvider> */
    private array $instances = [];

    /** @param array<string, array<string, mixed>> $definitions */
    public function __construct(
        private readonly Container $container,
        private readonly array $definitions,
        private readonly PastQuestionSearchCache $searchCache,
    ) {
    }

    public function get(string $key): PastQuestionProvider
    {
        $definition = $this->definitions[$key] ?? null;
        if (! is_array($definition) || ! ($definition['enabled'] ?? false)) {
            throw new PastQuestionProviderException(
                "Past-question provider [{$key}] is not enabled.",
                'disabled',
            );
        }
        if (! ($definition['rights_approved'] ?? false)) {
            throw new PastQuestionProviderException(
                "Past-question provider [{$key}] has no approved usage rights configured.",
                'rights_not_confirmed',
            );
        }

        if (isset($this->instances[$key])) {
            return $this->instances[$key];
        }

        $adapter = $definition['adapter'] ?? null;
        if (! is_string($adapter) || ! class_exists($adapter)) {
            throw new PastQuestionProviderException(
                "Past-question provider [{$key}] has no valid adapter configured.",
                'invalid_configuration',
            );
        }

        $provider = $this->container->make($adapter);
        if (! $provider instanceof PastQuestionProvider || $provider->key() !== $key) {
            throw new PastQuestionProviderException(
                "Past-question provider [{$key}] adapter does not implement its configured provider key.",
                'invalid_configuration',
            );
        }

        return $this->instances[$key] = $provider;
    }

    /** @return list<string> */
    public function enabledKeys(): array
    {
        return array_values(array_keys(array_filter(
            $this->definitions,
            static fn (array $definition): bool => (bool) ($definition['enabled'] ?? false)
                && (bool) ($definition['rights_approved'] ?? false),
        )));
    }

    /** @return array<string, array{name: string, attribution: ?string}> */
    public function sources(): array
    {
        $sources = [];
        foreach ($this->enabledKeys() as $key) {
            $definition = $this->definitions[$key];
            $sources[$key] = [
                'name' => (string) ($definition['name'] ?? ucfirst($key)),
                'attribution' => filled($definition['attribution'] ?? null)
                    ? (string) $definition['attribution']
                    : null,
            ];
        }

        return $sources;
    }

    /** @return list<array{name: string, display_name: string, aliases: list<string>, exam_types: list<string>}> */
    public function subjectCatalog(?string $examType = null): array
    {
        $provider = $this->providerKeyForExamType($examType);
        $keys = $provider === null ? $this->enabledKeys() : [$provider];
        $catalog = [];

        foreach ($keys as $key) {
            try {
                $provider = $this->get($key);
                if ($provider instanceof SubjectCatalogProvider) {
                    $catalog = array_merge($catalog, $provider->subjectCatalog());
                }
            } catch (PastQuestionProviderException) {
                continue;
            }
        }

        if ($catalog === []) {
            return config('past_questions.subject_catalog_fallback', []);
        }

        $unique = [];
        foreach ($catalog as $subject) {
            $name = (string) ($subject['name'] ?? '');
            if ($name === '') {
                continue;
            }

            if (! isset($unique[$name])) {
                $unique[$name] = $subject;
                continue;
            }

            $unique[$name]['aliases'] = array_values(array_unique(array_merge($unique[$name]['aliases'] ?? [], $subject['aliases'] ?? [])));
            $unique[$name]['exam_types'] = array_values(array_unique(array_merge($unique[$name]['exam_types'] ?? [], $subject['exam_types'] ?? [])));
        }

        return array_values($unique);
    }

    public function default(): PastQuestionProvider
    {
        return $this->get((string) config('past_questions.default_provider', 'aloc'));
    }

    /**
     * Search every enabled API source independently. Each source keeps its own
     * cursor and a single provider failure does not discard successful results.
     *
     * @param array<string, string|null> $cursors Provider key to provider cursor.
     */
    public function searchAll(QuestionSearchCriteria $criteria, array $cursors = []): MultiProviderFetchResult
    {
        $results = [];
        $errors = [];

        foreach ($this->providerKeysForExam($criteria) as $key) {
            try {
                $results[$key] = $this->get($key)->search($criteria, $cursors[$key] ?? null);
            } catch (PastQuestionProviderException $exception) {
                $errors[$key] = $exception->category;
            }
        }

        return new MultiProviderFetchResult($results, $errors);
    }

    /** Fetch every cursor page from each enabled provider for an exact-filter search. */
    public function searchAllPages(QuestionSearchCriteria $criteria): MultiProviderFetchResult
    {
        $results = [];
        $errors = [];

        foreach ($this->providerKeysForExam($criteria) as $key) {
            $cached = $this->searchCache->get($key, $criteria);
            if ($cached !== null) {
                $results[$key] = $cached;
                continue;
            }

            $questions = [];
            $seenQuestionIds = [];
            $seenCursors = [];
            $creditsUsed = 0;
            $hasCreditCount = false;
            $creditsRemaining = null;
            $requestId = null;
            $nextCursor = null;
            $hasMore = false;

            try {
                $provider = $this->get($key);
                $cursor = null;

                do {
                    $page = $provider->search($criteria, $cursor);
                    foreach ($page->questions as $question) {
                        $identity = $question->provider.':'.$question->externalId;
                        if (! isset($seenQuestionIds[$identity])) {
                            $questions[] = $question;
                            $seenQuestionIds[$identity] = true;
                        }
                    }

                    if ($page->creditsUsed !== null) {
                        $creditsUsed += $page->creditsUsed;
                        $hasCreditCount = true;
                    }
                    $creditsRemaining = $page->creditsRemaining ?? $creditsRemaining;
                    $requestId = $page->requestId ?? $requestId;
                    $hasMore = $page->hasMore;
                    $nextCursor = $page->nextCursor;

                    if (! $hasMore) {
                        break;
                    }

                    if (! is_string($nextCursor) || $nextCursor === '' || isset($seenCursors[$nextCursor])) {
                        $errors[$key] = 'pagination_incomplete';
                        break;
                    }

                    $seenCursors[$nextCursor] = true;
                    $cursor = $nextCursor;
                } while (true);
            } catch (PastQuestionProviderException $exception) {
                $errors[$key] = $exception->category;
            }

            $results[$key] = new \App\DataTransferObjects\ProviderFetchResult(
                questions: $questions,
                nextCursor: $nextCursor,
                hasMore: $hasMore,
                creditsUsed: $hasCreditCount ? $creditsUsed : null,
                creditsRemaining: $creditsRemaining,
                requestId: $requestId,
            );

            if (! isset($errors[$key])) {
                $this->searchCache->put($key, $criteria, $results[$key]);
            }
        }

        return new MultiProviderFetchResult($results, $errors);
    }

    /** @return list<string> */
    private function providerKeysForExam(QuestionSearchCriteria $criteria): array
    {
        $provider = $this->providerKeyForExamType($criteria->examType);

        if ($provider === null) {
            return [];
        }

        return in_array($provider, $this->enabledKeys(), true) ? [$provider] : [];
    }

    private function providerKeyForExamType(?string $examType): ?string
    {
        return match (strtolower(str_replace(['-', '_', ' '], '', (string) $examType))) {
            'jamb', 'utme' => 'aloc',
            'waec', 'wassce', 'neco' => 'sdashapi',
            default => null,
        };
    }

    /** @return list<string> */
    public function syllabusKeys(): array
    {
        return array_values(array_keys(array_filter(
            $this->definitions,
            static fn (array $definition): bool => (bool) ($definition['enabled'] ?? false)
                && (bool) ($definition['rights_approved'] ?? false)
                && is_string($definition['adapter'] ?? null)
                && is_a($definition['adapter'], SyllabusProvider::class, true),
        )));
    }

    public function syllabusProvider(string $key): ?SyllabusProvider
    {
        try {
            $provider = $this->get($key);
        } catch (PastQuestionProviderException) {
            return null;
        }

        return $provider instanceof SyllabusProvider ? $provider : null;
    }

    /**
     * Fetch a syllabus outline from every enabled syllabus-capable source.
     * A single provider failure does not discard successful results.
     *
     * @return array{results: array<string, SyllabusResult>, errors: array<string, string>}
     */
    public function syllabusAll(SyllabusCriteria $criteria): array
    {
        $results = [];
        $errors = [];

        foreach ($this->syllabusKeys() as $key) {
            try {
                $provider = $this->syllabusProvider($key);
                if ($provider === null) {
                    continue;
                }
                $results[$key] = $provider->syllabus($criteria);
            } catch (PastQuestionProviderException $exception) {
                $errors[$key] = $exception->category;
            }
        }

        return ['results' => $results, 'errors' => $errors];
    }
}
