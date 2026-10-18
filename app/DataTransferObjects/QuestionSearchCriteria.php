<?php

namespace App\DataTransferObjects;

use InvalidArgumentException;

final readonly class QuestionSearchCriteria
{
    public function __construct(
        public ?string $examType = null,
        public ?string $subject = null,
        public ?int $year = null,
        public ?string $country = 'NG',
        public int $limit = 20,
    ) {
        if ($examType === null && $subject === null && $year === null) {
            throw new InvalidArgumentException('Select an exam, subject, or year to search for questions.');
        }

        if ($limit < 1 || $limit > 50) {
            throw new InvalidArgumentException('Question limit must be between 1 and 50.');
        }

        if ($year !== null && ($year < 1900 || $year > 2100)) {
            throw new InvalidArgumentException('Question year must be between 1900 and 2100.');
        }
    }
}
