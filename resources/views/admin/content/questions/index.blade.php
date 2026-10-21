@extends('layouts.admin')

@section('title', 'Question bank administration')

@section('content')
    <div class="page-heading admin-heading">
        <div><h1>Question bank</h1><p>Draft, review, and publish questions with their source rights and answer status.</p></div>
        <div class="admin-heading-actions"><a class="admin-outline-button" href="{{ route('admin.content.questions.bulk') }}">CSV tools</a><a class="admin-outline-button" href="{{ route('admin.content.questions.quality') }}">Quality reports</a><a class="admin-outline-button" href="{{ route('admin.content.sources.index') }}">Manage sources</a><a class="admin-outline-button" href="{{ route('admin.content.topics.index') }}">Topics</a>@can('content.questions.review')<a class="admin-outline-button" href="{{ route('admin.content.theory-responses.index') }}">Theory responses</a><a class="admin-outline-button" href="{{ route('admin.content.reports.index') }}">Question reports</a>@endcan @can('content.questions.manage')<a class="primary-button" href="{{ route('admin.content.questions.create') }}">New question <span aria-hidden="true">+</span></a>@endcan</div>
    </div>

    <section class="panel admin-panel">
        <form class="admin-filter" method="GET" action="{{ route('admin.content.questions.index') }}">
            <label for="status">Filter by status</label>
            <select id="status" name="status">
                <option value="">All statuses</option>
                @foreach (['draft', 'in_review', 'published', 'retired', 'blocked'] as $filterStatus)
                    <option value="{{ $filterStatus }}" @selected($status === $filterStatus)>{{ str_replace('_', ' ', ucfirst($filterStatus)) }}</option>
                @endforeach
            </select>
            <button class="admin-outline-button" type="submit">Apply</button>
        </form>
        <div class="admin-table-scroll">
            <table class="admin-table">
                <thead><tr><th>Question</th><th>Examination</th><th>Source rights</th><th>Status</th><th></th></tr></thead>
                <tbody>
                    @forelse ($questions as $question)
                        <tr>
                            <td><strong>{{ $question->examSubject->subject->name }}</strong><small>{{ $question->question_number ? 'Question '.$question->question_number.' · ' : '' }}{{ \Illuminate\Support\Str::limit(strip_tags($question->currentVersion?->stem ?? ''), 90) }}</small></td>
                            <td>{{ $question->examSubject->exam->examBody->code }} {{ $question->examSubject->exam->code }}<small>{{ $question->examYear?->year ?? 'Original practice' }}</small></td>
                            <td>{{ $question->currentVersion?->source?->rights_status ? str_replace('_', ' ', ucfirst($question->currentVersion->source->rights_status)) : 'Source missing' }}</td>
                            <td><span class="content-status content-status-{{ $question->status }}">{{ str_replace('_', ' ', ucfirst($question->status)) }}</span></td>
                            <td><a class="admin-row-link" href="{{ route('admin.content.questions.show', $question) }}">Review </a></td>
                        </tr>
                    @empty
                        <tr><td colspan="5"><div class="admin-empty"><strong>No questions yet</strong><span>Create a draft to begin the review workflow. A draft will not appear to students.</span></div></td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        <div class="admin-pagination">{{ $questions->links() }}</div>
    </section>
@endsection
