<?php

namespace App\Http\Controllers;

use App\Models\Payment;
use App\Models\Product;
use App\Models\ProductPrice;
use App\Services\Billing\EntitlementService;
use App\Services\Billing\PaymentService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class BillingController
{
    public function index(Request $request, EntitlementService $entitlements): View
    {
        $products = Product::query()->where('status', 'active')->with(['entitlements', 'prices' => fn ($query) => $query->where('is_active', true)
            ->where('currency', 'NGN')->where('effective_from', '<=', now())
            ->where(fn ($q) => $q->whereNull('effective_until')->orWhere('effective_until', '>', now()))])->orderBy('name')->get()
            ->filter(fn ($product) => $product->prices->isNotEmpty() && $product->entitlements->isNotEmpty());
        $checkoutKeys = $products
            ->flatMap(fn ($product) => $product->prices)
            ->mapWithKeys(fn ($price) => [$price->id => (string) Str::uuid()]);
        $payments = Payment::query()->where('user_id', $request->user()->id)
            ->with(['order.items'])->latest('id')->paginate(10);

        return view('billing.index', [
            'entitlements' => $entitlements->activeFor($request->user()),
            'products' => $products,
            'checkoutKeys' => $checkoutKeys,
            'payments' => $payments,
        ]);
    }

    public function receipt(Request $request, Payment $payment): View|RedirectResponse
    {
        abort_unless((int) $payment->user_id === (int) $request->user()->id, 404);
        if ($payment->status !== 'successful') {
            return redirect()->route('billing.entitlements')->with('status', 'A receipt is available after payment is confirmed.');
        }

        $payment->load(['order.items']);

        return view('billing.receipt', compact('payment'));
    }

    public function checkout(Request $request, PaymentService $payments): RedirectResponse
    {
        $data = $request->validate(['price_id' => ['required', 'integer', 'exists:prices,id'], 'idempotency_key' => ['required', 'uuid']]);
        try {
            $url = $payments->checkout($request->user(), ProductPrice::query()->findOrFail($data['price_id']), $data['idempotency_key']);
        } catch (ValidationException $exception) {
            return back()->withErrors($exception->errors());
        }

        if (parse_url($url, PHP_URL_SCHEME) !== 'https'
            || parse_url($url, PHP_URL_HOST) !== 'checkout.paystack.com') {
            return redirect()->route('billing.entitlements')->withErrors([
                'payment' => 'Checkout returned an invalid destination. Please try again.',
            ]);
        }

        return redirect()->away($url);
    }

    public function callback(Request $request, PaymentService $payments): RedirectResponse
    {
        $data = $request->validate(['reference' => ['required', 'string', 'max:180']]);
        $payment = Payment::query()->where('gateway', 'paystack')->where('gateway_reference', $data['reference'])->firstOrFail();
        abort_unless((int) $payment->user_id === (int) $request->user()->id, 404);
        try {
            $paid = $payments->verifyAndFulfill($payment->gateway_reference);
        } catch (\Throwable) {
            return redirect()->route('billing.entitlements')->withErrors(['payment' => 'We could not confirm the transaction yet. Your access will update after Paystack verification.']);
        }
        return redirect()->route('billing.entitlements')->with($paid ? 'success' : 'status', $paid
            ? 'Payment verified. Your access has been updated.'
            : 'Payment is not confirmed yet. You can return to this page later to check again.');
    }

    public function verifyPayment(Request $request, Payment $payment, PaymentService $payments): RedirectResponse
    {
        abort_unless((int) $payment->user_id === (int) $request->user()->id, 404);
        if ($payment->gateway !== 'paystack' || $payment->status !== 'pending') {
            return redirect()->route('billing.entitlements')->with('status', 'This payment is no longer waiting for confirmation.');
        }

        try {
            $paid = $payments->verifyAndFulfill($payment->gateway_reference);
        } catch (\Throwable $exception) {
            report($exception);
            return redirect()->route('billing.entitlements')->withErrors(['payment' => 'Paystack could not confirm the payment right now. You can check again shortly.']);
        }

        return redirect()->route('billing.entitlements')->with($paid ? 'success' : 'status', $paid
            ? 'Payment verified. Your access has been updated.'
            : 'Paystack has not confirmed this payment yet. You can check again later.');
    }

    public function webhook(Request $request, PaymentService $payments)
    {
        try {
            if (! $payments->receiveWebhook($request->getContent(), $request->header('x-paystack-signature'))) {
                return response()->json(['message' => 'Invalid webhook signature or payload.'], 401);
            }
        } catch (\Throwable) {
            return response()->json(['message' => 'Webhook processing failed.'], 503);
        }
        return response()->json(['received' => true]);
    }
}
