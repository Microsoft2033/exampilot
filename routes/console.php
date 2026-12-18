<?php

use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;
use App\Services\Practice\PracticeSessionService;
use App\Services\Billing\PaymentService;
use App\Models\QuestionOcrTask;
use App\Models\AiRequestPayload;
use App\Services\Ai\TopicTutorService;
use App\Services\Quizzes\StudentQuizExpirationService;
use App\Services\Questions\PastQuestionSearchCache;
use Illuminate\Support\Facades\Storage;

Artisan::command('about:exampilot', function () {
    $this->comment('ExamPilot application foundation is ready for MVP development.');
})->purpose('Show ExamPilot project status');

Artisan::command('practice:sessions:expire', function (PracticeSessionService $practice): int {
    $count = $practice->abandonExpiredSessions();
    $this->info("Marked {$count} expired practice session(s) as abandoned.");

    return 0;
})->purpose('Abandon in-progress practice sessions older than 14 days');

Schedule::command('practice:sessions:expire')->hourly()->withoutOverlapping();

Artisan::command('billing:payments:reconcile', function (PaymentService $payments): int {
    $count = $payments->reconcilePending();
    $this->info("Verified {$count} pending Paystack payment(s).");
    return 0;
})->purpose('Reconcile pending Paystack payments against the provider API');

Schedule::command('billing:payments:reconcile')->everyTenMinutes()->withoutOverlapping();

Artisan::command('ai:ocr:prune', function (): int {
    $expired = QuestionOcrTask::query()->where('expires_at', '<=', now())->orderBy('id')->limit(500)->get();
    foreach ($expired as $task) {
        if (is_string($task->image_path)) {
            Storage::disk('local')->delete($task->image_path);
        }
        $task->delete();
    }

    $this->info('Removed '.$expired->count().' expired question OCR task(s).');

    return 0;
})->purpose('Delete expired OCR results and any remaining private image files');

Schedule::command('ai:ocr:prune')->everyTenMinutes()->withoutOverlapping();

Artisan::command('ai:requests:prune', function (TopicTutorService $tutor): int {
    $expired = AiRequestPayload::query()->with('aiRequest')
        ->where('expires_at', '<=', now())->orderBy('id')->limit(200)->get();
    foreach ($expired as $payload) {
        if ($payload->aiRequest) {
            $tutor->releaseFailedRequest($payload->aiRequest, 'queue_payload_expired');
        }
        $payload->delete();
    }

    $this->info('Removed '.$expired->count().' expired AI request payload(s).');

    return 0;
})->purpose('Release credits and remove encrypted payloads from expired AI tutor jobs');

Schedule::command('ai:requests:prune')->everyTenMinutes()->withoutOverlapping();

Artisan::command('quizzes:expire', function (StudentQuizExpirationService $quizzes): int {
    $count = $quizzes->expireDue();
    $this->info("Automatically scored {$count} expired quiz(zes).");

    return 0;
})->purpose('Close timed quizzes and score saved answers when time runs out');

Schedule::command('quizzes:expire')->everyMinute()->withoutOverlapping();

Artisan::command('past-questions:cache:prune', function (PastQuestionSearchCache $cache): int {
    $count = $cache->prune();
    $this->info("Removed {$count} expired or rights-disabled past-question search cache record(s).");

    return 0;
})->purpose('Delete expired past-question API cache entries and purge entries when caching rights are disabled');

Schedule::command('past-questions:cache:prune')->everyMinute()->withoutOverlapping();
