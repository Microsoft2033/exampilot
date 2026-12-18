<?php

namespace App\DataTransferObjects;

final readonly class SyllabusTopic
{
    /**
     * @param list<string> $objectives
     * @param list<SyllabusTopic> $subtopics
     */
    public function __construct(
        public string $provider,
        public ?string $externalId,
        public string $title,
        public ?string $description = null,
        public array $objectives = [],
        public array $subtopics = [],
        public ?string $examType = null,
        public ?string $subject = null,
    ) {}
}
