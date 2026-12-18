<?php

namespace App\Http\Controllers\Admin;

use App\Models\Product;
use App\Models\ProductEntitlement;
use App\Models\ProductPrice;
use App\Support\AccountActivity;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

final class BillingCatalogController
{
    public function index(): View
    {
        $products = Product::query()->with(['entitlements', 'prices' => fn ($query) => $query->latest()])
            ->orderBy('status')->orderBy('name')->paginate(20);

        return view('admin.billing.catalog', compact('products'));
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'code' => ['required', 'string', 'alpha_dash:ascii', 'max:80', 'unique:products,code'],
            'name' => ['required', 'string', 'max:180'],
            'description' => ['nullable', 'string', 'max:5000'],
            'product_type' => ['required', Rule::in(['subscription', 'exam_package', 'credit_pack', 'school_plan', 'one_time_access'])],
        ]);
        $product = Product::query()->create([...$data, 'status' => 'draft']);
        app(AccountActivity::class)->audit($request, 'billing_product.created', $request->user(), Product::class, $product->id, ['product_type' => $product->product_type]);

        return redirect()->route('admin.billing.catalog')->with('success', 'Draft plan created. Add its feature entitlements and a price before publishing.');
    }

    public function update(Request $request, Product $product): RedirectResponse
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:180'],
            'description' => ['nullable', 'string', 'max:5000'],
        ]);
        $product->update($data);
        app(AccountActivity::class)->audit($request, 'billing_product.updated', $request->user(), Product::class, $product->id);

        return redirect()->route('admin.billing.catalog')->with('success', 'Plan details updated. Existing orders retain their purchase-time name and terms.');
    }

    public function storeEntitlement(Request $request, Product $product): RedirectResponse
    {
        $data = $request->validate([
            'entitlement_key' => ['required', 'string', 'max:100', 'regex:/^[a-z][a-z0-9]*(?:[._][a-z0-9]+)*$/i'],
            'value_json' => ['nullable', 'json', 'max:2000'],
        ]);
        $value = null;
        if (filled($data['value_json'] ?? null)) {
            $decoded = json_decode((string) $data['value_json']);
            if (! $decoded instanceof \stdClass) {
                return back()->withInput()->withErrors(['value_json' => 'Enter a JSON object, such as {"daily_limit": 20}, or leave this blank for simple access.']);
            }
            $value = (array) $decoded;
        }

        if ($data['entitlement_key'] === 'ai.credits') {
            if ($product->product_type !== 'credit_pack') {
                return back()->withInput()->withErrors(['entitlement_key' => 'AI credits can only be included in a credit pack.']);
            }
            if (! is_array($value) || array_keys($value) !== ['credits'] || ! is_int($value['credits'] ?? null)
                || $value['credits'] < 1 || $value['credits'] > 1_000_000) {
                return back()->withInput()->withErrors(['value_json' => 'AI credit packs need a JSON value like {"credits": 100}, from 1 to 1,000,000 credits.']);
            }
        }

        $entitlement = ProductEntitlement::query()->updateOrCreate(
            ['product_id' => $product->id, 'entitlement_key' => $data['entitlement_key']],
            ['value' => $value],
        );
        app(AccountActivity::class)->audit($request, 'billing_product.entitlement_saved', $request->user(), Product::class, $product->id, ['entitlement_key' => $entitlement->entitlement_key]);

        return redirect()->route('admin.billing.catalog')->with('success', 'Feature entitlement saved to the plan.');
    }

    public function storePrice(Request $request, Product $product): RedirectResponse
    {
        $data = $request->validate([
            'amount' => ['required', 'numeric', 'gt:0', 'max:100000000'],
            'billing_interval' => ['nullable', Rule::in(['day', 'week', 'month', 'year'])],
            'interval_count' => ['nullable', 'integer', 'between:1,99'],
        ]);
        if ($product->product_type === 'subscription' && blank($data['billing_interval'] ?? null)) {
            return back()->withInput()->withErrors(['billing_interval' => 'Choose a billing period for a subscription.']);
        }
        if ($product->product_type !== 'subscription' && filled($data['billing_interval'] ?? null)) {
            return back()->withInput()->withErrors(['billing_interval' => 'Only subscription plans can use a recurring billing period.']);
        }

        $price = $product->prices()->create([
            'currency' => 'NGN',
            'amount' => $data['amount'],
            'billing_interval' => $data['billing_interval'] ?? null,
            'interval_count' => filled($data['billing_interval'] ?? null) ? (int) ($data['interval_count'] ?: 1) : null,
            'is_active' => true,
            'effective_from' => now(),
        ]);
        app(AccountActivity::class)->audit($request, 'billing_product.price_created', $request->user(), Product::class, $product->id, ['price_id' => $price->id, 'currency' => $price->currency]);

        return redirect()->route('admin.billing.catalog')->with('success', 'Price added. It will not appear to learners until this draft plan is published.');
    }

    public function updatePrice(Request $request, Product $product, ProductPrice $price): RedirectResponse
    {
        abort_unless((int) $price->product_id === (int) $product->id, 404);
        abort_unless($price->is_active, 404);

        $data = $request->validate([
            'amount' => ['required', 'numeric', 'gt:0', 'max:100000000'],
            'billing_interval' => ['nullable', Rule::in(['day', 'week', 'month', 'year'])],
            'interval_count' => ['nullable', 'integer', 'between:1,99'],
        ]);
        if ($product->product_type === 'subscription' && blank($data['billing_interval'] ?? null)) {
            return back()->withInput()->withErrors(['billing_interval' => 'Choose a billing period for a subscription.']);
        }
        if ($product->product_type !== 'subscription' && filled($data['billing_interval'] ?? null)) {
            return back()->withInput()->withErrors(['billing_interval' => 'Only subscription plans can use a recurring billing period.']);
        }

        $replacement = DB::transaction(function () use ($product, $price, $data): ProductPrice {
            $lockedPrice = ProductPrice::query()->whereKey($price->id)->lockForUpdate()->firstOrFail();
            $attributes = [
                'amount' => $data['amount'],
                'billing_interval' => $data['billing_interval'] ?? null,
                'interval_count' => filled($data['billing_interval'] ?? null) ? (int) ($data['interval_count'] ?: 1) : null,
            ];
            $newPrice = $product->prices()->create([
                ...$attributes,
                'currency' => $lockedPrice->currency,
                'is_active' => true,
                'effective_from' => now(),
            ]);
            $lockedPrice->forceFill(['is_active' => false, 'effective_until' => now()])->save();

            return $newPrice;
        });

        app(AccountActivity::class)->audit($request, 'billing_product.price_updated', $request->user(), Product::class, $product->id, [
            'price_id' => $replacement->id,
            'replaced_price_id' => $price->id,
            'currency' => $replacement->currency,
            'amount' => $replacement->amount,
            'billing_interval' => $replacement->billing_interval,
            'interval_count' => $replacement->interval_count,
        ]);

        return redirect()->route('admin.billing.catalog')->with('success', 'Price updated. Terms attached to existing orders remain unchanged.');
    }

    public function publish(Request $request, Product $product): RedirectResponse
    {
        $hasPrice = $product->prices()->where('is_active', true)->where('currency', 'NGN')->where('amount', '>', 0)
            ->where('effective_from', '<=', now())->where(fn ($query) => $query->whereNull('effective_until')->orWhere('effective_until', '>', now()))->exists();
        $creditGrant = $product->entitlements()->where('entitlement_key', 'ai.credits')->first();
        $creditValue = $creditGrant?->value;
        $hasCreditGrant = $product->product_type !== 'credit_pack'
            || (is_array($creditValue) && array_keys($creditValue) === ['credits']
                && is_int($creditValue['credits'] ?? null) && $creditValue['credits'] >= 1 && $creditValue['credits'] <= 1_000_000);
        if ($product->entitlements()->doesntExist() || ! $hasPrice || ! $hasCreditGrant) {
            return back()->withErrors(['product' => $product->product_type === 'credit_pack'
                ? 'A credit pack needs an ai.credits value and an active NGN price before it can be published.'
                : 'A plan needs at least one feature entitlement and one active NGN price before it can be published.']);
        }

        $product->forceFill(['status' => 'active'])->save();
        app(AccountActivity::class)->audit($request, 'billing_product.published', $request->user(), Product::class, $product->id);

        return redirect()->route('admin.billing.catalog')->with('success', 'Plan published and available on the learner subscriptions page.');
    }

    public function pause(Request $request, Product $product): RedirectResponse
    {
        $product->forceFill(['status' => 'draft'])->save();
        app(AccountActivity::class)->audit($request, 'billing_product.paused', $request->user(), Product::class, $product->id);

        return redirect()->route('admin.billing.catalog')->with('success', 'Plan sales paused. Existing verified access grants remain unchanged.');
    }
}
