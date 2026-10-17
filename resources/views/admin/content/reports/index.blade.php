@extends('layouts.workspace')

@section('title', 'Question reports')

@section('content')
    <div class="page-heading admin-heading"><div><span class="eyebrow">Content workspace</span><h1>Question reports</h1><p>Review student reports about accuracy, clarity, duplication, and content rights.</p></div><a class="admin-outline-button" href="{{ route('admin.content.questions.index') }}">Question bank</a></div>
    <form class="admin-filter" method="GET" action="{{ route('admin.content.reports.index') }}"><label for="report_status">Report status</label><select id="report_status" name="status">@foreach(['open','triaged','resolved','dismissed'] as $filter)<option value="{{ $filter }}" @selected($status === $filter)>{{ ucfirst($filter) }}</option>@endforeach</select><button class="admin-outline-button" type="submit">Apply</button></form>
    <section class="admin-report-list">
        @forelse($reports as $report)
            <article class="panel admin-report-card"><div class="admin-source-heading"><div><span class="eyebrow">{{ str_replace('_', ' ', ucfirst($report->report_type)) }} · {{ $report->version?->source?->name ?? 'Source on file' }}</span><h2>{{ $report->question->examSubject->exam->examBody->code }} {{ $report->question->examSubject->exam->code }} · {{ $report->question->examSubject->subject->name }}</h2><p>Question {{ $report->question->question_number ?? $report->question_id }} · Version {{ $report->question_version_id ?? 'unknown' }} · Reported {{ $report->created_at->format('M j, Y H:i') }}</p></div><span class="content-status content-status-{{ $report->status }}">{{ ucfirst($report->status) }}</span></div>
                <div class="admin-report-question">{{ $report->version?->stem ?? 'Question version unavailable.' }}</div><div class="admin-rights-list"><strong>Student report</strong><span>{{ $report->details ?: 'No additional details provided.' }}</span><span>Reported by {{ $report->reporter?->name ?? 'Deleted account' }}</span></div>
                @if($report->resolution_notes)<div class="admin-rights-list"><strong>Review notes</strong><span>{{ $report->resolution_notes }}</span></div>@endif
                @if(in_array($report->status, ['open', 'triaged'], true))
                    <form class="admin-source-review" method="POST" action="{{ route('admin.content.reports.update', $report) }}">@csrf
                        <label>Update status<select name="status" required>@foreach(['triaged','resolved','dismissed'] as $next)<option value="{{ $next }}" @selected($report->status === $next)>{{ ucfirst($next) }}</option>@endforeach</select></label>
                        <label>Review or resolution notes<textarea name="resolution_notes" rows="3" maxlength="2000" placeholder="Required when resolving or dismissing">{{ old('resolution_notes', $report->resolution_notes) }}</textarea></label>
                        @if(in_array($report->report_type, ['wrong_answer','rights'], true) && $report->question->status === 'published')<label class="admin-block-question"><input type="checkbox" name="block_question" value="1">Block this question from practice while it is investigated (select Triaged)</label>@endif
                        @if($report->question_blocked_at && $report->question->status === 'blocked')<label class="admin-block-question"><input type="checkbox" name="restore_question" value="1">Restore this question when closing the report (only if no other open reports remain and rights are current)</label>@endif
                        <button class="primary-button" type="submit">Save report review</button>
                    </form>
                @else
                    <div class="admin-rights-list"><strong>Reviewed by</strong><span>{{ $report->resolver?->name ?? $report->triager?->name ?? 'Staff' }}@if($report->resolved_at) · {{ $report->resolved_at->format('M j, Y H:i') }}@endif</span></div>
                @endif
            </article>
        @empty
            <div class="panel admin-empty"><strong>No {{ $status }} reports</strong><span>Reports in this queue will appear here.</span></div>
        @endforelse
    </section>
    <div class="admin-pagination">{{ $reports->links() }}</div>
@endsection
