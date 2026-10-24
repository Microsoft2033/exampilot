@extends('layouts.admin')

@section('title', 'Fund user from a plan')

@section('content')
    <div class="page-heading admin-heading">
        <div><h1>Fund a user from a plan</h1><p>Grant a learner the access or AI credits included in a published plan.</p></div>
        <div class="admin-heading-actions"><a class="admin-outline-button" href="{{ route('admin.billing.catalog') }}">Plan catalog</a></div>
    </div>

    @if(session('success'))<div class="practice-availability" role="status">{{ session('success') }}</div>@endif
    @if($errors->any())<div class="form-error" role="alert">{{ $errors->first() }}</div>@endif

    <section class="panel admin-panel">
        <div class="panel-heading"><div><h2>Grant plan benefits</h2><p>Only published plans with a currently active NGN price are available.</p></div></div>
        @if($prices->isEmpty())
            <div class="admin-empty"><strong>No plans are ready to grant</strong><span>Publish a plan with active pricing and at least one entitlement in the plan catalog first.</span></div>
        @else
            <form class="admin-form" method="POST" action="{{ route('admin.billing.grants.store') }}">
                @csrf
                <input type="hidden" name="operation_id" value="{{ old('operation_id', (string) \Illuminate\Support\Str::uuid()) }}">
                <label for="grant-user-email">Learner email
                    <input id="grant-user-email" type="email" name="user_email" value="{{ old('user_email') }}" maxlength="180" autocomplete="email" required>
                    @error('user_email')<span class="form-error">{{ $message }}</span>@enderror
                </label>
                <label for="grant-plan">Published plan and price
                    <select id="grant-plan" name="price_id" required>
                        <option value="">Choose a plan</option>
                        @foreach($prices as $price)
                            <option value="{{ $price->id }}" @selected((string) old('price_id') === (string) $price->id)>
                                {{ $price->product->name }} — {{ strtoupper($price->currency) }} {{ number_format((float) $price->amount, 2) }}@if($price->billing_interval) / {{ $price->interval_count ?: 1 }} {{ $price->billing_interval }}@endif
                            </option>
                        @endforeach
                    </select>
                    @error('price_id')<span class="form-error">{{ $message }}</span>@enderror
                </label>
                <label for="grant-reason">Reason for grant
                    <textarea id="grant-reason" name="reason" rows="3" minlength="10" maxlength="220" required>{{ old('reason') }}</textarea>
                    <span>Recorded in the audit log for accountability.</span>
                    @error('reason')<span class="form-error">{{ $message }}</span>@enderror
                </label>
                <p class="admin-bulk-note">The selected plan’s feature entitlements will be added to the learner. AI credit packs are added to the AI credit ledger. Subscription access expires according to its billing period; other plan access has no scheduled expiry.</p>
                <button class="primary-button" type="submit" @disabled($prices->isEmpty())>Grant plan to learner</button>
            </form>
        @endif
    </section>
@endsection
