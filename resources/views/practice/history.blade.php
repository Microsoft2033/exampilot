@extends('layouts.workspace')

@section('title', 'Practice history')

@section('content')
    <div class="page-heading admin-heading"><div><h1>Practice history</h1><p>Continue an active set or review results from completed sessions.</p></div><a class="primary-button" href="{{ route('practice.index') }}">Find questions</a></div>
    <section class="panel admin-panel"><div class="admin-table-scroll"><table class="admin-table"><thead><tr><th>Exam and subject</th><th>Started</th><th>Questions</th><th>Score</th><th>Status</th><th></th></tr></thead><tbody>
        @forelse($sessions as $session)
            <tr><td><strong>{{ $session->examSubject->exam->examBody->code }} {{ $session->examSubject->exam->code }}</strong><small>{{ $session->examSubject->subject->name }}</small></td><td>{{ $session->started_at->format('M j, Y · H:i') }}</td><td>{{ $session->questions_count }}</td><td>{{ $session->status === 'submitted' ? ($session->graded_count ? $session->correct_count.' / '.$session->graded_count.' graded' : 'Awaiting manual grading').($session->graded_count < $session->questions_count ? ' · '.($session->questions_count - $session->graded_count).' pending' : '') : '—' }}</td><td><span class="content-status content-status-{{ $session->status }}">{{ str_replace('_', ' ', ucfirst($session->status)) }}</span></td><td><a class="admin-row-link" href="{{ route('practice.sessions.show', $session) }}">{{ $session->status === 'submitted' ? 'Review results' : ($session->status === 'in_progress' ? 'Continue' : 'View') }} </a></td></tr>
        @empty
            <tr><td colspan="6"><div class="admin-empty"><strong>No practice sessions yet</strong><span>Choose a subject and start your first set.</span><a class="admin-row-link" href="{{ route('practice.index') }}">Find questions </a></div></td></tr>
        @endforelse
    </tbody></table></div><div class="admin-pagination">{{ $sessions->links() }}</div></section>
@endsection
