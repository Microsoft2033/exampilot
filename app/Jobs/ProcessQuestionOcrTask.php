<?php

namespace App\Jobs;

use App\Exceptions\QuestionOcrException;
use App\Models\QuestionOcrTask;
use App\Services\Ai\QuestionOcrService;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Storage;
use Illuminate\Http\UploadedFile;
use Throwable;

final class ProcessQuestionOcrTask implements ShouldQueue
{
    use Dispatchable;
    use InteractsWithQueue;
    use Queueable;
    use SerializesModels;

    public int $tries = 1;

    public int $timeout = 70;

    public function __construct(public readonly int $taskId) {}

    public function handle(QuestionOcrService $ocr): void
    {
        $task = QuestionOcrTask::query()->find($this->taskId);
        if (! $task || $task->status !== 'queued') {
            return;
        }

        if ($task->expires_at->isPast()) {
            if (is_string($task->image_path)) {
                Storage::disk('local')->delete($task->image_path);
            }
            $task->forceFill(['status' => 'expired', 'image_path' => null])->save();

            return;
        }

        $task->forceFill(['status' => 'running'])->save();

        try {
            $imagePath = $task->image_path;
            if (! is_string($imagePath) || ! Storage::disk('local')->exists($imagePath)) {
                throw new QuestionOcrException('The uploaded image expired before it could be read. Please upload it again.');
            }

            $image = new UploadedFile(
                Storage::disk('local')->path($imagePath),
                basename($imagePath),
                $task->mime_type,
                null,
                true,
            );
            $text = $ocr->extract($image, $task->user, $task->idempotency_key);

            $task->forceFill([
                'status' => 'succeeded',
                'recognized_text' => $text,
                'error_message' => null,
                'completed_at' => now(),
                'expires_at' => now()->addMinutes(30),
            ])->save();
        } catch (Throwable $exception) {
            if (! $exception instanceof QuestionOcrException) {
                report($exception);
            }
            $task->forceFill([
                'status' => 'failed',
                'recognized_text' => null,
                'error_message' => $exception instanceof QuestionOcrException
                    ? $exception->getMessage()
                    : 'We could not read the question from this image. Try a clearer photo or type it instead.',
                'completed_at' => now(),
                'expires_at' => now()->addMinutes(30),
            ])->save();
        } finally {
            if (is_string($task->image_path)) {
                Storage::disk('local')->delete($task->image_path);
                $task->forceFill(['image_path' => null])->save();
            }
        }
    }

    public function failed(Throwable $exception): void
    {
        $task = QuestionOcrTask::query()->find($this->taskId);
        if (! $task) {
            return;
        }

        if (is_string($task->image_path)) {
            Storage::disk('local')->delete($task->image_path);
        }
        $task->forceFill([
            'status' => 'failed',
            'image_path' => null,
            'recognized_text' => null,
            'error_message' => 'We could not read the question from this image. Try again or type it instead.',
            'completed_at' => now(),
            'expires_at' => now()->addMinutes(30),
        ])->save();
        report($exception);
    }
}
