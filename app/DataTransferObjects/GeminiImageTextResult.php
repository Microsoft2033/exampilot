<?php

namespace App\DataTransferObjects;

final readonly class GeminiImageTextResult
{
    public function __construct(
        public string $text,
        public string $model,
        public ?int $inputTokens,
        public ?int $outputTokens,
    ) {}
}
