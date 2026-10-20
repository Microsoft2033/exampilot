@extends('layouts.admin')

@section('title', 'Question quality reports')

@section('content')
    <div class="page-heading admin-heading">
        <div><h1>Question quality</h1><p>Find repeated question content and records with incomplete catalogue metadata.</p></div>
        <a class="admin-outline-button" href="{{ route('admin.content.questions.index') }}">Back to question bank</a>
    </div>

    <section class="stat-grid" aria-label="Question quality summary">
        <article class="stat-card"><span class="stat-icon orange">D</span><div><span>Duplicate groups</span><strong>{{ number_format($duplicateGroupCount) }}</strong><small>Matching current content fingerprints</small></div></article>
        <article class="stat-card"><span class="stat-icon blue">M</span><div><span>Incomplete records</span><strong>{{ number_format($incompleteCount) }}</strong><small>Missing one or more catalogue fields</small></div></article>
    </section>

    <section class="panel admin-panel admin-quality-panel">
        <div class="panel-heading"><div><h2>Potential duplicates</h2><p>Questions sharing the same current content fingerprint. Review the group before retiring or changing anything.</p></div></div>
        <div class="admin-table-scroll">
            <table class="admin-table">
                <thead><tr><th>Question</th><th>Examination</th><th>Fingerprint</th><th></th></tr></thead>
                <tbody>
                    @forelse ($duplicates as $question)
                        <tr>
                            <td><strong>{{ $question->examSubject->subject->name }}</strong><small>{{ \Illuminate\Support\Str::limit(strip_tags($question->currentVersion?->stem ?? ''), 100) }}</small></td>
                            <td>{{ $question->examSubject->exam->examBody->code }} {{ $question->examSubject->exam->code }}</td>
                            <td><code>{{ \Illuminate\Support\Str::limit($question->currentVersion?->content_fingerprint ?? '', 20, '…') }}</code></td>
                            <td><a class="admin-row-link" href="{{ route('admin.content.questions.show', $question) }}">Review</a></td>
                        </tr>
                    @empty
                        <tr><td colspan="4"><div class="admin-empty"><strong>No duplicate fingerprints found</strong><span>Questions with identical current fingerprints will appear here.</span></div></td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        <div class="admin-pagination">{{ $duplicates->links() }}</div>
    </section>

    <section class="panel admin-panel admin-quality-panel">
        <div class="panel-heading"><div><h2>Incomplete metadata</h2><p>Missing fields are flagged for editorial review; some may be intentionally blank for authored practice content.</p></div></div>
        <div class="admin-table-scroll">
            <table class="admin-table">
                <thead><tr><th>Question</th><th>Examination</th><th>Missing fields</th><th></th></tr></thead>
                <tbody>
                    @forelse ($incomplete as $question)
                        <tr>
                            <td><strong>{{ $question->examSubject->subject->name }}</strong><small>{{ \Illuminate\Support\Str::limit(strip_tags($question->currentVersion?->stem ?? 'Question version missing'), 100) }}</small></td>
                            <td>{{ $question->examSubject->exam->examBody->code }} {{ $question->examSubject->exam->code }}</td>
                            <td>{{ implode(', ', $question->quality_issues) }}</td>
                            <td><a class="admin-row-link" href="{{ route('admin.content.questions.show', $question) }}">Review</a></td>
                        </tr>
                    @empty
                        <tr><td colspan="4"><div class="admin-empty"><strong>Metadata looks complete</strong><span>No questions are missing the fields currently checked.</span></div></td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        <div class="admin-pagination">{{ $incomplete->links() }}</div>
    </section>
@endsection
