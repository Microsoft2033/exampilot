@extends('layouts.admin')

@section('title', 'Audit logs')

@section('content')
    <div class="page-heading admin-heading">
        <div><h1>Audit logs</h1><p>Review security sensitive account, content, and billing actions recorded by ExamPilot.</p></div>
    </div>

    <section class="panel admin-panel">
        <form class="admin-filter" method="GET" action="{{ route('admin.audit-logs.index') }}">
            <label for="audit-event">Event</label>
            <select id="audit-event" name="event">
                <option value="">All events</option>
                @foreach ($eventTypes as $eventType)
                    <option value="{{ $eventType }}" @selected($filters['event'] === $eventType)>{{ $eventType }}</option>
                @endforeach
            </select>
            <label for="audit-actor">Actor</label>
            <input id="audit-actor" name="actor" value="{{ $filters['actor'] }}" maxlength="180" placeholder="Name or email">
            <label for="audit-from">From</label>
            <input id="audit-from" type="date" name="from" value="{{ $filters['from'] }}">
            <label for="audit-to">To</label>
            <input id="audit-to" type="date" name="to" value="{{ $filters['to'] }}">
            <button class="admin-outline-button" type="submit">Apply filters</button>
        </form>

        <form class="admin-audit-export" method="POST" action="{{ route('admin.audit-logs.export') }}">
            @csrf
            <input type="hidden" name="event" value="{{ $filters['event'] }}">
            <input type="hidden" name="actor" value="{{ $filters['actor'] }}">
            <input type="hidden" name="from" value="{{ $filters['from'] }}">
            <input type="hidden" name="to" value="{{ $filters['to'] }}">
            <label for="audit-export-reason">Export reason</label>
            <input id="audit-export-reason" name="reason" required minlength="10" maxlength="500" value="{{ old('reason') }}" placeholder="Explain why this export is needed">
            <p>Exporting requires a current authenticator code. If your sign-in was more than 10 minutes ago, you’ll be asked to verify and then return here.</p>
            <button class="admin-outline-button" type="submit">Export up to 1,000 rows</button>
            @error('reason')<span class="form-error">{{ $message }}</span>@enderror
        </form>

        <div class="admin-table-scroll">
            <table class="admin-table">
                <thead><tr><th>When</th><th>Event</th><th>Actor</th><th>Subject</th></tr></thead>
                <tbody>
                    @forelse ($logs as $log)
                        <tr>
                            <td><time datetime="{{ $log->created_at?->toIso8601String() }}">{{ $log->created_at?->format('j M Y, H:i') }}</time></td>
                            <td><strong>{{ $log->event_type }}</strong></td>
                            <td>{{ $log->actor?->name ?? 'System or deleted account' }}<small>{{ $log->actor?->email }}</small></td>
                            <td>{{ $log->subject_type ? class_basename($log->subject_type) : '—' }}{{ $log->subject_id ? ' #'.$log->subject_id : '' }}</td>
                        </tr>
                    @empty
                        <tr><td colspan="4"><div class="admin-empty"><strong>No audit events found</strong><span>Try broadening the filters or check again after staff activity is recorded.</span></div></td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        <div class="admin-pagination">{{ $logs->links() }}</div>
    </section>
@endsection
