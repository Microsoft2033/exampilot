<?php

namespace App\DataTransferObjects;

final readonly class AiGenerationResult
{
    /** @param array<string, scalar|null> $usageMetadata */
    public function __construct(
        public string $text,
        public string $provider,
        public string $model,
        public ?int $inputTokens = null,
        public ?int $outputTokens = null,
        public ?int $estimatedCostMicros = null,
        public array $usageMetadata = [],
    ) {}
}
