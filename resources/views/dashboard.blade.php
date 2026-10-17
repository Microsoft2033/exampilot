@extends('layouts.workspace')

@section('title', 'Dashboard')

@section('content')
    <div class="page-heading dashboard-heading">
        <div><span class="eyebrow">Your study space</span><h1>Good morning, {{ explode(' ', auth()->user()->name)[0] }} <span aria-hidden="true">☀</span></h1><p>Choose a subject and build a steady study routine.</p></div>
        <span class="today-chip">{{ now()->format('D, j M') }}</span>
    </div>

    <section class="stat-grid" aria-label="Catalogue overview">
        <article class="stat-card"><span class="stat-icon blue">▣</span><div><span>Subjects listed</span><strong>{{ $subjectCount }}</strong><small>Across the current catalogue</small></div></article>
        <article class="stat-card"><span class="stat-icon green">⌑</span><div><span>Exams available</span><strong>{{ $examCount }}</strong><small>Choose one to explore subjects</small></div></article>
        <article class="stat-card"><span class="stat-icon purple">◷</span><div><span>Completed practice</span><strong>{{ $completedSessionCount }}</strong><small>{{ $responseCount ? round($correctCount / $responseCount * 100).'% accuracy' : 'No completed answers yet' }}</small></div></article>
    </section>

    <section class="welcome-banner">
        <div><span class="banner-kicker">A good place to begin</span><h2>Ready for your next study session?</h2><p>Explore the examination catalogue and see which subjects are available.</p><a class="primary-button" href="{{ route('exams.index') }}">Explore examinations <span aria-hidden="true">→</span></a></div>
        <div class="banner-art" aria-hidden="true"><span class="art-sun"></span><span class="art-book book-one"></span><span class="art-book book-two"></span><span class="art-book book-three"></span><span class="art-cap">◆</span></div>
    </section>

    <section class="quick-section">
        <div class="section-title-row"><div><h2>Quick access</h2><p>Pick up where your preparation starts.</p></div><a href="{{ route('exams.index') }}">Browse all <span aria-hidden="true">→</span></a></div>
        <div class="quick-grid">
            <a class="quick-card" href="{{ route('practice.index') }}"><span class="quick-icon blue">▣</span><strong>Past questions</strong><span>Find a reviewed set and start practicing.</span><b>Find questions <i aria-hidden="true">→</i></b></a>
            <a class="quick-card" href="{{ route('workspace.section', 'mock-exams') }}"><span class="quick-icon orange">◷</span><strong>Mock exams</strong><span>Timed practice is being prepared.</span><b>View details <i aria-hidden="true">→</i></b></a>
            <a class="quick-card" href="{{ route('workspace.section', 'ai-tutor') }}"><span class="quick-icon purple">✧</span><strong>AI tutor</strong><span>Guided explanations are coming soon.</span><b>View details <i aria-hidden="true">→</i></b></a>
            <a class="quick-card" href="{{ route('workspace.section', 'study-resources') }}"><span class="quick-icon green">▧</span><strong>Study resources</strong><span>Notes and revision guides will live here.</span><b>View details <i aria-hidden="true">→</i></b></a>
        </div>
    </section>

    <section class="dashboard-bottom">
        <div class="panel exam-panel"><div class="panel-heading"><div><h2>Start with an examination</h2><p>Available catalogue entries</p></div><span class="panel-count">{{ $examCount }} {{ \Illuminate\Support\Str::plural('exam', $examCount) }}</span></div>
            @forelse ($examBodies as $examBody)
                @foreach ($examBody->exams as $exam)
                    <a class="exam-row" href="{{ route('exams.show', ['examBody' => $examBody->code, 'examCode' => $exam->code]) }}"><span class="exam-emblem">{{ substr($examBody->code, 0, 1) }}</span><span class="exam-row-copy"><strong>{{ $examBody->code }} {{ $exam->code }}</strong><small>{{ $exam->subjects->pluck('name')->join(' · ') }}</small></span><span class="row-arrow" aria-hidden="true">→</span></a>
                @endforeach
            @empty
                <div class="empty-activity"><span>▣</span><strong>Catalogue coming soon</strong><p>Exam information will appear here when it is ready.</p></div>
            @endforelse
        </div>
        <div class="panel activity-panel"><div class="panel-heading"><div><h2>Recent activity</h2><p>Your study history</p></div><a href="{{ route('practice.history') }}">View history <span aria-hidden="true">→</span></a></div>
            @forelse($recentPracticeSessions as $session)
                <a class="practice-activity-row" href="{{ route('practice.sessions.show', $session) }}"><span class="quick-icon {{ $session->status === 'submitted' ? 'green' : 'blue' }}">◷</span><span><strong>{{ $session->examSubject->exam->examBody->code }} {{ $session->examSubject->exam->code }} · {{ $session->examSubject->subject->name }}</strong><small>{{ str_replace('_', ' ', ucfirst($session->status)) }} · {{ $session->created_at->diffForHumans() }}</small></span><b aria-hidden="true">→</b></a>
            @empty
                <div class="empty-activity"><span>◷</span><strong>No practice activity yet</strong><p>Choose a subject to begin your first set.</p><a class="admin-row-link" href="{{ route('practice.index') }}">Find questions →</a></div>
            @endforelse
        </div>
    </section>
    <p class="workspace-disclaimer">ExamPilot is an independent study platform. Examination content is added only after source and usage-rights review.</p>
@endsection
