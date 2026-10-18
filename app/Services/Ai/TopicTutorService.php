<?php

namespace App\Services\Ai;

use App\DataTransferObjects\AiGenerationInput;
use App\DataTransferObjects\AiGenerationResult;
use App\Exceptions\AiTutorProviderException;
use App\Models\AiTutorConversation;
use App\Models\User;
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

    public function continueConversation(User $user, AiTutorConversation $conversation, string $newMessage, string $idempotencyKey): array
    {
        $systemPrompt = $conversation->mode === 'question_solver'
            ? "You are ExamPilot, a patient Nigerian secondary-school examination question tutor. Continue solving the learner's question using the conversation context. Explain reasoning clearly, show steps, and distinguish assumptions from facts. Do not claim your answer is official or verified. Return plain text, not HTML."
            : "You are ExamPilot, a patient Nigerian secondary-school examination tutor. The conversation topic is: {$conversation->topic}. Answer the learner's latest message using the conversation context. Explain clearly, state assumptions where needed, and do not claim your answer is an official marking scheme. Return plain text, not HTML.";
        $inputLimit = max(1, (int) config('ai.limits.max_input_characters', 8000));
        $remainingCharacters = $inputLimit - mb_strlen($systemPrompt) - mb_strlen($newMessage);
        $history = $conversation->messages()->orderByDesc('id')->limit(20)->get();
        $context = [];
        foreach ($history as $historyMessage) {
            $length = mb_strlen($historyMessage->content);
            if ($length > $remainingCharacters) {
                if ($context === [] && $remainingCharacters > 0 && $historyMessage->role === 'assistant') {
                    array_unshift($context, [
                        'role' => 'assistant',
                        'content' => mb_substr($historyMessage->content, -$remainingCharacters),
                    ]);
                }
                break;
            }
            array_unshift($context, [
                'role' => $historyMessage->role === 'assistant' ? 'assistant' : 'user',
                'content' => $historyMessage->content,
            ]);
            $remainingCharacters -= $length;
        }
        if (($context[0]['role'] ?? null) === 'assistant') array_shift($context);
        $prompt = [['role' => 'system', 'content' => $systemPrompt], ...$context, ['role' => 'user', 'content' => $newMessage]];

        $isQuestionSolver = $conversation->mode === 'question_solver';

        return $this->generate(
            $user,
            $idempotencyKey,
            $prompt,
            $isQuestionSolver ? 'solve_theory' : 'topic_tutor',
            $isQuestionSolver ? 'learner_question' : 'learner_topic',
        );
    }

    public function solveQuestion(User $user, string $question, string $idempotencyKey): array
    {
        $systemPrompt = 'You are ExamPilot, a patient Nigerian secondary-school examination tutor. Solve the learner-provided exam question. Read the question carefully, show the reasoning and calculation steps, then state a clear final answer. For multiple-choice questions, identify the option and explain why it fits. If required information is missing or the question is ambiguous, say so instead of guessing. Do not claim the answer is official or independently verified. Return plain text, not HTML.';

        return $this->generate($user, $idempotencyKey, [
            ['role' => 'system', 'content' => $systemPrompt],
            ['role' => 'user', 'content' => $question],
        ], 'solve_theory', 'learner_question');
    }

    /** @param list<array{role: string, content: string}> $messages */
    private function generate(User $user, string $idempotencyKey, array $messages, string $task = 'topic_tutor', string $contentKind = 'learner_topic'): array
    {
        $creditCost = (int) config('ai.topic_credit_cost', 1);
        $request = $this->requests->start($user, $task, $idempotencyKey, $creditCost, ['content_kind' => $contentKind]);
        if ($request->status !== 'running') {
            throw ValidationException::withMessages(['message' => 'This tutor request was already processed. Send a new message to continue.']);
        }

        try {
            $result = $this->providers->current()->generate(new AiGenerationInput($task, $messages));
            $request->forceFill(['input_tokens' => $result->inputTokens, 'output_tokens' => $result->outputTokens])->save();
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
