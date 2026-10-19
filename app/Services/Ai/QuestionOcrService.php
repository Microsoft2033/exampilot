<?php

namespace App\Services\Ai;

use App\Exceptions\QuestionOcrException;
use Illuminate\Http\UploadedFile;
use Symfony\Component\Process\Process;
use Throwable;

final class QuestionOcrService
{
    public function __construct(private readonly GeminiQuestionImageReader $geminiReader) {}

    public function extract(UploadedFile $image): string
    {
        $imagePath = $image->getRealPath();
        if (! is_string($imagePath) || ! is_file($imagePath)) {
            throw new QuestionOcrException('The uploaded image is no longer available. Please upload it again.');
        }

        $text = $this->extractWithTesseract($imagePath);
        if ($text !== null && mb_strlen($text) > 7000) {
            throw new QuestionOcrException('This image contains too much text. Crop it to one question and try again.');
        }

        if ($text !== null && mb_strlen($text) >= 4) {
            return $text;
        }

        if (! config('ocr.gemini_fallback_enabled', true)) {
            throw new QuestionOcrException('We could not read enough text from that image. Try a clearer photo or type the question instead.');
        }

        try {
            $text = trim($this->geminiReader->extract($image));
        } catch (Throwable $exception) {
            report($exception);
            throw new QuestionOcrException('We could not read the question from this image. Try a clearer photo or type the question instead.', previous: $exception);
        }

        if (mb_strlen($text) < 4) {
            throw new QuestionOcrException('We could not read enough text from that image. Try a clearer photo or type the question instead.');
        }
        if (mb_strlen($text) > 7000) {
            throw new QuestionOcrException('This image contains too much text. Crop it to one question and try again.');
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
