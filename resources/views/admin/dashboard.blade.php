@extends('layouts.admin')

@section('title', 'Admin dashboard')

@section('content')
    <div class="page-heading dashboard-heading">
        <div><h1>Admin dashboard</h1><p>Manage ExamPilot content and platform tools.</p></div>
        <span class="today-chip">{{ now()->format('D, j M') }}</span>
    </div>

    <section class="stat-grid" aria-label="Platform overview">
        <article class="stat-card"><span class="stat-icon blue">U</span><div><span>Accounts</span><strong>{{ number_format($userCount) }}</strong><small>Registered users</small></div></article>
        <article class="stat-card"><span class="stat-icon green">Q</span><div><span>Questions</span><strong>{{ number_format($questionCount) }}</strong><small>{{ number_format($reviewQuestionCount) }} drafts or in review</small></div></article>
        <article class="stat-card"><span class="stat-icon orange">R</span><div><span>Open reports</span><strong>{{ number_format($openReportCount) }}</strong><small>Question reports to review</small></div></article>
        <article class="stat-card"><span class="stat-icon purple">AI</span><div><span>OCR activity</span><strong>{{ number_format($recentOcrUsage) }}</strong><small>Requests in the last 7 days</small></div></article>
        @can('billing.catalog.manage')
            <article class="stat-card"><span class="stat-icon blue">$</span><div><span>Payments</span><strong>{{ number_format($recentPaidPayments) }}</strong><small>Paid in the last 30 days</small></div></article>
            <article class="stat-card"><span class="stat-icon orange">…</span><div><span>Needs attention</span><strong>{{ number_format($pendingPayments) }}</strong><small>{{ number_format($failedPayments) }} failed in the last 7 days</small></div></article>
        @endcan
    </section>

    <section class="dashboard-bottom admin-dashboard-links">
        <article class="dashboard-panel">
            <div class="panel-heading"><div><h2>Administration tools</h2><p>Open a tool you have permission to use.</p></div></div>
            <div class="admin-tool-links">
                @can('content.questions.access')<a href="{{ route('admin.content.questions.index') }}"><strong>Question management</strong><span>Create, review, and publish question content.</span></a>@endcan
                @can('content.questions.access')<a href="{{ route('admin.content.questions.quality') }}"><strong>Question quality</strong><span>Find duplicate fingerprints and incomplete metadata.</span></a>@endcan
                @can('content.questions.access')<a href="{{ route('admin.content.questions.bulk') }}"><strong>Question CSV tools</strong><span>Preview draft imports and export rights-cleared published content.</span></a>@endcan
                @can('content.sources.access')<a href="{{ route('admin.content.sources.index') }}"><strong>Content sources</strong><span>Manage sources and rights records. {{ $sourceReviewCount }} awaiting review.</span></a>@endcan
                @can('content.questions.review')<a href="{{ route('admin.content.reports.index') }}"><strong>Question reports</strong><span>Review reports submitted by learners.</span></a>@endcan
                @can('billing.catalog.manage')<a href="{{ route('admin.billing.catalog') }}"><strong>Plan catalog</strong><span>Manage products, prices, and entitlements. {{ number_format($pendingPayments) }} payments are pending.</span></a>@endcan
                @can('ai.usage.view')<a href="{{ route('admin.ai-usage.ocr') }}"><strong>AI usage</strong><span>Review OCR requests, usage, and estimated cost.</span></a>@endcan
                @can('ai.credits.adjust')<a href="{{ route('admin.ai-credits.index') }}"><strong>AI credit adjustments</strong><span>Record a reasoned, auditable credit correction.</span></a>@endcan
                @can('audit.logs.view')<a href="{{ route('admin.audit-logs.index') }}"><strong>Audit logs</strong><span>Review and export recorded account and administration events.</span></a>@endcan
                @can('platform.alerts.view')<a href="{{ route('admin.alerts.index') }}"><strong>Platform alerts</strong><span>Review sign-in, import, payment, and OCR spend signals.</span></a>@endcan
            </div>
        </article>
    </section>
@endsection
