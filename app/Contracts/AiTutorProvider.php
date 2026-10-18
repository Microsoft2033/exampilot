<?php

namespace App\Contracts;

use App\DataTransferObjects\AiGenerationInput;
use App\DataTransferObjects\AiGenerationResult;

interface AiTutorProvider
{
    public function key(): string;

    public function generate(AiGenerationInput $input): AiGenerationResult;
}
