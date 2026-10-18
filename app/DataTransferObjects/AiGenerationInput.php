<?php

namespace App\DataTransferObjects;

final readonly class AiGenerationInput
{
    /** @param list<array{role: string, content: string}> $messages
     * @param array<string, scalar|null> $options
     */
    public function __construct(
        public string $task,
        public array $messages,
        public array $options = [],
    ) {}
}
