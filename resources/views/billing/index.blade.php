@extends('layouts.workspace')

@section('title', 'Subscriptions and access')

@section('content')
    <div class="page-heading"><div><h1>Subscriptions and access</h1><p>See what your account can use, compare available plans, and review payments.</p></div></div>
    @if(session('success'))<div class="practice-availability" role="status">{{ session('success') }}</div>@endif
    @if(session('status'))<div class="practice-availability" role="status">{{ session('status') }}</div>@endif
    @if($errors->any())<div class="form-error" role="alert">{{ $errors->first() }}</div>@endif

    <section class="panel admin-panel">
        <div class="panel-heading"><div><h2>Active access</h2><p>These features are available to your account now.</p></div></div>
        @forelse($entitlements as $entitlement)
            <article class="practice-search-result"><div class="practice-search-meta"><strong>{{ str($entitlement->entitlement_key)->replace('.', ' · ')->replace('_', ' ')->title() }}</strong><span>Active</span></div><p>@if($entitlement->ends_at)Available until {{ $entitlement->ends_at->timezone(config('app.timezone'))->format('M j, Y g:i A') }} ({{ config('app.timezone') }}).@else Available with no scheduled expiry.@endif</p></article>
        @empty
            <div class="admin-empty"><strong>No paid access is active</strong><span>Your account can still use features currently offered without a paid plan.</span></div>
        @endforelse
    </section>

    <section class="panel admin-panel" style="margin-top:1.25rem">
        <div class="panel-heading"><div><h2>Plans and packages</h2><p>Study Passes and AI credit packs are one-time purchases; Study Pass access does not renew automatically. Checkout is available only for plans with an active, configured price. Access is granted after server-side payment verification.</p></div></div>
        @forelse($products as $product)
            <article class="practice-search-result">
                <div class="practice-search-meta"><strong>{{ $product->name }}</strong><span>{{ ucfirst($product->product_type) }}</span></div>
                @if($product->description)<p>{{ $product->description }}</p>@endif
                <div class="practice-question-heading"><span>Includes</span></div>
                <ul class="external-question-options">@foreach($product->entitlements as $entitlement)<li>{{ str($entitlement->entitlement_key)->replace('.', ' · ')->replace('_', ' ')->title() }}@if(is_array($entitlement->value) && count($entitlement->value)) <span>({{ collect($entitlement->value)->map(fn ($value, $key) => str($key)->replace('_', ' ').' '.(is_scalar($value) ? $value : json_encode($value)))->join(', ') }})</span>@endif</li>@endforeach</ul>
                @foreach($product->prices as $price)
                    <div class="practice-search-meta"><strong>{{ strtoupper($price->currency) }} {{ number_format((float) $price->amount, 2) }}@if($price->billing_interval) / {{ $price->interval_count ?: 1 }} {{ $price->billing_interval }}@endif</strong></div>
                    <form method="POST" action="{{ route('billing.checkout') }}">@csrf<input type="hidden" name="price_id" value="{{ $price->id }}"><input type="hidden" name="idempotency_key" value="{{ $checkoutKeys[$price->id] }}"><button class="primary-button" type="submit">Continue to secure checkout</button></form>
                @endforeach
            </article>
        @empty
            <div class="admin-empty"><strong>No plans are available yet</strong><span>Plans will appear here when ExamPilot publishes confirmed pricing and feature access.</span></div>
        @endforelse
    </section>

    <section class="panel admin-panel" style="margin-top:1.25rem">
        <div class="panel-heading"><div><h2>Payment history</h2><p>Your checkout attempts and confirmed payments.</p></div></div>
        @forelse($payments as $payment)
            <article class="practice-search-result">
                <div class="practice-search-meta"><strong>{{ $payment->order?->items->pluck('product_name_snapshot')->filter()->unique()->join(', ') ?: 'ExamPilot purchase' }}</strong><span>{{ str($payment->status)->replace('_', ' ')->title() }}</span></div>
                <p>{{ strtoupper($payment->currency) }} {{ number_format((float) $payment->amount, 2) }} · {{ $payment->created_at->timezone(config('app.timezone'))->format('M j, Y g:i A') }} · Ref {{ $payment->gateway_reference }}</p>
                @if($payment->status === 'successful')<a class="admin-outline-button" href="{{ route('billing.payments.receipt', $payment) }}">View or print receipt</a>@elseif($payment->status === 'pending')<span>Payment confirmation is pending.</span><form method="POST" action="{{ route('billing.payments.verify', $payment) }}">@csrf<button class="admin-outline-button" type="submit">Check payment status</button></form>@elseif($payment->status === 'failed')<span>This payment was not completed.</span>@endif
            </article>
        @empty
            <div class="admin-empty"><strong>No payments yet</strong><span>Completed purchases will appear here.</span></div>
        @endforelse
        <div class="admin-pagination">{{ $payments->links() }}</div>
    </section>
    <p class="practice-rights-note">A successful checkout redirect does not grant access. ExamPilot activates a plan only after verifying payment with the payment provider.</p>
@endsection
