<?php

namespace App\Services\Ai;

use App\Jobs\ProcessAiTutorRequest;
use App\Models\AiRequest;
use App\Models\AiRequestPayload;
use App\Models\AiTutorConversation;
use App\Models\AiTutorMessage;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Throwable;

final class AiTutorQueueService
{
    public function __construct(
        private readonly TopicTutorService $tutor,
        private readonly AiRequestService $requests,
    ) {}

    public function queueTopic(User $user, string $topic, ?string $focus, string $idempotencyKey): AiTutorConversation
    {
        $messages = $this->tutor->topicMessages(trim($topic), $focus);
        $userMessage = trim((string) $focus) !== '' ? trim((string) $focus) : 'Teach me about: '.trim($topic);

        return $this->queue($user, 'topic_tutor', $idempotencyKey, $messages, 'learner_topic', trim($topic), 'topic_tutor', $userMessage);
    }

    public function queueQuestion(User $user, string $question, string $idempotencyKey): AiTutorConversation
    {
        $question = trim($question);

        return $this->queue(
            $user,
            'solve_theory',
            $idempotencyKey,
            $this->tutor->questionMessages($question),
            'learner_question',
            'Question: '.Str::limit($question, 105),
            'question_solver',
            $question,
        );
    }

    public function queueReply(User $user, AiTutorConversation $conversation, string $message, string $idempotencyKey): AiTutorConversation
    {
        $existingRequest = AiRequest::query()->where('user_id', $user->id)
            ->where('idempotency_key', $idempotencyKey)->first();
        if ($existingRequest
            && (int) ($existingRequest->safe_metadata['conversation_id'] ?? 0) === (int) $conversation->id) {
            $existingMessage = AiTutorMessage::query()->where('ai_request_id', $existingRequest->id)
                ->where('conversation_id', $conversation->id)->where('role', 'user')->first();
            if ($existingMessage) {
                if ($existingMessage->content !== trim($message)) {
                    throw ValidationException::withMessages(['idempotency_key' => 'This key was already used with a different message.']);
                }

                return $conversation;
            }
        }

        if ($conversation->messages()->whereHas('aiRequest', fn ($query) => $query->whereIn('status', ['queued', 'running']))->exists()) {
            throw ValidationException::withMessages(['message' => 'Wait for the current tutor response before sending another message.']);
        }

        $task = $conversation->mode === 'question_solver' ? 'solve_theory' : 'topic_tutor';
        $contentKind = $conversation->mode === 'question_solver' ? 'learner_question' : 'learner_topic';
        $messages = $this->tutor->conversationMessages($conversation, trim($message));

        return $this->queue(
            $user,
            $task,
            $idempotencyKey,
            $messages,
            $contentKind,
            $conversation->topic,
            $conversation->mode,
            trim($message),
            $conversation,
        );
    }

    /** @param list<array{role: string, content: string}> $messages */
    private function queue(
        User $user,
        string $taskType,
        string $idempotencyKey,
        array $messages,
        string $contentKind,
        string $conversationTitle,
        string $conversationMode,
        string $userMessage,
        ?AiTutorConversation $existingConversation = null,
    ): AiTutorConversation {
        $metadata = [
            'content_kind' => $contentKind,
            'request_fingerprint' => hash('sha256', json_encode($messages, JSON_THROW_ON_ERROR)),
        ];
        if ($existingConversation) {
            $metadata['conversation_id'] = $existingConversation->id;
        }
        $request = $this->requests->start(
            $user,
            $taskType,
            $idempotencyKey,
            (int) config('ai.topic_credit_cost', 1),
            $metadata,
        );

        try {
            [$conversation, $created] = DB::transaction(function () use (
                $request,
                $user,
                $messages,
                $conversationTitle,
                $conversationMode,
                $userMessage,
                $existingConversation,
            ): array {
                AiRequest::query()->whereKey($request->id)->lockForUpdate()->firstOrFail();
                $existingMessage = AiTutorMessage::query()->where('ai_request_id', $request->id)
                    ->where('role', 'user')->first();
                if ($existingMessage) {
                    return [$existingMessage->conversation, false];
                }

                $conversation = $existingConversation ?? AiTutorConversation::query()->create([
                    'user_id' => $user->id,
                    'topic' => $conversationTitle,
                    'mode' => $conversationMode,
                ]);
                $conversation->messages()->create([
                    'role' => 'user',
                    'content' => $userMessage,
                    'ai_request_id' => $request->id,
                ]);
                AiRequestPayload::query()->create([
                    'ai_request_id' => $request->id,
                    'payload' => ['conversation_id' => $conversation->id, 'messages' => $messages],
                    'expires_at' => now()->addHours(6),
                ]);

                return [$conversation, true];
            });
        } catch (Throwable $exception) {
            if (! AiTutorMessage::query()->where('ai_request_id', $request->id)->exists()
                && ! AiRequestPayload::query()->where('ai_request_id', $request->id)->exists()) {
                $this->tutor->releaseFailedRequest($request, 'queue_persist_failed');
            }
            throw $exception;
        }

        if (! $created) {
            return $conversation;
        }

        try {
            ProcessAiTutorRequest::dispatch($request->id)->onConnection('database')->onQueue('ai-tutor');
        } catch (Throwable $exception) {
            report($exception);
            AiRequestPayload::query()->where('ai_request_id', $request->id)->delete();
            $this->tutor->releaseFailedRequest($request, 'queue_unavailable');
        }

        return $conversation;
    }
}
