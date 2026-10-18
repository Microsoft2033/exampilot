<?php

namespace App\Exceptions;

use RuntimeException;

class AiTutorProviderException extends RuntimeException
{
    public function __construct(
        string $message,
        public readonly string $category,
        ?\Throwable $previous = null,
    ) {
        parent::__construct($message, 0, $previous);
    }
}
