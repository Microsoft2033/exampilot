<?php

namespace App\Services\Ai;

use App\Exceptions\QuestionOcrException;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Symfony\Component\Process\Process;
use Throwable;

final class QuestionOcrService
{
    public function __construct(
        private readonly GeminiQuestionImageReader $geminiReader,
        private readonly GroqQuestionImageReader $groqReader,
        private readonly AiOcrUsageService $usage,
    ) {}

    public function extract(UploadedFile $image, User $user, string $idempotencyKey, string $contentType = 'question'): string
    {
        $imagePath = $image->getRealPath();
        if (! is_string($imagePath) || ! is_file($imagePath)) {
            throw new QuestionOcrException('The uploaded image is no longer available. Please upload it again.');
        }

        $provider = (string) config('ai.provider', 'gemini');
        $documentName = $contentType === 'answer' ? 'answer' : 'question';
        $maximumLength = $contentType === 'answer' ? 20000 : 7000;
        $transcriptionPrompt = $contentType === 'answer'
            ? 'Transcribe only the student\'s handwritten answer visible in this image. The image is the source of truth. Preserve the student\'s exact wording, spelling, punctuation, equations, and line breaks. Do not solve the question, correct the student, summarize, or add any missing content. If any word or symbol cannot be read confidently, write [unclear]. Return only the transcription.'
            : 'Transcribe the exam question visible in this image, including answer choices, numbers, symbols, and labels. Do not solve it or add explanations. Preserve the original wording and line breaks. If a character is unclear, write [unclear] instead of guessing. Return only the transcription.';
        $text = $this->extractWithTesseract($imagePath);

        // Groq vision checks Tesseract's draft against the uploaded image, avoiding
        // the old behavior where any short OCR result was accepted as final.
        if ($provider === 'groq') {
            if (! config('ocr.groq_fallback_enabled', true)) {
                return $this->validatedText($text, $maximumLength);
            }

            $usage = $this->usage->begin($user, $idempotencyKey);
            try {
                $result = $this->groqReader->extract($image, $text ?? '', $transcriptionPrompt);
                $this->usage->complete($usage, $result->model, $result->inputTokens, $result->outputTokens);
            } catch (Throwable $exception) {
                $this->usage->fail($usage, $exception instanceof \App\Exceptions\AiTutorProviderException ? $exception->category : 'ocr_error');
                report($exception);
                if ($text !== null && mb_strlen($text) >= 4) {
                    return $this->validatedText($text, $maximumLength);
                }
                throw new QuestionOcrException('We could not read the '.$documentName.' from this image. Try a clearer photo or type your '.$documentName.' instead.', previous: $exception);
            }

            return $this->validatedText(trim($result->text), $maximumLength);
        }

        if ($text !== null && mb_strlen($text) > $maximumLength) {
            throw new QuestionOcrException('This image contains too much text. Crop it to one '.$documentName.' and try again.');
        }

        if ($text !== null && mb_strlen($text) >= 4 && $contentType !== 'answer') {
            return $text;
        }

        if (! config("ocr.{$provider}_fallback_enabled", true)) {
            if ($text !== null && mb_strlen($text) >= 4) {
                return $this->validatedText($text, $maximumLength);
            }
            throw new QuestionOcrException('We could not read enough text from that image. Try a clearer photo or type your '.$documentName.' instead.');
        }

        $usage = $this->usage->begin($user, $idempotencyKey);
        try {
            $result = $this->geminiReader->extract($image, $transcriptionPrompt);
            $this->usage->complete($usage, $result->model, $result->inputTokens, $result->outputTokens);
            $text = trim($result->text);
        } catch (Throwable $exception) {
            $this->usage->fail($usage, $exception instanceof \App\Exceptions\AiTutorProviderException ? $exception->category : 'ocr_error');
            report($exception);
            throw new QuestionOcrException('We could not read the '.$documentName.' from this image. Try a clearer photo or type your '.$documentName.' instead.', previous: $exception);
        }

        return $this->validatedText($text, $maximumLength);
    }

    private function validatedText(?string $text, int $maximumLength = 7000): string
    {
        $text = trim((string) $text);
        if (mb_strlen($text) < 4) {
            throw new QuestionOcrException('We could not read enough text from that image. Try a clearer photo or type your response instead.');
        }
        if (mb_strlen($text) > $maximumLength) {
            throw new QuestionOcrException('This image contains too much text. Crop it to one page and try again.');
        }

        return $text;
    }

    private function extractWithTesseract(string $imagePath): ?string
    {
        $binary = trim((string) config('ocr.tesseract_binary', 'tesseract'));
        if ($binary === '') return null;

        $process = new Process([
            $binary,
            $imagePath,
            'stdout',
            '-l', (string) config('ocr.language', 'eng'),
            '--psm', (string) config('ocr.page_segmentation_mode', 6),
        ]);
        $process->setTimeout((float) config('ocr.timeout', 20));

        try {
            $process->run();
        } catch (Throwable $exception) {
            report($exception);
            return null;
        }

        if (! $process->isSuccessful()) {
            report(new \RuntimeException('Tesseract OCR process failed: '.$process->getErrorOutput()));
            return null;
        }

        $text = trim(str_replace("\f", '', $process->getOutput()));

        return preg_replace("/\n{3,}/", "\n\n", $text) ?? $text;
    }
}
