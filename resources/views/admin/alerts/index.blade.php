@extends('layouts.admin')

@section('title', 'Platform alerts')

@section('content')
    <div class="page-heading admin-heading">
        <div><h1>Platform alerts</h1><p>Operational signals for sign-in abuse, content imports, payment webhooks, and OCR spend.</p></div>
    </div>

    @if ($alerts === [])
        <div class="auth-notice" role="status">No configured alert thresholds are currently exceeded.</div>
    @else
        <section class="admin-alert-list" aria-label="Active platform alerts">
            @foreach ($alerts as $alert)
                <article class="admin-alert admin-alert-{{ $alert['severity'] }}">
                    <div><span>{{ strtoupper($alert['severity']) }} alert</span><h2>{{ $alert['title'] }}</h2><p>{{ $alert['detail'] }}</p></div>
                    <a class="admin-outline-button" href="{{ $alert['url'] }}">{{ $alert['action'] }}</a>
                </article>
            @endforeach
        </section>
    @endif

    <section class="stat-grid admin-alert-metrics" aria-label="Current operational signals">
        <article class="stat-card"><span class="stat-icon orange">!</span><div><span>Failed sign-ins</span><strong>{{ number_format($failedLogins) }}</strong><small>Last {{ $loginWindow }} minutes</small></div></article>
        <article class="stat-card"><span class="stat-icon orange">CSV</span><div><span>Invalid import previews</span><strong>{{ number_format($failedImportPreviews) }}</strong><small>Last {{ $importWindow }} hours</small></div></article>
        <article class="stat-card"><span class="stat-icon orange">PAY</span><div><span>Failed webhooks</span><strong>{{ number_format($failedWebhooks) }}</strong><small>Last {{ $webhookWindow }} hours</small></div></article>
        <article class="stat-card"><span class="stat-icon purple">$</span><div><span>OCR spend today</span><strong>${{ number_format($todayOcrSpend, 4) }}</strong><small>Previous daily average: ${{ number_format($priorDailyAverage, 4) }}</small></div></article>
    </section>

    <section class="panel admin-panel admin-alert-help">
        <div class="panel-heading"><div><h2>Alert rules</h2><p>Thresholds are configured in <code>config/admin_alerts.php</code> and can be overridden with environment values.</p></div></div>
        <ul>
            <li>Failed sign-ins and invalid CSV preview events use rolling time windows and count thresholds.</li>
            <li>Webhook alerts count processing failures; the review page shows failed event types and safe error codes, never payloads.</li>
            <li>OCR spend compares today's token-based estimate against the previous seven-day daily average, with a minimum spend floor.</li>
        </ul>
    </section>
@endsection
