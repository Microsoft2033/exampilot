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
            throw new InvalidArgumentException('At least one ALOC question filter is required.');
        }

        if ($limit < 1 || $limit > 50) {
            throw new InvalidArgumentException('Question limit must be between 1 and 50.');
        }

        if ($year !== null && ($year < 1990 || $year > 2030)) {
            throw new InvalidArgumentException('Question year must be between 1990 and 2030.');
        }
    }
}
