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
        $dailyUsage = AiOcrUsage::query()
            ->where('created_at', '>=', $from)
            ->selectRaw('DATE(created_at) as usage_date, COUNT(*) as attempts')
            ->selectRaw("SUM(CASE WHEN status = 'succeeded' THEN 1 ELSE 0 END) as successes")
            ->selectRaw("SUM(CASE WHEN status = 'failed' THEN 1 ELSE 0 END) as failures")
            ->selectRaw("SUM(CASE WHEN status = 'running' THEN 1 ELSE 0 END) as running")
            ->selectRaw('COALESCE(SUM(input_tokens), 0) as input_tokens, COALESCE(SUM(output_tokens), 0) as output_tokens, SUM(estimated_cost_usd) as estimated_cost_usd, COUNT(estimated_cost_usd) as cost_records')
            ->groupByRaw('DATE(created_at)')
            ->orderByDesc('usage_date')
            ->get();

        $periodTotals = (object) [
            'attempts' => (int) $dailyUsage->sum('attempts'),
            'successes' => (int) $dailyUsage->sum('successes'),
            'failures' => (int) $dailyUsage->sum('failures'),
            'input_tokens' => (int) $dailyUsage->sum('input_tokens'),
            'output_tokens' => (int) $dailyUsage->sum('output_tokens'),
            'estimated_cost_usd' => $dailyUsage->sum('cost_records') > 0 ? $dailyUsage->sum('estimated_cost_usd') : null,
        ];
        $todayTotals = $dailyUsage->firstWhere('usage_date', now()->toDateString()) ?? (object) [
            'attempts' => 0,
            'successes' => 0,
            'failures' => 0,
        ];

        $provider = (string) config('ai.provider', 'gemini');
        $providerName = $provider === 'groq' ? 'Groq' : 'Gemini';
        $globalLimit = (int) config("ocr.{$provider}_daily_limit_global", 100);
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
            'ratesConfigured' => is_numeric(config("ocr.{$provider}_input_usd_per_million_tokens"))
                && is_numeric(config("ocr.{$provider}_output_usd_per_million_tokens")),
            'providerName' => $providerName,
            'providerInputRateEnv' => strtoupper($provider).'_INPUT_USD_PER_MILLION_TOKENS',
            'providerOutputRateEnv' => strtoupper($provider).'_OUTPUT_USD_PER_MILLION_TOKENS',
        ]);
    }
}
