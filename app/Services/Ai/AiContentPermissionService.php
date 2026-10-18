<?php

namespace App\Services\Ai;

use App\Models\ContentSource;
use Illuminate\Validation\ValidationException;

final class AiContentPermissionService
{
    public function assertLocalSourceMayBeProcessed(ContentSource $source): void
    {
        if (! $source->allows('ai_process')) {
            throw ValidationException::withMessages(['content' => 'The rights for this question do not allow AI processing.']);
        }
    }

    public function assertExternalSourceMayBeProcessed(string $provider): void
    {
        if (! (bool) config("ai.external_content_ai_processing.{$provider}", false)) {
            throw ValidationException::withMessages(['content' => 'The provider terms do not currently allow sending this question to the AI tutor.']);
        }
    }
}
