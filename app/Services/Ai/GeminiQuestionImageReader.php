<?php

namespace App\Services\Ai;

use App\DataTransferObjects\AiImageTextResult;
use App\Exceptions\AiTutorProviderException;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Http;
use Throwable;

final class GeminiQuestionImageReader
{
    public function extract(UploadedFile $image, string $transcriptionPrompt = 'Transcribe the exam question visible in this image, including answer choices, numbers, symbols, and labels. Do not solve it or add explanations. Preserve the original wording and line breaks. If a character is unclear, write [unclear] instead of guessing. Return only the transcription.'): AiImageTextResult
    {
        $apiKey = config('services.gemini.api_key');
        $model = config('ai.model');
        if (! is_string($apiKey) || trim($apiKey) === '' || ! is_string($model) || trim($model) === '') {
            throw new AiTutorProviderException('Gemini image reading is not configured.', 'not_configured');
        }

        $mimeType = $image->getMimeType();
        if (! in_array($mimeType, ['image/jpeg', 'image/png', 'image/webp'], true)) {
            throw new AiTutorProviderException('This image format is not supported for fallback reading.', 'invalid_image');
        }

        $imageContents = file_get_contents($image->getRealPath());
        if (! is_string($imageContents) || $imageContents === '') {
            throw new AiTutorProviderException('The uploaded image could not be read.', 'invalid_image');
        }

        try {
            $response = Http::acceptJson()
                ->asJson()
                ->withHeaders(['x-goog-api-key' => $apiKey])
                ->connectTimeout((int) config('services.gemini.connect_timeout', 5))
                ->timeout((int) config('services.gemini.timeout', 30))
                ->post(rtrim((string) config('services.gemini.base_url'), '/').'/models/'.rawurlencode($model).':generateContent', [
                    'contents' => [[
                        'role' => 'user',
                        'parts' => [
                            ['text' => $transcriptionPrompt],
                            ['inline_data' => ['mime_type' => $mimeType, 'data' => base64_encode($imageContents)]],
                        ],
                    ]],
                    'generationConfig' => [
                        'candidateCount' => 1,
                        'maxOutputTokens' => 3000,
                        'temperature' => 0.1,
                    ],
                ]);
        } catch (Throwable $exception) {
            throw new AiTutorProviderException('Gemini could not read this image.', 'provider_unavailable', $exception);
        }

        if ($response->failed()) {
            throw new AiTutorProviderException('Gemini could not read this image.', 'provider_error');
        }

        $parts = data_get($response->json(), 'candidates.0.content.parts', []);
        $text = collect(is_array($parts) ? $parts : [])
            ->pluck('text')
            ->filter(fn ($part) => is_string($part))
            ->join("\n");

        if (trim($text) === '') {
            throw new AiTutorProviderException('Gemini did not find readable question text.', 'empty_response');
        }

        return new AiImageTextResult(
            text: trim($text),
            model: (string) (data_get($response->json(), 'modelVersion') ?? $model),
            inputTokens: is_numeric(data_get($response->json(), 'usageMetadata.promptTokenCount')) ? (int) data_get($response->json(), 'usageMetadata.promptTokenCount') : null,
            outputTokens: is_numeric(data_get($response->json(), 'usageMetadata.candidatesTokenCount')) ? (int) data_get($response->json(), 'usageMetadata.candidatesTokenCount') : null,
        );
    }
}
