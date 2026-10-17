@extends('layouts.workspace')

@section('title', 'Subscriptions and access')

@section('content')
    <div class="page-heading"><div><span class="eyebrow">Your account</span><h1>Subscriptions and access</h1><p>Review the access currently active on your ExamPilot account.</p></div></div>
    <section class="panel admin-panel">
        <div class="panel-heading"><div><h2>Active entitlements</h2><p>Access is checked by ExamPilot's server and expires according to its recorded dates.</p></div></div>
        @forelse($entitlements as $entitlement)
            <article class="practice-search-result"><div class="practice-search-meta"><strong>{{ str($entitlement->entitlement_key)->replace('.', ' · ')->replace('_', ' ')->title() }}</strong><span>{{ ucfirst($entitlement->source_type) }}</span></div><p>@if($entitlement->ends_at)Available until {{ $entitlement->ends_at->timezone(config('app.timezone'))->format('M j, Y g:i A') }} ({{ config('app.timezone') }}).@else Available with no scheduled expiry.@endif</p></article>
        @empty
            <div class="admin-empty"><strong>No paid access is attached to this account</strong><span>Your available core learning features remain accessible. Paid plans and checkout will appear here after pricing and payment verification are configured.</span></div>
        @endforelse
    </section>
    @if($products->isNotEmpty())
        <section class="panel admin-panel" style="margin-top:1.25rem"><div class="panel-heading"><div><h2>Available plans and packages</h2><p>Prices are set by ExamPilot and confirmed by the payment provider before access is granted.</p></div></div>
            @foreach($products as $product)
                @foreach($product->prices as $price)
                    <article class="practice-search-result"><div class="practice-search-meta"><strong>{{ $product->name }}</strong><span>{{ strtoupper($price->currency) }} {{ number_format((float) $price->amount, 2) }}@if($price->billing_interval) / {{ $price->interval_count ?: 1 }} {{ $price->billing_interval }}@endif</span></div><p>{{ $product->description }}</p><form method="POST" action="{{ route('billing.checkout') }}">@csrf<input type="hidden" name="price_id" value="{{ $price->id }}"><input type="hidden" name="idempotency_key" value="{{ $checkoutKeys[$product->id] }}"><button class="primary-button" type="submit">Continue to secure checkout</button></form></article>
                @endforeach
            @endforeach
        </section>
    @endif
    <p class="practice-rights-note">Payments are verified server-side. A successful browser redirect alone does not grant access.</p>
@endsection
