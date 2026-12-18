<?php

namespace Database\Seeders;

use App\Models\Product;
use Illuminate\Database\Seeder;

class ExamPilotPricingSeeder extends Seeder
{
    public function run(): void
    {
        $offers = [
            [
                'code' => 'study-pass-monthly',
                'name' => 'Study Pass — Monthly',
                'description' => 'One-time purchase; mock exam access for one month. No automatic renewal.',
                'product_type' => 'subscription',
                'entitlements' => ['mock_exams' => null],
                'amount' => 1500,
                'interval' => 'month',
                'interval_count' => 1,
            ],
            [
                'code' => 'study-pass-quarterly',
                'name' => 'Study Pass — 3 Months',
                'description' => 'One-time purchase; mock exam access for three months. No automatic renewal.',
                'product_type' => 'subscription',
                'entitlements' => ['mock_exams' => null],
                'amount' => 3500,
                'interval' => 'month',
                'interval_count' => 3,
            ],
            [
                'code' => 'ai-credits-100',
                'name' => 'AI Credits — 100',
                'description' => 'A one-time pack of 100 AI credits.',
                'product_type' => 'credit_pack',
                'entitlements' => ['ai.credits' => ['credits' => 100]],
                'amount' => 500,
                'interval' => null,
                'interval_count' => null,
            ],
            [
                'code' => 'ai-credits-300',
                'name' => 'AI Credits — 300',
                'description' => 'A one-time pack of 300 AI credits.',
                'product_type' => 'credit_pack',
                'entitlements' => ['ai.credits' => ['credits' => 300]],
                'amount' => 1200,
                'interval' => null,
                'interval_count' => null,
            ],
            [
                'code' => 'ai-credits-1000',
                'name' => 'AI Credits — 1,000',
                'description' => 'A one-time pack of 1,000 AI credits.',
                'product_type' => 'credit_pack',
                'entitlements' => ['ai.credits' => ['credits' => 1000]],
                'amount' => 3500,
                'interval' => null,
                'interval_count' => null,
            ],
        ];

        foreach ($offers as $offer) {
            $product = Product::query()->firstOrCreate(
                ['code' => $offer['code']],
                [
                    'name' => $offer['name'],
                    'description' => $offer['description'],
                    'product_type' => $offer['product_type'],
                    'status' => 'active',
                ],
            );

            foreach ($offer['entitlements'] as $key => $value) {
                $product->entitlements()->firstOrCreate(
                    ['entitlement_key' => $key],
                    ['value' => $value],
                );
            }

            $price = $product->prices()->where('currency', 'NGN')
                ->where('billing_interval', $offer['interval'])
                ->where('interval_count', $offer['interval_count']);

            if (! $price->exists()) {
                $product->prices()->create([
                    'currency' => 'NGN',
                    'amount' => $offer['amount'],
                    'billing_interval' => $offer['interval'],
                    'interval_count' => $offer['interval_count'],
                    'is_active' => true,
                    'effective_from' => now(),
                ]);
            }
        }
    }
}
