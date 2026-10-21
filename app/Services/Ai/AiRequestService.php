<?php

namespace App\Services\Ai;

use App\Models\AiRequest;
use App\Models\QuestionVersion;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

final class AiRequestService
{
    public function __construct(
        private readonly AiUsagePolicy $usage,
        private readonly AiCreditLedgerService $credits,
        private readonly AiContentPermissionService $contentPermissions,
    ) {}

    /**
     * Create an idempotent request and reserve its server-decided credits in the same transaction.
     * Safe metadata is limited to identifiers and classifications; never pass prompt or response text.
     *
     * @param array<string, scalar|null> $safeMetadata
     */
    public function start(User $user, string $task, string $idempotencyKey, int $creditsToReserve, array $safeMetadata = []): AiRequest
    {
        if (blank($idempotencyKey) || strlen($idempotencyKey) > 100) {
            throw ValidationException::withMessages(['idempotency_key' => 'A valid AI request idempotency key is required.']);
        }
        if ($creditsToReserve < 0 || $creditsToReserve > 100_000 || ($creditsToReserve === 0 && ! in_array($task, config('ai.free_student_tasks', []), true))) {
            throw ValidationException::withMessages(['credits' => 'The AI request credit reservation is outside the allowed range.']);
        }

        $metadata = $this->safeMetadata($safeMetadata);
        if (isset($metadata['source_provider']) && is_string($metadata['source_provider'])) {
            $this->contentPermissions->assertExternalSourceMayBeProcessed($metadata['source_provider']);
        }
        if (isset($metadata['question_version_id'])) {
            $version = QuestionVersion::query()->with('source')->findOrFail((int) $metadata['question_version_id']);
            if ($version->source === null) {
                throw ValidationException::withMessages(['content' => 'The question source does not allow AI processing.']);
            }
            $this->contentPermissions->assertLocalSourceMayBeProcessed($version->source);
        }

        return DB::transaction(function () use ($user, $task, $idempotencyKey, $creditsToReserve, $metadata): AiRequest {
            User::query()->whereKey($user->id)->lockForUpdate()->firstOrFail();
            $existing = AiRequest::query()->where('user_id', $user->id)->where('idempotency_key', $idempotencyKey)->lockForUpdate()->first();
            if ($existing) {
                if ($existing->task_type !== $task) {
                    throw ValidationException::withMessages(['idempotency_key' => 'This key was already used for another AI task.']);
                }
                if ((int) $existing->credits_reserved !== $creditsToReserve || ($existing->safe_metadata ?? []) !== $metadata) {
                    throw ValidationException::withMessages(['idempotency_key' => 'This key was already used with different AI request settings.']);
                }
                return $existing;
            }

            $provider = $this->usage->assertMayStart($user, $task);
            $request = AiRequest::query()->create([
                'user_id' => $user->id,
                'task_type' => $task,
                'provider' => $provider->key(),
                'model' => config('ai.model'),
                'status' => 'queued',
                'credits_reserved' => 0,
                'idempotency_key' => $idempotencyKey,
                'safe_metadata' => $metadata ?: null,
            ]);

            return $this->credits->reserve($request, $creditsToReserve);
        });
    }

    /** @param array<string, scalar|null> $metadata
     * @return array<string, scalar|null>
     */
    private function safeMetadata(array $metadata): array
    {
        $allowed = ['exam_subject_id', 'question_version_id', 'source_provider', 'content_kind'];
        if (array_diff(array_keys($metadata), $allowed) !== []) {
            throw ValidationException::withMessages(['metadata' => 'AI request metadata may contain only approved content identifiers.']);
        }
        foreach ($metadata as $key => $value) {
            if (! is_scalar($value) || (is_string($value) && mb_strlen($value) > 100)) {
                throw ValidationException::withMessages(['metadata' => 'AI request metadata contains an invalid value.']);
            }
        }

        return $metadata;
    }
}
