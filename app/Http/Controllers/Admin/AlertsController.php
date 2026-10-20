<?php

namespace App\Http\Controllers\Admin;

use App\Models\AiOcrUsage;
use App\Models\AuditLog;
use App\Models\PaymentWebhookEvent;
use App\Models\SecurityEvent;
use Illuminate\View\View;

final class AlertsController
{
    public function __invoke(): View
    {
        $alerts = [];
        $loginThreshold = max(1, (int) config('admin_alerts.login_failures.threshold', 10));
        $loginWindow = max(1, (int) config('admin_alerts.login_failures.minutes', 60));
        $failedLogins = SecurityEvent::query()->where('event_type', 'login.failed')
            ->where('created_at', '>=', now()->subMinutes($loginWindow))->count();
        if ($failedLogins >= $loginThreshold) {
            $alerts[] = [
                'severity' => 'high',
                'title' => 'Repeated failed sign-ins',
                'detail' => number_format($failedLogins)." failed attempts in the last {$loginWindow} minutes; threshold is {$loginThreshold}.",
                'url' => route('admin.audit-logs.index', ['event' => 'login.failed']),
                'action' => 'Review sign-in events',
            ];
        }

        $importThreshold = max(1, (int) config('admin_alerts.import_failures.threshold', 5));
        $importWindow = max(1, (int) config('admin_alerts.import_failures.hours', 24));
        $failedImportPreviews = AuditLog::query()->where('event_type', 'questions.csv_import_rejected')
            ->where('created_at', '>=', now()->subHours($importWindow))->count();
        if ($failedImportPreviews >= $importThreshold) {
            $alerts[] = [
                'severity' => 'medium',
                'title' => 'Repeated question CSV errors',
                'detail' => number_format($failedImportPreviews)." previews contained invalid rows in the last {$importWindow} hours; threshold is {$importThreshold}.",
                'url' => route('admin.audit-logs.index', ['event' => 'questions.csv_import_rejected']),
                'action' => 'Review import events',
            ];
        }

        $webhookThreshold = max(1, (int) config('admin_alerts.webhook_failures.threshold', 3));
        $webhookWindow = max(1, (int) config('admin_alerts.webhook_failures.hours', 24));
        $failedWebhooks = PaymentWebhookEvent::query()->where('processing_status', 'failed')
            ->where('received_at', '>=', now()->subHours($webhookWindow))->count();
        if ($failedWebhooks >= $webhookThreshold) {
            $alerts[] = [
                'severity' => 'high',
                'title' => 'Payment webhook processing failures',
                'detail' => number_format($failedWebhooks)." failed webhooks in the last {$webhookWindow} hours; threshold is {$webhookThreshold}.",
                'url' => route('admin.alerts.webhooks'),
                'action' => 'Review webhook failures',
            ];
        }

        $todayStart = now()->startOfDay();
        $todayOcrSpend = (float) AiOcrUsage::query()->where('created_at', '>=', $todayStart)->sum('estimated_cost_usd');
        $priorDailySpend = AiOcrUsage::query()->where('created_at', '>=', $todayStart->copy()->subDays(7))
            ->where('created_at', '<', $todayStart)
            ->selectRaw('DATE(created_at) as usage_date, SUM(estimated_cost_usd) as daily_spend')
            ->groupByRaw('DATE(created_at)')->pluck('daily_spend');
        $priorDailyAverage = $priorDailySpend->sum() / 7;
        $spendMultiplier = max(1.1, (float) config('admin_alerts.ocr_spend.multiplier', 2.5));
        $minimumSpend = max(0.01, (float) config('admin_alerts.ocr_spend.minimum_usd', 5));
        if ($todayOcrSpend >= $minimumSpend && $todayOcrSpend > $priorDailyAverage * $spendMultiplier) {
            $alerts[] = [
                'severity' => 'high',
                'title' => 'OCR spend spike',
                'detail' => '$'.number_format($todayOcrSpend, 4)." estimated today vs $".number_format($priorDailyAverage, 4)." average per day over the previous seven days (".number_format($spendMultiplier, 1)."× threshold; minimum $".number_format($minimumSpend, 2).').',
                'url' => route('admin.ai-usage.ocr', ['days' => 7]),
                'action' => 'Review OCR usage',
            ];
        }

        return view('admin.alerts.index', [
            'alerts' => $alerts,
            'failedLogins' => $failedLogins,
            'loginWindow' => $loginWindow,
            'failedImportPreviews' => $failedImportPreviews,
            'importWindow' => $importWindow,
            'failedWebhooks' => $failedWebhooks,
            'webhookWindow' => $webhookWindow,
            'todayOcrSpend' => $todayOcrSpend,
            'priorDailyAverage' => $priorDailyAverage,
        ]);
    }

    public function webhooks(): View
    {
        $events = PaymentWebhookEvent::query()->where('processing_status', 'failed')
            ->latest('received_at')->paginate(50)->withQueryString();

        return view('admin.alerts.webhooks', compact('events'));
    }
}
