<?php

namespace App\DataTransferObjects;

use InvalidArgumentException;

final readonly class SyllabusCriteria
{
    public function __construct(
        public ?string $examType = null,
        public ?string $subject = null,
    ) {
        if ($examType === null && $subject === null) {
            throw new InvalidArgumentException('Select an exam or subject to load a syllabus.');
        }
    }
}
