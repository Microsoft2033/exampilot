<?php

use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;
use App\Services\Practice\PracticeSessionService;
use App\Services\Billing\PaymentService;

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
