<?php

namespace App\Providers\Ai;

use App\Contracts\AiTutorProvider;
use App\DataTransferObjects\AiGenerationInput;
use App\DataTransferObjects\AiGenerationResult;
use App\Exceptions\AiTutorProviderException;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;

final class GroqAiTutorProvider implements AiTutorProvider
{
    public function key(): string
    {
        return 'groq';
    }

    public function generate(AiGenerationInput $input): AiGenerationResult
    {
        $apiKey = config('services.groq.api_key');
        $model = config('ai.model');
        if (! is_string($apiKey) || trim($apiKey) === '') {
            throw new AiTutorProviderException('Groq is not configured.', 'not_configured');
        }
        if (! is_string($model) || ! preg_match('/^[a-zA-Z0-9._\/-]{1,120}$/', $model)) {
            throw new AiTutorProviderException('The Groq model is not configured.', 'model_not_configured');
        }

        $messages = [];
        $inputCharacters = 0;
        foreach ($input->messages as $message) {
            $role = $message['role'] ?? null;
            $content = $message['content'] ?? null;
            if (! is_string($content) || ! in_array($role, ['system', 'user', 'assistant'], true)) {
                throw new AiTutorProviderException('The AI message format is invalid.', 'invalid_request');
            }
            $inputCharacters += mb_strlen($content);
            if ($inputCharacters > (int) config('ai.limits.max_input_characters', 8000)) {
                throw new AiTutorProviderException('The AI request is longer than the configured limit.', 'input_too_large');
            }
            $messages[] = ['role' => $role, 'content' => $content];
        }
        if (! collect($messages)->contains(fn (array $message): bool => $message['role'] === 'user')) {
            throw new AiTutorProviderException('An AI request must contain a user message.', 'invalid_request');
        }

        $maxOutputTokens = (int) config('ai.task_max_output_tokens.'.$input->task, config('ai.max_output_tokens', 1200));
        try {
            $response = Http::acceptJson()
                ->asJson()
                ->withToken($apiKey)
                ->connectTimeout((int) config('services.groq.connect_timeout', 5))
                ->timeout((int) config('services.groq.timeout', 45))
                ->post(rtrim((string) config('services.groq.base_url'), '/').'/chat/completions', [
                    'model' => $model,
                    'messages' => $messages,
                    'max_completion_tokens' => min($maxOutputTokens, max(1, (int) ($input->options['maxOutputTokens'] ?? $maxOutputTokens))),
                    'temperature' => min(2, max(0.00001, (float) ($input->options['temperature'] ?? 0.3))),
                    'stream' => false,
                ]);
        } catch (ConnectionException $exception) {
            throw new AiTutorProviderException('Groq could not be reached.', 'provider_unavailable', $exception);
        }

        if ($response->failed()) {
            $category = match ($response->status()) {
                401, 403 => 'provider_authentication',
                429 => 'rate_limited',
                400, 404 => 'invalid_request',
                default => $response->serverError() ? 'provider_unavailable' : 'provider_error',
            };
            throw new AiTutorProviderException('Groq could not complete this request.', $category);
        }

        $data = $response->json();
        if (! is_array($data)) {
            throw new AiTutorProviderException('Groq returned an invalid response.', 'invalid_response');
        }
        $text = data_get($data, 'choices.0.message.content');
        if (! is_string($text) || trim($text) === '') {
            throw new AiTutorProviderException('Groq returned an empty response.', 'empty_response');
        }

        return new AiGenerationResult(
            text: $text,
            provider: $this->key(),
            model: (string) data_get($data, 'model', $model),
            inputTokens: is_numeric(data_get($data, 'usage.prompt_tokens')) ? (int) data_get($data, 'usage.prompt_tokens') : null,
            outputTokens: is_numeric(data_get($data, 'usage.completion_tokens')) ? (int) data_get($data, 'usage.completion_tokens') : null,
            usageMetadata: array_filter([
                'total_tokens' => is_numeric(data_get($data, 'usage.total_tokens')) ? (int) data_get($data, 'usage.total_tokens') : null,
                'finish_reason' => is_string(data_get($data, 'choices.0.finish_reason')) ? data_get($data, 'choices.0.finish_reason') : null,
            ], static fn (mixed $value): bool => $value !== null),
        );
    }
}
