@extends('layouts.admin')

@section('title', 'Plan catalog')

@section('content')
    <div class="page-heading admin-heading"><div><h1>Plan catalog</h1><p>Prepare offers safely. Draft plans stay hidden from learners until published.</p></div></div>
    @if(session('success'))<div class="practice-availability" role="status">{{ session('success') }}</div>@endif
    @if($errors->any())<div class="form-error" role="alert">{{ $errors->first() }}</div>@endif

    <section class="panel admin-panel">
        <div class="panel-heading"><div><h2>Create a draft plan</h2><p>Use only approved plan names and benefits. A draft is never available for checkout.</p></div></div>
        <form class="admin-form" method="POST" action="{{ route('admin.billing.products.store') }}">@csrf
            <div class="admin-form-row"><label>Plan code<input name="code" maxlength="80" pattern="[A-Za-z0-9_-]+" value="{{ old('code') }}" placeholder="waec-subject-pack" required></label><label>Display name<input name="name" maxlength="180" value="{{ old('name') }}" placeholder="WAEC Subject Pack" required></label></div>
            <label>Plan type<select name="product_type" required>@foreach(['subscription'=>'Subscription','exam_package'=>'Exam package','credit_pack'=>'Credit pack','school_plan'=>'School plan','one_time_access'=>'One-time access'] as $value => $label)<option value="{{ $value }}" @selected(old('product_type') === $value)>{{ $label }}</option>@endforeach</select></label>
            <label>Description<textarea name="description" rows="3" maxlength="5000">{{ old('description') }}</textarea></label>
            <button class="primary-button" type="submit">Create draft plan</button>
        </form>
    </section>

    <section class="admin-source-grid" style="margin-top:1.25rem">
        @forelse($products as $product)
            <article class="panel admin-source-card">
                <div class="admin-source-heading"><div><h2>{{ $product->name }}</h2><p>{{ $product->code }} · {{ str($product->product_type)->replace('_', ' ')->title() }}</p></div><span class="content-status content-status-{{ $product->status === 'active' ? 'published' : 'pending_review' }}">{{ ucfirst($product->status) }}</span></div>
                <details class="admin-review-details"><summary>Edit plan details</summary><form method="POST" action="{{ route('admin.billing.products.update', $product) }}" class="admin-source-review">@csrf @method('PUT')<label>Display name<input name="name" required maxlength="180" value="{{ $product->name }}"></label><label>Description<textarea name="description" rows="3" maxlength="5000">{{ $product->description }}</textarea></label><button class="admin-outline-button" type="submit">Save details</button></form></details>
                <div class="admin-rights-list"><strong>Feature entitlements</strong>@forelse($product->entitlements as $entitlement)<span>{{ $entitlement->entitlement_key }}@if($entitlement->value) · {{ json_encode($entitlement->value) }}@endif</span>@empty<span>No features configured</span>@endforelse</div>
                <div class="admin-rights-list"><strong>Prices</strong>@forelse($product->prices as $price)<span>{{ strtoupper($price->currency) }} {{ number_format((float) $price->amount, 2) }}@if($price->billing_interval) / {{ $price->interval_count ?: 1 }} {{ $price->billing_interval }}@endif · {{ $price->is_active ? 'Active' : 'Inactive' }} · from {{ $price->effective_from->format('M j, Y') }}</span>
                    @if($price->is_active)
                        <details class="admin-review-details"><summary>Edit price</summary><form method="POST" action="{{ route('admin.billing.products.prices.update', [$product, $price]) }}" class="admin-source-review">@csrf @method('PUT')
                            <label>Amount ({{ strtoupper($price->currency) }})<input type="number" name="amount" min="0.01" max="100000000" step="0.01" value="{{ old('amount', $price->amount) }}" required></label>
                            @if($product->product_type === 'subscription')
                                <div class="admin-form-row"><label>Billing period<select name="billing_interval" required>@foreach(['day'=>'Day','week'=>'Week','month'=>'Month','year'=>'Year'] as $value => $label)<option value="{{ $value }}" @selected(old('billing_interval', $price->billing_interval) === $value)>{{ $label }}</option>@endforeach</select></label><label>Every<input type="number" name="interval_count" min="1" max="99" value="{{ old('interval_count', $price->interval_count ?: 1) }}"></label></div>
                            @else<input type="hidden" name="billing_interval" value="">@endif
                            <button class="admin-outline-button" type="submit">Save price</button>
                        </form></details>
                    @endif
                @empty<span>No prices configured</span>@endforelse</div>

                <details class="admin-review-details"><summary>Add or update a feature entitlement</summary>
                    <p>Use a stable key such as <code>mock_exams</code> or <code>questions.subject_access</code>. Values are optional JSON objects for limits or scope.@if($product->product_type === 'credit_pack') For AI credits, use <code>ai.credits</code> with a value such as <code>{"credits": 100}</code>.@endif</p>
                    <form method="POST" action="{{ route('admin.billing.products.entitlements.store', $product) }}" class="admin-source-review">@csrf
                        <label>Entitlement key<input name="entitlement_key" required maxlength="100" pattern="[A-Za-z][A-Za-z0-9._]*" placeholder="mock_exams"></label>
                        <label>Value object (optional)<textarea name="value_json" rows="2" maxlength="2000" placeholder='{"daily_limit": 20}'></textarea></label>
                        <button class="admin-outline-button" type="submit">Save feature</button>
                    </form>
                </details>
                <details class="admin-review-details"><summary>Add a price</summary>
                    <p>Prices use NGN. A newly added price is active immediately, but stays hidden while its plan is a draft.</p>
                    <form method="POST" action="{{ route('admin.billing.products.prices.store', $product) }}" class="admin-source-review">@csrf
                        <label>Amount (NGN)<input type="number" name="amount" min="0.01" max="100000000" step="0.01" value="{{ old('amount') }}" required></label>
                        @if($product->product_type === 'subscription')<div class="admin-form-row"><label>Billing period<select name="billing_interval" required>@foreach(['day'=>'Day','week'=>'Week','month'=>'Month','year'=>'Year'] as $value => $label)<option value="{{ $value }}">{{ $label }}</option>@endforeach</select></label><label>Every<input type="number" name="interval_count" min="1" max="99" value="1"></label></div>@else<input type="hidden" name="billing_interval" value="">@endif
                        <button class="admin-outline-button" type="submit">Add price</button>
                    </form>
                </details>
                <div class="admin-form-actions">
                    @if($product->status === 'active')
                        <form method="POST" action="{{ route('admin.billing.products.pause', $product) }}">@csrf<button class="admin-outline-button" type="submit">Pause sales</button></form>
                    @else
                        <form method="POST" action="{{ route('admin.billing.products.publish', $product) }}">@csrf<button class="primary-button" type="submit">Publish plan</button></form>
                    @endif
                </div>
                <p class="practice-rights-note">Plan benefit changes affect future purchases. Existing verified entitlements keep their purchase-time terms.</p>
            </article>
        @empty
            <div class="panel admin-empty"><strong>No plans in the catalog</strong><span>Create a draft when the included features and price are approved.</span></div>
        @endforelse
    </section>
    <div class="admin-pagination">{{ $products->links() }}</div>
@endsection
