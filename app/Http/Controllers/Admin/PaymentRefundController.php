<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Payment;
use App\Services\Billing\PaymentService;
use App\Support\AccountActivity;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

class PaymentRefundController extends Controller
{
    public function store(Request $request, Payment $payment, PaymentService $payments, AccountActivity $activity): RedirectResponse
    {
        $data = $request->validate([
            'reason' => ['required', 'string', 'min:10', 'max:500'],
            'amount' => ['nullable', 'numeric', 'min:0.01'],
        ]);

        $amountMinor = null;
        if (isset($data['amount'])) {
            $amountMinor = (int) round(((float) $data['amount']) * 100);
        }

        try {
            $processed = $payments->refund($payment, $amountMinor, $data['reason'], $request->user(), $activity);
        } catch (\Throwable $exception) {
            report($exception);
            return back()->withErrors(['refund' => 'The refund could not be processed: '.$exception->getMessage()]);
        }

        return back()->with('success', $processed
            ? 'Refund processed successfully.'
            : 'Refund request submitted to Paystack and is pending confirmation.');
    }

    public function dispute(Request $request, Payment $payment, PaymentService $payments, AccountActivity $activity): RedirectResponse
    {
        $data = $request->validate([
            'reason' => ['required', 'string', 'min:10', 'max:500'],
        ]);

        try {
            $payments->markDisputed($payment, $data['reason'], $activity, $request->user());
        } catch (\Throwable $exception) {
            report($exception);
            return back()->withErrors(['dispute' => 'The dispute could not be recorded: '.$exception->getMessage()]);
        }

        return back()->with('success', 'Dispute recorded and access suspended.');
    }
}