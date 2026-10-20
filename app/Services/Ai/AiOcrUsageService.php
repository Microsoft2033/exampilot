<?php

namespace App\Services\Ai;

use App\Exceptions\QuestionOcrException;
use App\Models\AiOcrUsage;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

final class AiOcrUsageService
{
    public function begin(User $user, string $idempotencyKey): AiOcrUsage
    {
        $provider = (string) config('ai.provider', 'gemini');
        $perUserLimit = (int) config("ocr.{$provider}_daily_limit_per_user", 3);
        $platformLimit = (int) config("ocr.{$provider}_daily_limit_global", 100);
        $today = now()->toDateString();

        return DB::transaction(function () use ($user, $idempotencyKey, $perUserLimit, $platformLimit, $today, $provider): AiOcrUsage {
            User::query()->whereKey($user->id)->lockForUpdate()->firstOrFail();

            if (AiOcrUsage::query()->where('user_id', $user->id)->where('idempotency_key', $idempotencyKey)->exists()) {
                throw new QuestionOcrException('This image has already been submitted. Upload it again to retry.');
            }

            if ($perUserLimit < 1 || $platformLimit < 1) {
                throw new QuestionOcrException('AI image reading is temporarily unavailable. Type the question instead.');
            }

            $globalBucket = 'global:'.$today;
            $userBucket = 'user:'.$user->id.':'.$today;
            $now = now();
            DB::table('ai_ocr_daily_budgets')->insertOrIgnore([
                ['bucket_key' => $globalBucket, 'usage_count' => 0, 'created_at' => $now, 'updated_at' => $now],
                ['bucket_key' => $userBucket, 'usage_count' => 0, 'created_at' => $now, 'updated_at' => $now],
            ]);

            $globalBudget = DB::table('ai_ocr_daily_budgets')->where('bucket_key', $globalBucket)->lockForUpdate()->first();
            $userBudget = DB::table('ai_ocr_daily_budgets')->where('bucket_key', $userBucket)->lockForUpdate()->first();

            if ((int) $userBudget->usage_count >= $perUserLimit) {
                throw new QuestionOcrException('You have reached today’s AI image-reading limit. Type the question or try again tomorrow.');
            }
            if ((int) $globalBudget->usage_count >= $platformLimit) {
                throw new QuestionOcrException('AI image reading has reached today’s service limit. Type the question or try again tomorrow.');
            }

            DB::table('ai_ocr_daily_budgets')->where('bucket_key', $globalBucket)->increment('usage_count', 1, ['updated_at' => $now]);
            DB::table('ai_ocr_daily_budgets')->where('bucket_key', $userBucket)->increment('usage_count', 1, ['updated_at' => $now]);

            return AiOcrUsage::query()->create([
                'user_id' => $user->id,
                'provider' => $provider,
                'model' => config('ai.model'),
                'input_cost_per_million_usd' => $this->configuredRate($provider.'_input_usd_per_million_tokens'),
                'output_cost_per_million_usd' => $this->configuredRate($provider.'_output_usd_per_million_tokens'),
                'status' => 'running',
                'idempotency_key' => $idempotencyKey,
                'started_at' => $now,
            ]);
        });
    }

    public function complete(AiOcrUsage $usage, string $model, ?int $inputTokens, ?int $outputTokens): void
    {
        $estimatedCost = null;
        if ($inputTokens !== null && $outputTokens !== null
            && $usage->input_cost_per_million_usd !== null
            && $usage->output_cost_per_million_usd !== null) {
            $estimatedCost = round(
                ($inputTokens * (float) $usage->input_cost_per_million_usd
                    + $outputTokens * (float) $usage->output_cost_per_million_usd) / 1_000_000,
                10,
            );
        }

        $usage->update([
            'model' => Str::limit($model, 120, ''),
            'status' => 'succeeded',
            'input_tokens' => $inputTokens,
            'output_tokens' => $outputTokens,
            'estimated_cost_usd' => $estimatedCost,
            'completed_at' => now(),
        ]);
    }

    public function fail(AiOcrUsage $usage, string $errorCode): void
    {
        $usage->update([
            'status' => 'failed',
            'error_code' => Str::limit($errorCode, 80, ''),
            'completed_at' => now(),
        ]);
    }

    public function usedToday(User $user): int
    {
        return (int) DB::table('ai_ocr_daily_budgets')
            ->where('bucket_key', 'user:'.$user->id.':'.now()->toDateString())
            ->value('usage_count');
    }

    private function configuredRate(string $key): ?float
    {
        $rate = config('ocr.'.$key);

        return is_numeric($rate) && (float) $rate >= 0 ? (float) $rate : null;
    }
}
