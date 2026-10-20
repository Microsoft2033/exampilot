<?php

namespace App\Jobs;

use App\Models\AiRequest;
use App\Models\AiRequestPayload;
use App\Models\AiTutorConversation;
use App\Services\Ai\TopicTutorService;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Throwable;

final class ProcessAiTutorRequest implements ShouldQueue
{
    use Dispatchable;
    use InteractsWithQueue;
    use Queueable;
    use SerializesModels;

    public int $tries = 1;

    public int $timeout = 70;

    public function __construct(public readonly int $aiRequestId) {}

    public function handle(TopicTutorService $tutor): void
    {
        $request = AiRequest::query()->find($this->aiRequestId);
        $payload = AiRequestPayload::query()->where('ai_request_id', $this->aiRequestId)->first();
        if (! $request || ! in_array($request->status, ['queued', 'running'], true)) {
            $payload?->delete();

            return;
        }

        if (! $payload || $payload->expires_at->isPast()) {
            $payload?->delete();
            $tutor->releaseFailedRequest($request, 'queue_payload_expired');

            return;
        }

        if (! $tutor->startQueuedRequest($request)) {
            $status = $request->fresh()?->status;
            if (! in_array($status, ['queued', 'running'], true)) {
                $payload->delete();
            }

            return;
        }
        $request->refresh();

        try {
            $data = $payload->payload;
            $conversation = AiTutorConversation::query()
                ->whereKey($data['conversation_id'] ?? 0)
                ->where('user_id', $request->user_id)
                ->firstOrFail();
            $messages = $data['messages'] ?? null;
            if (! is_array($messages) || $messages === []) {
                $tutor->releaseFailedRequest($request, 'invalid_payload');

                return;
            }

            $tutor->generateQueued($request, $conversation, $messages);
        } finally {
            $payload->delete();
        }
    }

    public function failed(Throwable $exception): void
    {
        $request = AiRequest::query()->find($this->aiRequestId);
        if ($request) {
            app(TopicTutorService::class)->releaseFailedRequest($request, 'queue_failed');
        }
        AiRequestPayload::query()->where('ai_request_id', $this->aiRequestId)->delete();
        report($exception);
    }
}
