<?php

namespace App\Http\Controllers\Admin;

use App\Models\AiOcrUsage;
use App\Models\ContentSource;
use App\Models\Payment;
use App\Models\Question;
use App\Models\QuestionReport;
use App\Models\User;
use Illuminate\Support\Facades\Gate;
use Illuminate\View\View;

final class DashboardController
{
    public function __invoke(): View
    {
        $questionMetrics = Question::query()
            ->selectRaw(
                'COUNT(*) AS total_count, COALESCE(SUM(CASE WHEN status IN (?, ?) THEN 1 ELSE 0 END), 0) AS review_count',
                ['draft', 'in_review'],
            )->first();

        $paymentMetrics = Gate::allows('billing.catalog.manage')
            ? Payment::query()->selectRaw(
                'COALESCE(SUM(CASE WHEN status IN (?, ?) THEN 1 ELSE 0 END), 0) AS pending_count,
                 COALESCE(SUM(CASE WHEN status = ? AND created_at >= ? THEN 1 ELSE 0 END), 0) AS failed_count,
                 COALESCE(SUM(CASE WHEN status = ? AND paid_at >= ? THEN 1 ELSE 0 END), 0) AS recent_paid_count',
                ['initiated', 'pending', 'failed', now()->subDays(7), 'successful', now()->subDays(30)],
            )->first()
            : null;

        return view('admin.dashboard', [
            'userCount' => User::query()->count(),
            'questionCount' => (int) ($questionMetrics->total_count ?? 0),
            'reviewQuestionCount' => (int) ($questionMetrics->review_count ?? 0),
            'openReportCount' => QuestionReport::query()->whereIn('status', ['open', 'triaged'])->count(),
            'sourceReviewCount' => ContentSource::query()->where('rights_status', 'pending_review')->count(),
            'recentOcrUsage' => AiOcrUsage::query()->where('created_at', '>=', now()->subDays(7))->count(),
            'pendingPayments' => (int) ($paymentMetrics->pending_count ?? 0),
            'failedPayments' => (int) ($paymentMetrics->failed_count ?? 0),
            'recentPaidPayments' => (int) ($paymentMetrics->recent_paid_count ?? 0),
        ]);
    }
}
