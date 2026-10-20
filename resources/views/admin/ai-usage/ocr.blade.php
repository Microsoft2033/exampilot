@extends('layouts.admin')

@section('title', 'AI OCR usage')

@section('content')
    <div class="page-heading admin-heading">
        <div><h1>AI OCR usage</h1><p>Monitor {{ $providerName }} image-reading fallback requests and token usage.</p></div>
        <form class="admin-filter" method="GET" action="{{ route('admin.ai-usage.ocr') }}">
            <label for="usage-days">Reporting period</label>
            <select id="usage-days" name="days">
                @foreach ([7 => 'Last 7 days', 30 => 'Last 30 days', 90 => 'Last 90 days'] as $value => $label)
                    <option value="{{ $value }}" @selected($days === $value)>{{ $label }}</option>
                @endforeach
            </select>
            <button class="admin-outline-button" type="submit">Apply</button>
        </form>
    </div>

    <section class="panel admin-panel admin-ocr-cap" aria-labelledby="ocr-cap-heading">
        <div class="admin-ocr-cap-heading">
            <div><h2 id="ocr-cap-heading">Today’s service limit</h2><p>{{ number_format($globalUsage) }} of {{ number_format($globalLimit) }} {{ $providerName }} image reading attempts used</p></div>
            <strong>{{ $globalUsagePercent }}%</strong>
        </div>
        <progress max="{{ max(1, $globalLimit) }}" value="{{ min($globalUsage, max(1, $globalLimit)) }}" aria-label="Today's {{ $providerName }} image reading limit usage"></progress>
        <small>Attempts include failed provider requests because they may still incur usage.</small>
    </section>

    <section class="stat-grid admin-ocr-metrics" aria-label="AI OCR usage totals">
        <article class="stat-card"><span class="stat-icon blue" aria-hidden="true">AI</span><div><span>Attempts today</span><strong>{{ number_format((int) ($todayTotals->attempts ?? 0)) }}</strong><small>{{ number_format((int) ($todayTotals->successes ?? 0)) }} successful</small></div></article>
        <article class="stat-card"><span class="stat-icon green" aria-hidden="true">✓</span><div><span>Successful in period</span><strong>{{ number_format((int) ($periodTotals->successes ?? 0)) }}</strong><small>Last {{ $days }} days</small></div></article>
        <article class="stat-card"><span class="stat-icon orange" aria-hidden="true">!</span><div><span>Failed in period</span><strong>{{ number_format((int) ($periodTotals->failures ?? 0)) }}</strong><small>Last {{ $days }} days</small></div></article>
        <article class="stat-card"><span class="stat-icon purple" aria-hidden="true">#</span><div><span>Tokens in period</span><strong>{{ number_format((int) ($periodTotals->input_tokens ?? 0) + (int) ($periodTotals->output_tokens ?? 0)) }}</strong><small>{{ number_format((int) ($periodTotals->input_tokens ?? 0)) }} input · {{ number_format((int) ($periodTotals->output_tokens ?? 0)) }} output</small></div></article>
        <article class="stat-card"><span class="stat-icon blue" aria-hidden="true">$</span><div><span>Estimated spend</span><strong>{{ !$ratesConfigured ? 'Not set' : ($periodTotals->estimated_cost_usd !== null ? '$'.number_format((float) $periodTotals->estimated_cost_usd, 8) : 'No token data') }}</strong><small>Last {{ $days }} days · USD</small></div></article>
    </section>
    <p class="admin-ocr-cost-note">
        @if ($ratesConfigured)
            Estimates use the configured input and output rates for the selected {{ $providerName }} model and the token counts returned by {{ $providerName }}. They are not provider invoices.
        @else
            To show estimates, set <code>OCR_{{ strtoupper($providerName) }}_INPUT_USD_PER_MILLION_TOKENS</code> and <code>OCR_{{ strtoupper($providerName) }}_OUTPUT_USD_PER_MILLION_TOKENS</code> in the server environment using the rates for the configured {{ $providerName }} model.
        @endif
    </p>

    <section class="panel admin-panel admin-ocr-daily" aria-labelledby="ocr-daily-heading">
        <div class="panel-heading"><div><h2 id="ocr-daily-heading">Daily usage</h2><p>Failed and in-progress requests are included in attempt totals.</p></div></div>
        <div class="admin-table-scroll">
            <table class="admin-table">
                <thead><tr><th>Date</th><th>Attempts</th><th>Successes</th><th>Failures</th><th>Running</th><th>Input tokens</th><th>Output tokens</th><th>Estimated USD</th></tr></thead>
                <tbody>
                    @forelse ($dailyUsage as $day)
                        <tr>
                            <td>{{ \Illuminate\Support\Carbon::parse($day->usage_date)->format('M j, Y') }}</td>
                            <td>{{ number_format((int) $day->attempts) }}</td>
                            <td>{{ number_format((int) $day->successes) }}</td>
                            <td>{{ number_format((int) $day->failures) }}</td>
                            <td>{{ number_format((int) $day->running) }}</td>
                            <td>{{ number_format((int) $day->input_tokens) }}</td>
                            <td>{{ number_format((int) $day->output_tokens) }}</td>
                            <td>{{ $ratesConfigured && $day->estimated_cost_usd !== null ? '$'.number_format((float) $day->estimated_cost_usd, 8) : '—' }}</td>
                        </tr>
                    @empty
                        <tr><td colspan="8"><div class="admin-empty"><strong>No {{ $providerName }} image reading usage yet</strong><span>Daily activity will appear here after a question image is read.</span></div></td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        <p class="admin-ocr-privacy">This report shows request status, model, and token usage. Uploaded images and recognized question text are not stored here.</p>
    </section>
@endsection
