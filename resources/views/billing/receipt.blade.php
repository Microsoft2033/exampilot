@extends('layouts.workspace')

@section('title', 'Payment receipt')

@section('content')
    <section class="panel admin-panel billing-receipt">
        <div class="billing-receipt-actions"><a class="admin-outline-button" href="{{ route('billing.entitlements') }}">Back to subscriptions</a><button class="primary-button" type="button" onclick="window.print()">Print receipt</button></div>
        <header class="billing-receipt-header"><img src="{{ asset('images/exampilot-logo.png') }}" alt="ExamPilot"><div><h1>Payment receipt</h1><p>Payment confirmed</p></div></header>
        <div class="billing-receipt-meta"><div><span>Receipt reference</span><strong>{{ $payment->gateway_reference }}</strong></div><div><span>Order</span><strong>{{ $payment->order?->public_id }}</strong></div><div><span>Paid on</span><strong>{{ ($payment->paid_at ?? $payment->order?->paid_at ?? $payment->created_at)->timezone(config('app.timezone'))->format('M j, Y g:i A') }}</strong></div></div>
        <div class="billing-receipt-meta"><div><span>Paid by</span><strong>{{ auth()->user()->name }}</strong></div><div><span>Email</span><strong>{{ auth()->user()->email }}</strong></div><div><span>Payment provider</span><strong>{{ ucfirst($payment->gateway) }}</strong></div></div>
        <div class="billing-receipt-items"><div class="billing-receipt-row billing-receipt-table-head"><span>Item</span><span>Quantity</span><span>Amount</span></div>
            @foreach($payment->order?->items ?? [] as $item)
                <div class="billing-receipt-row"><span>{{ $item->product_name_snapshot }}</span><span>{{ $item->quantity }}</span><span>{{ strtoupper($payment->currency) }} {{ number_format((float) $item->line_total, 2) }}</span></div>
            @endforeach
            <div class="billing-receipt-total"><span>Total paid</span><strong>{{ strtoupper($payment->currency) }} {{ number_format((float) $payment->amount, 2) }}</strong></div>
        </div>
        <p class="practice-rights-note">This receipt confirms a payment recorded by ExamPilot. Contact support if you need help with this transaction.</p>
    </section>
    <style>
        .billing-receipt{max-width:850px;margin:0 auto}.billing-receipt-actions{display:flex;justify-content:space-between;gap:1rem;margin-bottom:2rem}.billing-receipt-header{display:flex;align-items:center;gap:1rem;padding-bottom:1.5rem;border-bottom:1px solid #dce5f0}.billing-receipt-header img{width:64px;height:64px;object-fit:contain}.billing-receipt-header h1{margin:0}.billing-receipt-header p{margin:.35rem 0 0;color:#16845b}.billing-receipt-meta{display:grid;grid-template-columns:repeat(3,minmax(0,1fr));gap:1.25rem;padding:1.5rem 0;border-bottom:1px solid #e5ebf3}.billing-receipt-meta div{display:grid;gap:.3rem;min-width:0}.billing-receipt-meta span{color:#617187;font-size:.85rem}.billing-receipt-meta strong{overflow-wrap:anywhere}.billing-receipt-row{display:grid;grid-template-columns:minmax(0,1fr) 100px 160px;gap:1rem;padding:1rem 0;border-bottom:1px solid #e5ebf3}.billing-receipt-row span:last-child{text-align:right}.billing-receipt-total{display:flex;justify-content:space-between;gap:1rem;padding:1.25rem 0;font-size:1.1rem}.billing-receipt-table-head{font-weight:700}.billing-receipt .practice-rights-note{margin-top:2rem}
        @media(max-width:600px){.billing-receipt-meta{grid-template-columns:1fr 1fr}.billing-receipt-row{grid-template-columns:minmax(0,1fr) 55px 115px;gap:.5rem;font-size:.9rem}}
        @media print{body{background:white!important}.workspace-sidebar,.workspace-topbar,.billing-receipt-actions,.practice-rights-note{display:none!important}.workspace-main,.workspace-content{padding:0!important;margin:0!important}.billing-receipt{max-width:none;border:0!important;box-shadow:none!important;padding:0!important}.billing-receipt-header img{width:56px;height:56px}}
    </style>
@endsection
