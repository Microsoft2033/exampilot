<?php

namespace App\Http\Controllers\Admin;

use App\Models\CreditAccount;
use App\Models\Product;
use App\Models\ProductPrice;
use App\Models\Subscription;
use App\Models\User;
use App\Models\UserEntitlement;
use App\Services\Ai\AiCreditLedgerService;
use App\Support\AccountActivity;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

final class PlanGrantController
{
    public function index(): View
    {
        $prices = ProductPrice::query()
            ->where('currency', 'NGN')
            ->where('is_active', true)
            ->where('effective_from', '<=', now())
            ->where(fn ($query) => $query->whereNull('effective_until')->orWhere('effective_until', '>', now()))
            ->whereHas('product', fn ($query) => $query->where('status', 'active')->whereHas('entitlements'))
            ->with(['product.entitlements'])
            ->orderBy('product_id')->orderByDesc('effective_from')->get();

        return view('admin.billing.grants', compact('prices'));
    }

    public function store(Request $request, AiCreditLedgerService $credits, AccountActivity $activity): RedirectResponse
    {
        $data = $request->validate([
            'user_email' => ['required', 'email', 'max:180', 'exists:users,email'],
            'price_id' => ['required', 'integer', 'exists:prices,id'],
            'operation_id' => ['required', 'uuid'],
            'reason' => ['required', 'string', 'min:10', 'max:220', 'regex:/\\S/'],
        ]);

        $user = User::query()->where('email', $data['user_email'])->firstOrFail();
        $price = ProductPrice::query()->whereKey($data['price_id'])
            ->where('currency', 'NGN')->where('is_active', true)
            ->where('effective_from', '<=', now())
            ->where(fn ($query) => $query->whereNull('effective_until')->orWhere('effective_until', '>', now()))
            ->with(['product.entitlements'])->firstOrFail();
        $product = $price->product;
        abort_unless($product && $product->status === 'active' && $product->entitlements->isNotEmpty(), 404);

        $grantId = (string) $data['operation_id'];
        $now = now();
        $endsAt = null;
        if ($product->product_type === 'subscription') {
            $interval = $price->billing_interval;
            $intervalCount = (int) ($price->interval_count ?: 1);
            if (! in_array($interval, ['day', 'week', 'month', 'year'], true)) {
                return back()->withInput()->withErrors(['price_id' => 'This subscription plan does not have a valid billing period.']);
            }
            $endsAt = $now->copy()->add($intervalCount, $interval);
        }

        $creditGrant = $product->entitlements->firstWhere('entitlement_key', 'ai.credits');
        $creditAmount = 0;
        if ($creditGrant) {
            $creditAmount = $creditGrant->value['credits'] ?? 0;
            if ($product->product_type !== 'credit_pack' || ! is_int($creditAmount) || $creditAmount < 1 || $creditAmount > 1_000_000) {
                return back()->withInput()->withErrors(['price_id' => 'The selected plan has an invalid AI credit grant.']);
            }
        }

        DB::transaction(function () use ($request, $credits, $activity, $user, $product, $price, $data, $grantId, $now, $endsAt, $creditAmount): void {
            $existingGrant = UserEntitlement::query()->where('source_type', 'admin_plan_grant')->where('source_id', $grantId)->exists();
            if ($existingGrant) {
                return;
            }

            if ($product->product_type === 'subscription') {
                Subscription::query()->create([
                    'user_id' => $user->id,
                    'product_id' => $product->id,
                    'status' => 'active',
                    'starts_at' => $now,
                    'ends_at' => $endsAt,
                    'auto_renew' => false,
                ]);
            }

            if ($creditAmount > 0) {
                $credits->grant(
                    $user,
                    $creditAmount,
                    'admin-plan-'.$grantId,
                    'admin_plan_grant',
                    $grantId,
                    'AI credits granted from plan '.$product->name.'. '.trim($data['reason']),
                    $request->user(),
                );
            }

            foreach ($product->entitlements->reject(fn ($entitlement) => $entitlement->entitlement_key === 'ai.credits') as $entitlement) {
                UserEntitlement::query()->create([
                    'user_id' => $user->id,
                    'entitlement_key' => $entitlement->entitlement_key,
                    'value' => $entitlement->value,
                    'source_type' => 'admin_plan_grant',
                    'source_id' => $grantId,
                    'starts_at' => $now,
                    'ends_at' => $endsAt,
                    'status' => 'active',
                    'created_by' => $request->user()->id,
                ]);
            }

            $activity->audit($request, 'billing.admin_plan_granted', $request->user(), User::class, $user->id, [
                'operation_id' => $grantId,
                'product_id' => $product->id,
                'product_name' => $product->name,
                'product_type' => $product->product_type,
                'price_id' => $price->id,
                'credits_granted' => $creditAmount,
                'ends_at' => $endsAt?->toIso8601String(),
                'reason' => trim($data['reason']),
            ]);
        });

        $balance = $creditAmount > 0
            ? (int) CreditAccount::query()->where('user_id', $user->id)->value('available_credits')
            : null;
        $message = "Granted {$product->name} to {$user->email}.";
        if ($creditAmount > 0) {
            $message .= " Added {$creditAmount} AI credits; available balance: {$balance}.";
        }
        if ($endsAt) {
            $message .= ' Access expires '. $endsAt->format('j M Y, H:i').'.';
        }

        return redirect()->route('admin.billing.grants')->with('success', $message);
    }
}
