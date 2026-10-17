@extends('layouts.workspace')

@section('title', 'Your progress')

@section('content')
    @php($accuracy = $responseCount ? round($correctCount / $responseCount * 100) : 0)
    <div class="page-heading admin-heading"><div><span class="eyebrow">Your study space</span><h1>Your progress</h1><p>See your practice results and performance by subject.</p></div><a class="admin-outline-button" href="{{ route('practice.history') }}">Practice history</a></div>
    <section class="stat-grid progress-stat-grid"><article class="stat-card"><span class="stat-icon blue">◷</span><div><span>Completed sessions</span><strong>{{ $completedSessionCount }}</strong><small>Submitted practice sets</small></div></article><article class="stat-card"><span class="stat-icon green">✓</span><div><span>Questions answered</span><strong>{{ $responseCount }}</strong><small>Across completed sessions</small></div></article><article class="stat-card"><span class="stat-icon purple">%</span><div><span>Overall accuracy</span><strong>{{ $accuracy }}%</strong><small>{{ $correctCount }} correct answers</small></div></article></section>
    <section class="progress-layout"><div class="panel admin-panel"><div class="panel-heading"><div><h2>By subject</h2><p>Calculated from your submitted practice sessions.</p></div></div>
        @forelse($subjectProgress as $subject)<div class="subject-progress-row"><div class="subject-progress-heading"><strong>{{ $subject->body_code }} {{ $subject->exam_code }} · {{ $subject->subject_name }}</strong><span>{{ $subject->correct_count }} / {{ $subject->response_count }} · {{ $subject->response_count ? round($subject->correct_count / $subject->response_count * 100) : 0 }}%</span></div><div class="progress-track"><span style="width: {{ $subject->response_count ? round($subject->correct_count / $subject->response_count * 100) : 0 }}%"></span></div></div>
        @empty<div class="admin-empty"><strong>Your subject progress will appear here</strong><span>Submit a practice session to start tracking results.</span></div>@endforelse
    </div><div class="panel admin-panel"><div class="panel-heading"><div><h2>Recent sessions</h2><p>Your latest practice activity.</p></div><a href="{{ route('practice.history') }}">All history →</a></div>
        @forelse($sessions as $session)<a class="practice-activity-row" href="{{ route('practice.sessions.show', $session) }}"><span class="quick-icon {{ $session->status === 'submitted' ? 'green' : 'blue' }}">◷</span><span><strong>{{ $session->examSubject->subject->name }}</strong><small>{{ $session->examSubject->exam->examBody->code }} {{ $session->examSubject->exam->code }} · {{ $session->created_at->diffForHumans() }}</small></span><b>{{ $session->status === 'submitted' ? $session->correct_count.'/'.$session->questions_count : str_replace('_', ' ', $session->status) }}</b></a>
        @empty<div class="admin-empty"><strong>No recent sessions</strong><span>Start a practice set when you’re ready.</span></div>@endforelse
        <div class="admin-pagination">{{ $sessions->links() }}</div>
    </div></section>
@endsection
