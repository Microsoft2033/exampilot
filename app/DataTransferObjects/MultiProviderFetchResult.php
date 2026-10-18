<?php

namespace App\DataTransferObjects;

final readonly class MultiProviderFetchResult
{
    /**
     * @param array<string, ProviderFetchResult> $providers Results keyed by provider key.
     * @param array<string, string> $errors Failure categories keyed by provider key.
     */
    public function __construct(
        public array $providers,
        public array $errors = [],
    ) {
    }

    /** @return list<ExternalQuestion> */
    public function questions(): array
    {
        $questions = [];
        foreach ($this->providers as $result) {
            array_push($questions, ...$result->questions);
        }

        return $questions;
    }
}
