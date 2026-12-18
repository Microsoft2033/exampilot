<?php

namespace App\DataTransferObjects;

final readonly class SyllabusResult
{
    /** @param list<SyllabusTopic> $topics */
    public function __construct(
        public array $topics,
        public ?string $attribution = null,
        public ?int $creditsUsed = null,
        public ?int $creditsRemaining = null,
        public ?string $requestId = null,
    ) {}
}
