<?php

namespace App\Services\Billing;

use App\Models\Order;
use App\Models\Payment;
use App\Models\PaymentWebhookEvent;
use App\Models\ProductPrice;
use App\Models\Subscription;
use App\Models\User;
use App\Models\UserEntitlement;
use App\Services\Ai\AiCreditLedgerService;
use App\Support\AccountActivity;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use RuntimeException;

final class PaymentService
{
    public function __construct(
        private readonly PaystackGateway $gateway,
        private readonly AiCreditLedgerService $aiCredits,
    ) {}

    public function checkout(User $user, ProductPrice $price, string $idempotencyKey): string
    {
        $price->loadMissing(['product', 'product.entitlements']);
        if ($price->product->status !== 'active' || ! $this->priceIsAvailable($price)
            || $price->currency !== 'NGN' || (float) $price->amount <= 0 || $price->product->entitlements->isEmpty()) {
            throw ValidationException::withMessages(['price' => 'This product is not available for checkout.']);
        }
        if ($price->product->product_type === 'subscription'
            && (! in_array($price->billing_interval, ['day', 'week', 'month', 'year'], true) || (int) ($price->interval_count ?: 1) < 1)) {
            throw ValidationException::withMessages(['price' => 'This subscription period is not configured correctly.']);
        }
        if (config('services.paystack.secret_key') === null || config('services.paystack.secret_key') === '') {
            throw ValidationException::withMessages(['payment' => 'Online checkout is not configured yet.']);
        }

        $existing = Order::query()->where('user_id', $user->id)->where('idempotency_key', $idempotencyKey)->with(['payments', 'items'])->first();
        if ($existing) {
            if ((int) $existing->items->first()?->price_id !== (int) $price->id) {
                throw ValidationException::withMessages(['payment' => 'This checkout key belongs to a different product. Refresh the subscriptions page and try again.']);
            }
            $url = $existing->payments->first()?->metadata['authorization_url'] ?? null;
            if (is_string($url) && $url !== '') return $url;
            throw ValidationException::withMessages(['payment' => 'This checkout request has already been processed.']);
        }

        $reference = 'ep-'.strtolower((string) Str::ulid());
        try {
            $payment = DB::transaction(function () use ($user, $price, $idempotencyKey, $reference): Payment {
                $price->refresh();
                if (! $this->priceIsAvailable($price)) throw ValidationException::withMessages(['price' => 'This price is no longer available.']);
                $order = Order::query()->create([
                    'user_id' => $user->id, 'status' => 'pending', 'currency' => $price->currency,
                    'subtotal' => $price->amount, 'total' => $price->amount, 'idempotency_key' => $idempotencyKey,
                ]);
                $item = $order->items()->create([
                    'product_id' => $price->product_id, 'price_id' => $price->id,
                    'product_name_snapshot' => $price->product->name, 'quantity' => 1,
                    'unit_amount' => $price->amount, 'line_total' => $price->amount,
                    'entitlements_snapshot' => $price->product->entitlements->mapWithKeys(fn ($entitlement) => [$entitlement->entitlement_key => $entitlement->value])->all(),
                ]);
                return Payment::query()->create([
                    'order_id' => $order->id, 'user_id' => $user->id, 'gateway' => 'paystack',
                    'gateway_reference' => $reference, 'idempotency_key' => $idempotencyKey,
                    'amount' => $price->amount, 'currency' => $price->currency, 'status' => 'initiated',
                    'metadata' => ['order_item_id' => $item->id],
                ]);
            });
        } catch (UniqueConstraintViolationException) {
            $existing = Order::query()->where('user_id', $user->id)->where('idempotency_key', $idempotencyKey)->with(['payments', 'items'])->first();
            if ((int) $existing?->items->first()?->price_id !== (int) $price->id) {
                throw ValidationException::withMessages(['payment' => 'This checkout key belongs to a different product. Refresh the subscriptions page and try again.']);
            }
            $url = $existing?->payments->first()?->metadata['authorization_url'] ?? null;
            if (is_string($url) && $url !== '') return $url;
            throw ValidationException::withMessages(['payment' => 'This checkout request has already been processed.']);
        }

        try {
            $data = $this->gateway->initialize([
                'email' => $user->email,
                'amount' => (string) $this->minorUnits((string) $payment->amount),
                'currency' => $payment->currency,
                'reference' => $reference,
                'callback_url' => route('billing.paystack.callback'),
                'metadata' => json_encode(['order_id' => $payment->order->public_id], JSON_THROW_ON_ERROR),
            ]);
            $url = $data['authorization_url'] ?? null;
            if (! is_string($url) || parse_url($url, PHP_URL_SCHEME) !== 'https' || parse_url($url, PHP_URL_HOST) !== 'checkout.paystack.com'
                || ($data['reference'] ?? null) !== $reference) {
                throw new RuntimeException('Paystack returned invalid checkout details.');
            }
            $payment->forceFill(['status' => 'pending', 'gateway_status' => 'initialized', 'metadata' => ['order_item_id' => $payment->metadata['order_item_id'], 'authorization_url' => $url]])->save();
            return $url;
        } catch (\Throwable $exception) {
            $payment->forceFill(['status' => 'failed', 'gateway_status' => 'initialization_error', 'failure_code' => 'initialization_failed'])->save();
            $payment->order()->update(['status' => 'failed']);
            Log::warning('Paystack checkout initialization failed.', ['payment_id' => $payment->id, 'exception' => $exception::class]);
            throw ValidationException::withMessages(['payment' => 'Checkout could not be started. Please try again.']);
        }
    }

    public function verifyAndFulfill(string $reference): bool
    {
        $payment = Payment::query()->where('gateway', 'paystack')->where('gateway_reference', $reference)
            ->with(['order.user', 'order.items.product', 'order.items.price'])->firstOrFail();
        if ($payment->status === 'successful') return true;
        $data = $this->gateway->verify($reference);

        $failure = null;
        $providerAmount = filter_var($data['amount'] ?? null, FILTER_VALIDATE_INT);
        if (($data['reference'] ?? null) !== $reference) $failure = 'reference_mismatch';
        elseif ($providerAmount === false || $providerAmount !== $this->minorUnits((string) $payment->amount)) $failure = 'amount_mismatch';
        elseif (strtoupper((string) ($data['currency'] ?? '')) !== $payment->currency) $failure = 'currency_mismatch';
        elseif (strtolower((string) data_get($data, 'customer.email')) !== strtolower($payment->order->user->email)) $failure = 'customer_mismatch';
        elseif (($data['domain'] ?? null) !== config('services.paystack.mode')) $failure = 'environment_mismatch';

        if ($failure !== null) {
            $payment->forceFill(['status' => 'failed', 'gateway_status' => 'verification_rejected', 'failure_code' => $failure, 'verified_at' => now()])->save();
            $payment->order()->where('status', 'pending')->update(['status' => 'failed']);
            Log::warning('Paystack transaction verification rejected.', ['payment_id' => $payment->id, 'failure_code' => $failure]);
            return false;
        }

        $providerStatus = (string) ($data['status'] ?? 'unknown');
        if ($providerStatus !== 'success') {
            if (in_array($providerStatus, ['failed', 'abandoned'], true)) {
                $payment->forceFill(['status' => 'failed', 'gateway_status' => $providerStatus, 'failure_code' => $providerStatus, 'verified_at' => now()])->save();
                $payment->order()->where('status', 'pending')->update(['status' => 'failed']);
            }
            return false;
        }

        return DB::transaction(function () use ($payment, $providerStatus): bool {
            $locked = Payment::query()->whereKey($payment->id)->lockForUpdate()->with(['order.items.product', 'order.items.price'])->firstOrFail();
            if ($locked->status === 'successful') return true;
            if ($locked->order->status !== 'pending') return false;
            $paidAt = now();
            $locked->forceFill(['status' => 'successful', 'gateway_status' => $providerStatus, 'verified_at' => $paidAt, 'paid_at' => $paidAt])->save();
            $locked->order->forceFill(['status' => 'paid', 'paid_at' => $paidAt])->save();
            foreach ($locked->order->items as $item) {
                $sourceType = 'order'; $sourceId = (string) $locked->order_id; $startsAt = $paidAt; $endsAt = null;
                if ($item->product->product_type === 'subscription') {
                    $interval = $item->price->billing_interval;
                    $count = (int) ($item->price->interval_count ?: 1);
                    if (! in_array($interval, ['day', 'week', 'month', 'year'], true)) throw new RuntimeException('Subscription price interval is invalid.');
                    $endsAt = $paidAt->copy()->add($count, $interval);
                    $subscription = Subscription::query()->firstOrCreate([
                        'user_id' => $locked->user_id, 'product_id' => $item->product_id, 'order_item_id' => $item->id,
                    ], ['status' => 'active', 'starts_at' => $startsAt, 'ends_at' => $endsAt, 'auto_renew' => false]);
                    $sourceType = 'subscription'; $sourceId = (string) $subscription->id;
                }
                foreach (($item->entitlements_snapshot ?? []) as $key => $value) {
                    if ($key === 'ai.credits') {
                        $credits = is_array($value) ? ($value['credits'] ?? null) : null;
                        if (! is_int($credits) || $credits < 1 || $credits > 1_000_000
                            || $item->product->product_type !== 'credit_pack') {
                            throw new RuntimeException('The purchased AI credit pack is not configured correctly.');
                        }
                        $this->aiCredits->grant(
                            $locked->order->user,
                            $credits * (int) $item->quantity,
                            'order-item-'.$item->id,
                            'order_item',
                            (string) $item->id,
                            'Credits added from a verified purchase.',
                        );
                        continue;
                    }
                    UserEntitlement::query()->firstOrCreate([
                        'user_id' => $locked->user_id, 'entitlement_key' => $key, 'source_type' => $sourceType, 'source_id' => $sourceId,
                    ], ['value' => $value, 'starts_at' => $startsAt, 'ends_at' => $endsAt, 'status' => 'active']);
                }
            }
            return true;
        });
    }

    public function receiveWebhook(string $rawPayload, ?string $signature): bool
    {
        if (! $this->gateway->hasValidSignature($rawPayload, $signature)) return false;
        $payload = json_decode($rawPayload, true);
        if (! is_array($payload) || ! is_string($payload['event'] ?? null) || ! is_array($payload['data'] ?? null)) return false;
        $eventType = $payload['event']; $reference = $payload['data']['reference'] ?? null;
        $eventId = (string) ($payload['data']['id'] ?? $reference ?? hash('sha256', $rawPayload));
        $eventId = $eventType.':'.$eventId;
        $event = PaymentWebhookEvent::query()->firstOrCreate(['gateway' => 'paystack', 'event_id' => $eventId], [
            'event_type' => $eventType, 'signature_valid' => true, 'processing_status' => 'received',
            'payload_hash' => hash('sha256', $rawPayload), 'received_at' => now(),
        ]);
        if ($event->processing_status === 'processed' || $event->processing_status === 'ignored') return true;
        if (! is_string($reference)) {
            $event->forceFill(['processing_status' => 'ignored', 'processed_at' => now()])->save();
            return true;
        }

        if ($eventType === 'refund.processed' || $eventType === 'refund.failed') {
            $payment = Payment::query()->where('gateway', 'paystack')->where('gateway_reference', $reference)->first();
            if ($payment === null) {
                $event->forceFill(['processing_status' => 'ignored', 'processed_at' => now()])->save();
                return true;
            }
            if ($eventType === 'refund.processed') {
                if ($payment->refund_status !== 'successful') {
                    $payment->forceFill(['refund_status' => 'successful', 'refunded_at' => $payment->refunded_at ?? now()])->save();
                }
            } else {
                $payment->forceFill(['refund_status' => 'failed'])->save();
            }
            $event->forceFill(['processing_status' => 'processed', 'processed_at' => now()])->save();
            return true;
        }

        if (str_starts_with($eventType, 'charge.dispute.')) {
            $payment = Payment::query()->where('gateway', 'paystack')->where('gateway_reference', $reference)->first();
            if ($payment === null) {
                $event->forceFill(['processing_status' => 'ignored', 'processed_at' => now()])->save();
                return true;
            }
            if ($eventType === 'charge.dispute.create' || $eventType === 'charge.dispute.remind') {
                $this->markDisputed($payment, (string) ($payload['data']['reason'] ?? $eventType));
            } elseif ($eventType === 'charge.dispute.resolve') {
                $resolution = strtolower((string) ($payload['data']['resolution'] ?? ''));
                if ($resolution !== 'merchant-accepted' && $resolution !== 'resolved') {
                    // keep suspended; no auto-restore
                }
            }
            $event->forceFill(['processing_status' => 'processed', 'processed_at' => now()])->save();
            return true;
        }

        if ($eventType !== 'charge.success') {
            $event->forceFill(['processing_status' => 'ignored', 'processed_at' => now()])->save();
            return true;
        }
        try {
            $verified = $this->verifyAndFulfill($reference);
            if (! $verified && Payment::query()->where('gateway', 'paystack')->where('gateway_reference', $reference)->whereIn('status', ['initiated', 'pending'])->exists()) {
                throw new RuntimeException('Paystack transaction is not yet confirmed by the verification API.');
            }
            $event->forceFill(['processing_status' => $verified ? 'processed' : 'ignored', 'processed_at' => now(), 'failure_code' => $verified ? null : 'transaction_not_eligible'])->save();
            return true;
        } catch (\Throwable $exception) {
            $event->forceFill(['processing_status' => 'failed', 'failure_code' => 'verification_unavailable'])->save();
            Log::warning('Paystack webhook processing failed.', ['event_id' => $eventId, 'exception' => $exception::class]);
            throw $exception;
        }
    }

    public function reconcilePending(int $minutes = 10, int $limit = 100): int
    {
        $references = Payment::query()->where('gateway', 'paystack')->where('status', 'pending')
            ->where('created_at', '<=', now()->subMinutes($minutes))->orderBy('id')->limit($limit)->pluck('gateway_reference');
        $verified = 0;
        foreach ($references as $reference) {
            try {
                if ($this->verifyAndFulfill((string) $reference)) $verified++;
            } catch (\Throwable $exception) {
                Log::warning('Pending Paystack payment reconciliation failed.', ['reference' => $reference, 'exception' => $exception::class]);
            }
        }
        return $verified;
    }

    public function refund(Payment $payment, ?int $amountMinor, string $reason, User $actor, ?AccountActivity $activity = null): bool
    {
        $reason = trim($reason);
        if ($reason === '') {
            throw new \InvalidArgumentException('A refund reason is required.');
        }
        $payment->loadMissing(['order.items.product', 'order.items.price', 'order.user']);

        if ($payment->gateway !== 'paystack' || $payment->status !== 'successful') {
            throw new \RuntimeException('Only successful Paystack payments can be refunded.');
        }
        if ($payment->refund_status === 'successful' || $payment->refund_status === 'pending') {
            return $payment->refund_status === 'successful';
        }

        $fullRefund = $amountMinor === null;
        $amountToRefund = $fullRefund ? $this->minorUnits((string) $payment->amount) : (int) $amountMinor;
        $payment->forceFill(['refund_status' => 'pending', 'refund_reason' => $reason])->save();

        try {
            $data = $this->gateway->refund($payment->gateway_reference, $amountToRefund, $reason);
        } catch (\Throwable $exception) {
            $payment->forceFill(['refund_status' => 'failed'])->save();
            \Illuminate\Support\Facades\Log::warning('Paystack refund request failed.', ['payment_id' => $payment->id, 'exception' => $exception::class]);
            throw $exception;
        }

        $refundReference = (string) ($data['reference'] ?? $data['id'] ?? '');
        $status = strtolower((string) ($data['status'] ?? 'pending'));
        $isProcessed = in_array($status, ['processed', 'success', 'successful'], true);

        DB::transaction(function () use ($payment, $amountToRefund, $reason, $refundReference, $isProcessed, $fullRefund, $actor, $activity): void {
            $locked = Payment::query()->whereKey($payment->id)->lockForUpdate()->with(['order.items.product', 'order.items.price'])->firstOrFail();
            $locked->forceFill([
                'refund_status' => $isProcessed ? 'successful' : 'pending',
                'refunded_amount' => ($locked->refunded_amount ?? 0) + ($amountToRefund / 100),
                'refunded_at' => $isProcessed ? now() : $locked->refunded_at,
                'refund_reference' => $refundReference !== '' ? $refundReference : $locked->refund_reference,
                'refund_reason' => $reason,
            ])->save();

            if (! $isProcessed) {
                return;
            }

            // Revoke entitlements granted by this payment.
            foreach ($locked->order->items as $item) {
                foreach (($item->entitlements_snapshot ?? []) as $key => $value) {
                    if ($key === 'ai.credits') {
                        $credits = is_array($value) ? ($value['credits'] ?? null) : null;
                        $total = is_int($credits) ? $credits * (int) $item->quantity : 0;
                        if ($total > 0) {
                            $this->aiCredits->adjust(
                                $locked->order->user,
                                -$total,
                                'refund-order-item-'.$item->id,
                                'Refund for payment '.$locked->gateway_reference,
                                $actor,
                            );
                        }
                        continue;
                    }
                    \App\Models\UserEntitlement::query()
                        ->where('user_id', $locked->user_id)
                        ->where('entitlement_key', $key)
                        ->where('source_type', $item->product->product_type === 'subscription' ? 'subscription' : 'order')
                        ->where('source_id', $item->product->product_type === 'subscription'
                            ? (string) (\App\Models\Subscription::query()->where('order_item_id', $item->id)->value('id'))
                            : (string) $locked->order_id)
                        ->update(['status' => 'revoked', 'ends_at' => now()]);
                }
                if ($item->product->product_type === 'subscription') {
                    \App\Models\Subscription::query()->where('order_item_id', $item->id)->update(['status' => 'cancelled', 'ends_at' => now()]);
                }
            }

            if ($fullRefund) {
                $locked->forceFill(['status' => 'refunded'])->save();
                $locked->order->forceFill(['status' => 'refunded'])->save();
            }

            if ($activity !== null) {
                $activity->audit(
                    request(),
                    'billing.payment_refunded',
                    $actor,
                    Payment::class,
                    $locked->id,
                    ['refund_reference' => $refundReference, 'amount_minor' => $amountToRefund, 'reason' => $reason, 'full' => $fullRefund],
                );
            }
        });

        return $isProcessed;
    }

    public function markDisputed(Payment $payment, string $reason, ?AccountActivity $activity = null, ?User $actor = null): void
    {
        $payment->loadMissing(['order.user']);
        $payment->forceFill([
            'dispute_status' => 'open',
            'disputed_at' => now(),
            'dispute_reason' => trim($reason),
        ])->save();
        $payment->order?->forceFill(['status' => 'disputed'])->save();

        // Suspend access granted by this payment.
        \App\Models\UserEntitlement::query()
            ->where('user_id', $payment->user_id)
            ->where('source_id', (string) $payment->order_id)
            ->update(['status' => 'suspended', 'ends_at' => now()]);

        if ($activity !== null && $actor !== null) {
            $activity->audit(
                request(),
                'billing.payment_disputed',
                $actor,
                Payment::class,
                $payment->id,
                ['reason' => trim($reason)],
            );
        }
    }

    private function priceIsAvailable(ProductPrice $price): bool
    {
        return $price->is_active && $price->effective_from?->lte(now())
            && ($price->effective_until === null || $price->effective_until->gt(now()));
    }

    private function minorUnits(string $amount): int
    {
        [$whole, $fraction] = array_pad(explode('.', $amount, 2), 2, '');
        return ((int) $whole * 100) + (int) str_pad(substr($fraction, 0, 2), 2, '0');
    }
}
