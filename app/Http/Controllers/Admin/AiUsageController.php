<?php

namespace App\Http\Controllers\Admin;

use App\Models\AiOcrUsage;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

final class AiUsageController
{
    public function ocr(Request $request): View
    {
        $requestedDays = (int) $request->query('days', 7);
        $days = in_array($requestedDays, [7, 30, 90], true) ? $requestedDays : 7;
        $from = now()->startOfDay()->subDays($days - 1);
        $todayStart = now()->startOfDay();

        $dailyUsage = AiOcrUsage::query()
            ->where('created_at', '>=', $from)
            ->selectRaw('DATE(created_at) as usage_date, COUNT(*) as attempts')
            ->selectRaw("SUM(CASE WHEN status = 'succeeded' THEN 1 ELSE 0 END) as successes")
            ->selectRaw("SUM(CASE WHEN status = 'failed' THEN 1 ELSE 0 END) as failures")
            ->selectRaw("SUM(CASE WHEN status = 'running' THEN 1 ELSE 0 END) as running")
            ->selectRaw('COALESCE(SUM(input_tokens), 0) as input_tokens, COALESCE(SUM(output_tokens), 0) as output_tokens')
            ->groupByRaw('DATE(created_at)')
            ->orderByDesc('usage_date')
            ->get();

        $periodTotals = AiOcrUsage::query()
            ->where('created_at', '>=', $from)
            ->selectRaw('COUNT(*) as attempts')
            ->selectRaw("SUM(CASE WHEN status = 'succeeded' THEN 1 ELSE 0 END) as successes")
            ->selectRaw("SUM(CASE WHEN status = 'failed' THEN 1 ELSE 0 END) as failures")
            ->selectRaw('COALESCE(SUM(input_tokens), 0) as input_tokens, COALESCE(SUM(output_tokens), 0) as output_tokens')
            ->first();

        $todayTotals = AiOcrUsage::query()
            ->where('created_at', '>=', $todayStart)
            ->selectRaw('COUNT(*) as attempts')
            ->selectRaw("SUM(CASE WHEN status = 'succeeded' THEN 1 ELSE 0 END) as successes")
            ->selectRaw("SUM(CASE WHEN status = 'failed' THEN 1 ELSE 0 END) as failures")
            ->first();

        $globalLimit = (int) config('ocr.gemini_daily_limit_global', 100);
        $globalUsage = (int) DB::table('ai_ocr_daily_budgets')
            ->where('bucket_key', 'global:'.now()->toDateString())
            ->value('usage_count');

        return view('admin.ai-usage.ocr', [
            'days' => $days,
            'dailyUsage' => $dailyUsage,
            'periodTotals' => $periodTotals,
            'todayTotals' => $todayTotals,
            'globalLimit' => $globalLimit,
            'globalUsage' => $globalUsage,
            'globalUsagePercent' => $globalLimit > 0 ? min(100, (int) round($globalUsage / $globalLimit * 100)) : 0,
        ]);
    }
}
