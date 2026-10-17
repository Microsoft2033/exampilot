<?php

namespace App\Exceptions;

use RuntimeException;

class PastQuestionProviderException extends RuntimeException
{
    public function __construct(
        string $message,
        public readonly string $category,
        public readonly ?int $httpStatus = null,
        ?\Throwable $previous = null,
    ) {
        parent::__construct($message, 0, $previous);
    }
}
