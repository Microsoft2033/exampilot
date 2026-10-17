<?php

namespace App\DataTransferObjects;

final readonly class ProviderFetchResult
{
    /** @param list<ExternalQuestion> $questions */
    public function __construct(
        public array $questions,
        public ?string $nextCursor = null,
        public bool $hasMore = false,
        public ?int $creditsUsed = null,
        public ?int $creditsRemaining = null,
        public ?string $requestId = null,
    ) {}
}
