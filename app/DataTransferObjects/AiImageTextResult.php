<?php

namespace App\DataTransferObjects;

final readonly class AiImageTextResult
{
    public function __construct(
        public string $text,
        public string $model,
        public ?int $inputTokens,
        public ?int $outputTokens,
    ) {}
}
