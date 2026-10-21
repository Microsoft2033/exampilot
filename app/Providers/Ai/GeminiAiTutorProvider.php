<?php

namespace App\Providers\Ai;

use App\Contracts\AiTutorProvider;
use App\DataTransferObjects\AiGenerationInput;
use App\DataTransferObjects\AiGenerationResult;
use App\Exceptions\AiTutorProviderException;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;

final class GeminiAiTutorProvider implements AiTutorProvider
{
    public function key(): string
    {
        return 'gemini';
    }

    public function generate(AiGenerationInput $input): AiGenerationResult
    {
        $apiKey = config('services.gemini.api_key');
        $model = config('ai.model');
        if (! is_string($apiKey) || trim($apiKey) === '') {
            throw new AiTutorProviderException('Gemini is not configured.', 'not_configured');
        }
        if (! is_string($model) || ! preg_match('/^[a-zA-Z0-9._-]{1,120}$/', $model)) {
            throw new AiTutorProviderException('The Gemini model is not configured.', 'model_not_configured');
        }

        [$contents, $systemInstruction] = $this->contents($input);
        $maxOutputTokens = (int) config('ai.task_max_output_tokens.'.$input->task, config('ai.max_output_tokens', 1200));
        $body = [
            'contents' => $contents,
            'generationConfig' => [
                'candidateCount' => 1,
                'maxOutputTokens' => min($maxOutputTokens, max(1, (int) ($input->options['maxOutputTokens'] ?? $maxOutputTokens))),
                'temperature' => min(1, max(0, (float) ($input->options['temperature'] ?? 0.3))),
            ],
        ];
        if ($systemInstruction !== []) $body['systemInstruction'] = ['parts' => $systemInstruction];

        try {
            $response = Http::acceptJson()
                ->asJson()
                ->withHeaders(['x-goog-api-key' => $apiKey])
                ->connectTimeout((int) config('services.gemini.connect_timeout', 5))
                ->timeout((int) config('services.gemini.timeout', 30))
                ->post(rtrim((string) config('services.gemini.base_url'), '/').'/models/'.rawurlencode($model).':generateContent', $body);
        } catch (ConnectionException $exception) {
            throw new AiTutorProviderException('Gemini could not be reached.', 'provider_unavailable', $exception);
        }

        if ($response->failed()) {
            $category = match ($response->status()) {
                401, 403 => 'provider_authentication',
                429 => 'rate_limited',
                400 => 'invalid_request',
                default => $response->serverError() ? 'provider_unavailable' : 'provider_error',
            };
            throw new AiTutorProviderException('Gemini could not complete this request.', $category);
        }

        $data = $response->json();
        if (! is_array($data)) {
            throw new AiTutorProviderException('Gemini returned an invalid response.', 'invalid_response');
        }
        $parts = data_get($data, 'candidates.0.content.parts', []);
        $text = collect(is_array($parts) ? $parts : [])->pluck('text')->filter(fn ($part) => is_string($part))->join("\n");
        if (trim($text) === '') {
            $blocked = filled(data_get($data, 'promptFeedback.blockReason'))
                || filled(data_get($data, 'candidates.0.finishReason'));
            throw new AiTutorProviderException(
                $blocked ? 'Gemini did not return text for this request.' : 'Gemini returned an empty response.',
                $blocked ? 'response_blocked' : 'empty_response',
            );
        }

        return new AiGenerationResult(
            text: $text,
            provider: $this->key(),
            model: (string) ($data['modelVersion'] ?? $model),
            inputTokens: is_numeric(data_get($data, 'usageMetadata.promptTokenCount')) ? (int) data_get($data, 'usageMetadata.promptTokenCount') : null,
            outputTokens: is_numeric(data_get($data, 'usageMetadata.candidatesTokenCount')) ? (int) data_get($data, 'usageMetadata.candidatesTokenCount') : null,
            usageMetadata: array_filter([
                'total_tokens' => is_numeric(data_get($data, 'usageMetadata.totalTokenCount')) ? (int) data_get($data, 'usageMetadata.totalTokenCount') : null,
                'finish_reason' => is_string(data_get($data, 'candidates.0.finishReason')) ? data_get($data, 'candidates.0.finishReason') : null,
            ], static fn (mixed $value): bool => $value !== null),
        );
    }

    /** @return array{0: list<array{role: string, parts: list<array{text: string}>}>, 1: list<array{text: string}>} */
    private function contents(AiGenerationInput $input): array
    {
        $contents = [];
        $systemInstruction = [];
        $inputCharacters = 0;
        foreach ($input->messages as $message) {
            $role = $message['role'] ?? null;
            $content = $message['content'] ?? null;
            if (! is_string($content) || ! in_array($role, ['system', 'user', 'assistant', 'model'], true)) {
                throw new AiTutorProviderException('The AI message format is invalid.', 'invalid_request');
            }
            $inputCharacters += mb_strlen($content);
            if ($inputCharacters > (int) config('ai.limits.max_input_characters', 8000)) {
                throw new AiTutorProviderException('The AI request is longer than the configured limit.', 'input_too_large');
            }
            if ($role === 'system') {
                $systemInstruction[] = ['text' => $content];
                continue;
            }
            $contents[] = ['role' => $role === 'assistant' ? 'model' : $role, 'parts' => [['text' => $content]]];
        }
        if ($contents === []) {
            throw new AiTutorProviderException('An AI request must contain a user message.', 'invalid_request');
        }

        return [$contents, $systemInstruction];
    }
}
