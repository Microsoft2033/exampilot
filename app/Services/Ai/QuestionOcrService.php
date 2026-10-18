<?php

namespace App\Services\Ai;

use App\Exceptions\QuestionOcrException;
use Illuminate\Http\UploadedFile;
use Symfony\Component\Process\Process;
use Throwable;

final class QuestionOcrService
{
    public function extract(UploadedFile $image): string
    {
        $binary = trim((string) config('ocr.tesseract_binary', 'tesseract'));
        if ($binary === '') {
            throw new QuestionOcrException('Image reading is not configured. Please contact support or type the question instead.');
        }
        $imagePath = $image->getRealPath();
        if (! is_string($imagePath) || ! is_file($imagePath)) {
            throw new QuestionOcrException('The uploaded image is no longer available. Please upload it again.');
        }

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
            throw new QuestionOcrException('Tesseract could not read this image. Please contact support or type the question instead.', previous: $exception);
        }

        if (! $process->isSuccessful()) {
            report(new \RuntimeException('Tesseract OCR process failed: '.$process->getErrorOutput()));
            throw new QuestionOcrException('Tesseract could not read this image. Try a clearer image or type the question instead.');
        }

        $text = trim(str_replace("\f", '', $process->getOutput()));
        $text = preg_replace("/\n{3,}/", "\n\n", $text) ?? $text;
        if (mb_strlen(trim($text)) < 4) {
            throw new QuestionOcrException('We could not find readable question text in that image. Try a clearer photo or type the question instead.');
        }
        if (mb_strlen($text) > 7000) {
            throw new QuestionOcrException('This image contains too much text. Crop it to one question and try again.');
        }

        return $text;
    }
}
