@extends('layouts.admin')

@section('title', 'Failed payment webhooks')

@section('content')
    <div class="page-heading admin-heading">
        <div><h1>Failed payment webhooks</h1><p>Review webhook processing failures and safe error classifications.</p></div>
        <a class="admin-outline-button" href="{{ route('admin.alerts.index') }}">Back to alerts</a>
    </div>

    <section class="panel admin-panel">
        <div class="admin-table-scroll"><table class="admin-table">
            <thead><tr><th>Received</th><th>Gateway</th><th>Event type</th><th>Error code</th><th>Processing status</th></tr></thead>
            <tbody>
                @forelse ($events as $event)
                    <tr>
                        <td><time datetime="{{ $event->received_at?->toIso8601String() }}">{{ $event->received_at?->format('j M Y, H:i') }}</time></td>
                        <td>{{ strtoupper($event->gateway) }}</td>
                        <td>{{ $event->event_type }}</td>
                        <td>{{ $event->failure_code ?? 'Unclassified' }}</td>
                        <td>{{ ucfirst($event->processing_status) }}</td>
                    </tr>
                @empty
                    <tr><td colspan="5"><div class="admin-empty"><strong>No failed webhooks</strong><span>Failed webhook event records will appear here for operational review.</span></div></td></tr>
                @endforelse
            </tbody>
        </table></div>
        <div class="admin-pagination">{{ $events->links() }}</div>
        <p class="admin-alert-help-note">Webhook payloads and provider references are intentionally omitted from this view.</p>
    </section>
@endsection
