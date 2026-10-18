<?php

namespace App\Services\Ai;

use App\DataTransferObjects\AiGenerationInput;
use App\DataTransferObjects\AiGenerationResult;
use App\Exceptions\AiTutorProviderException;
use App\Models\AiRequest;
use App\Models\User;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

final class TopicTutorService
{
    public function __construct(
        private readonly AiRequestService $requests,
        private readonly AiTutorProviderRegistry $providers,
        private readonly AiCreditLedgerService $credits,
    ) {}

    public function teach(User $user, string $topic, ?string $focus, string $idempotencyKey): array
    {
        $topic = trim($topic);
        $focus = trim((string) $focus);
        $creditCost = (int) config('ai.topic_credit_cost', 1);
        $request = $this->requests->start($user, 'topic_tutor', $idempotencyKey, $creditCost, ['content_kind' => 'learner_topic']);

        // Never repeat a completed or in-flight provider request when a browser retries a POST.
        if ($request->status !== 'running') {
            throw ValidationException::withMessages(['topic' => 'This tutor request was already processed. Start a new lesson to continue.']);
        }

        $input = new AiGenerationInput('topic_tutor', [
            ['role' => 'system', 'content' => 'You are ExamPilot, a patient Nigerian secondary-school examination tutor. Teach the learner-provided topic without claiming that your explanation is an official marking scheme. Use clear language and this structure: Quick idea; Step-by-step lesson; Worked example; Check your understanding (one question); Key takeaway. If the topic is ambiguous, state your assumption. Return plain text, not HTML.'],
            ['role' => 'user', 'content' => "Teach me about: {$topic}".($focus !== '' ? "\nWhat I want to focus on: {$focus}" : '')],
        ]);

        try {
            /** @var AiGenerationResult $result */
            $result = $this->providers->current()->generate($input);
            $request->forceFill([
                'input_tokens' => $result->inputTokens,
                'output_tokens' => $result->outputTokens,
            ])->save();
            $this->credits->settle($request, $creditCost);

            return ['request' => $request->fresh(), 'result' => $result];
        } catch (AiTutorProviderException $exception) {
            $this->credits->release($request, $exception->category);
            throw $exception;
        } catch (\Throwable $exception) {
            $this->credits->release($request, 'internal_error');
            throw $exception;
        }
    }
}
