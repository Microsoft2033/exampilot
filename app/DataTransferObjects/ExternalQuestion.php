<?php

namespace App\DataTransferObjects;

final readonly class ExternalQuestion
{
    /** @param array<string, string> $options */
    public function __construct(
        public string $provider,
        public string $externalId,
        public string $stem,
        public array $options,
        public ?string $correctOption,
        public ?string $examType,
        public ?string $subject,
        public ?int $year,
        public ?string $passage = null,
        public ?string $country = null,
        public ?string $sourceName = null,
        public ?string $attribution = null,
        public ?string $explanation = null,
        public ?string $imageUrl = null,
        public ?string $institution = null,
    ) {}
}
