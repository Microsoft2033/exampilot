<?php

namespace App\Services\Ai;

use App\DataTransferObjects\AiImageTextResult;
use App\Exceptions\AiTutorProviderException;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Http;

final class GroqQuestionImageReader
{
    public function extract(UploadedFile $image, string $ocrDraft = '', ?string $transcriptionPrompt = null): AiImageTextResult
    {
        $apiKey = config('services.groq.api_key');
        $model = (string) config('ai.model');
        if (! is_string($apiKey) || trim($apiKey) === '' || ! preg_match('/^[a-zA-Z0-9._\/-]{1,120}$/', $model)) {
            throw new AiTutorProviderException('Groq image reading is not configured.', 'not_configured');
        }
        $mimeType = $image->getMimeType();
        if (! in_array($mimeType, ['image/jpeg', 'image/png', 'image/webp'], true)) {
            throw new AiTutorProviderException('This image format is not supported for fallback reading.', 'invalid_image');
        }
        $contents = file_get_contents($image->getRealPath());
        if (! is_string($contents) || $contents === '') {
            throw new AiTutorProviderException('The uploaded image could not be read.', 'invalid_image');
        }

        try {
            $response = Http::acceptJson()
                ->asJson()
                ->withToken($apiKey)
                ->connectTimeout((int) config('services.groq.connect_timeout', 5))
                ->timeout((int) config('services.groq.timeout', 45))
                ->post(rtrim((string) config('services.groq.base_url'), '/').'/chat/completions', [
                    'model' => $model,
                    'messages' => [[
                        'role' => 'user',
                        'content' => [
                            ['type' => 'text', 'text' => ($transcriptionPrompt ?? 'Transcribe the exam question in this image. The image is the source of truth. Check every word, answer choice, number, symbol, formula, fraction, and label against the image. An OCR draft may follow; use it only to help find text and correct any mistakes. Do not solve the question or add explanations. Preserve the original wording and line breaks. Mark unreadable characters as [unclear] instead of guessing. Return only the corrected transcription.').($ocrDraft !== '' ? "\n\nOCR draft to verify against the image:\n".$ocrDraft : '')],
                            ['type' => 'image_url', 'image_url' => ['url' => 'data:'.$mimeType.';base64,'.base64_encode($contents)]],
                        ],
                    ]],
                    'max_completion_tokens' => 3000,
                    'temperature' => 0.1,
                    'stream' => false,
                ]);
        } catch (ConnectionException $exception) {
            throw new AiTutorProviderException('Groq could not read this image.', 'provider_unavailable', $exception);
        }

        if ($response->failed()) {
            $category = match ($response->status()) {
                401, 403 => 'provider_authentication',
                429 => 'rate_limited',
                400, 404 => 'invalid_request',
                default => $response->serverError() ? 'provider_unavailable' : 'provider_error',
            };
            throw new AiTutorProviderException('Groq could not read this image.', $category);
        }

        $data = $response->json();
        $text = data_get($data, 'choices.0.message.content');
        if (! is_string($text) || trim($text) === '') {
            throw new AiTutorProviderException('Groq did not find readable question text.', 'empty_response');
        }

        return new AiImageTextResult(
            text: trim($text),
            model: (string) data_get($data, 'model', $model),
            inputTokens: is_numeric(data_get($data, 'usage.prompt_tokens')) ? (int) data_get($data, 'usage.prompt_tokens') : null,
            outputTokens: is_numeric(data_get($data, 'usage.completion_tokens')) ? (int) data_get($data, 'usage.completion_tokens') : null,
        );
    }
}
