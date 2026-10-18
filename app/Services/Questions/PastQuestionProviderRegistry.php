<?php

namespace App\Services\Questions;

use App\Contracts\PastQuestionProvider;
use App\DataTransferObjects\MultiProviderFetchResult;
use App\DataTransferObjects\QuestionSearchCriteria;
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

        foreach ($this->enabledKeys() as $key) {
            try {
                $results[$key] = $this->get($key)->search($criteria, $cursors[$key] ?? null);
            } catch (PastQuestionProviderException $exception) {
                $errors[$key] = $exception->category;
            }
        }

        return new MultiProviderFetchResult($results, $errors);
    }
}
