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
    <p class="practice-rights-note">ExamPilot has not enabled paid checkout. This page does not initiate or confirm payments.</p>
@endsection
