@extends('layouts.workspace')

@section('title', 'Dashboard')

@section('content')
    <div class="page-heading dashboard-heading">
        <div><h1>Good morning, {{ explode(' ', auth()->user()->name)[0] }} <span aria-hidden="true">☀</span></h1><p>Find questions for your next study session.</p></div>
        <span class="today-chip">{{ now()->format('D, j M') }}</span>
    </div>

    <section class="stat-grid" aria-label="Catalogue overview">
        <article class="stat-card"><span class="stat-icon blue">▣</span><div><span>Subjects</span><strong>{{ $subjectCount }}</strong><small>Available in subject catalogue</small></div></article>
        <article class="stat-card"><span class="stat-icon green">⌑</span><div><span>Exams available</span><strong>{{ $examCount }}</strong><small>Choose one to explore subjects</small></div></article>
        <article class="stat-card"><span class="stat-icon purple">◷</span><div><span>Completed practice</span><strong>{{ $completedSessionCount }}</strong><small>{{ $responseCount ? round($correctCount / $responseCount * 100).'% accuracy' : 'No completed answers yet' }}</small></div></article>
    </section>

    <section class="welcome-banner">
        <div><span class="banner-kicker">A good place to begin</span><h2>Ready for your next study session?</h2><p>Explore the examination catalogue and see which subjects are available.</p><a class="primary-button" href="{{ route('exams.index') }}">Explore examinations </a><a class="study-planner-cta" href="{{ route('workspace.section', 'progress') }}">View my progress &amp; readiness <span aria-hidden="true">→</span></a><a class="study-planner-cta" href="{{ route('study-planner.index') }}">Plan subjects for my course <span aria-hidden="true">→</span></a></div>
        <div class="banner-art" aria-hidden="true"><span class="art-sun"></span><span class="art-book book-one"></span><span class="art-book book-two"></span><span class="art-book book-three"></span><span class="art-cap">◆</span></div>
    </section>

    @if ($activePracticeSession)
        <section class="panel dashboard-resume-panel" aria-labelledby="resume-practice-heading">
            <div class="dashboard-resume-copy">
                <span>Pick up where you left off</span>
                <h2 id="resume-practice-heading">{{ $activePracticeSession->examSubject->exam->examBody->code }} {{ $activePracticeSession->examSubject->exam->code }} · {{ $activePracticeSession->examSubject->subject->name }}</h2>
                <p>{{ $activePracticeSession->question_count }} questions · Started {{ $activePracticeSession->started_at->diffForHumans() }}</p>
            </div>
            <a class="dashboard-resume-link" href="{{ route('practice.sessions.show', $activePracticeSession) }}">Resume practice <span aria-hidden="true">→</span></a>
        </section>
    @endif

    <section class="quick-section">
        <div class="section-title-row"><div><h2>Quick access</h2><p>Pick up where your preparation starts.</p></div><a href="{{ route('exams.index') }}">Browse all </a></div>
        <div class="quick-grid">
            <a class="quick-card" href="{{ route('practice.index') }}"><span class="quick-icon blue">▣</span><strong>Past questions</strong><span>Search questions and practise what you find.</span><b>Find questions </b></a>
<a class="quick-card" href="{{ route('syllabus.index') }}"><span class="quick-icon green">☰</span><strong>Syllabus</strong><span>Browse the topic outline for your subject.</span><b>View syllabus </b></a>
            <a class="quick-card" href="{{ route('workspace.section', 'mock-exams') }}"><span class="quick-icon orange">◷</span><strong>Mock exams</strong><span>Take a timed paper for your subject.</span><b>Start an exam </b></a>
            <a class="quick-card" href="{{ route('ai-tutor.index') }}"><span class="quick-icon purple">✧</span><strong>AI tutor</strong><span>Get explanations, hints, and guided lessons.</span><b>Open AI tutor </b></a>
            <a class="quick-card" href="{{ route('study-guides.index') }}"><span class="quick-icon green">▧</span><strong>AI Study Guides</strong><span>Get revision summaries and focus areas for your subjects.</span><b>Create a guide </b></a>
            <a class="quick-card" href="{{ route('quizzes.index') }}"><span class="quick-icon orange">?</span><strong>Quiz Arena</strong><span>Take a free quiz or challenge other students.</span><b>Start a quiz </b></a>
        </div>
    </section>

    <section class="dashboard-bottom">
        <div class="panel exam-panel"><div class="panel-heading"><div><h2>Start with an examination</h2><p>Available catalogue entries</p></div><span class="panel-count">{{ $examCount }} {{ \Illuminate\Support\Str::plural('exam', $examCount) }}</span></div>
            @forelse ($examBodies as $examBody)
                @foreach ($examBody->exams as $exam)
                    @php($examIcon = match (strtoupper($examBody->code)) {
                        'JAMB' => 'jamb.png',
                        'WAEC' => 'waec.jpeg',
                        'NECO' => 'neco.jpeg',
                        default => null,
                    })
                    <a class="exam-row" href="{{ route('exams.show', ['examBody' => $examBody->code, 'examCode' => $exam->code]) }}">
                        @if ($examIcon)
                            <img class="exam-emblem exam-emblem-image" src="{{ asset('images/'.$examIcon) }}" alt="{{ $examBody->name }}" loading="lazy">
                        @else
                            <span class="exam-emblem" aria-hidden="true">{{ substr($examBody->code, 0, 1) }}</span>
                        @endif
                        <span class="exam-row-copy"><strong>{{ $examBody->code }} {{ $exam->code }}</strong><small>{{ $exam->provider_subjects_count }} {{ \Illuminate\Support\Str::plural('subject', $exam->provider_subjects_count) }} available from {{ in_array(strtoupper($examBody->code), ['JAMB'], true) ? 'ALOC' : (in_array(strtoupper($examBody->code), ['WAEC', 'NECO'], true) ? 'SdashAPI' : 'the question provider') }}</small></span>
                    </a>
                @endforeach
            @empty
                <div class="empty-activity"><span>▣</span><strong>Catalogue coming soon</strong><p>Exam information will appear here when it is ready.</p></div>
            @endforelse
        </div>
        <div class="panel activity-panel"><div class="panel-heading"><div><h2>Recent activity</h2><p>Your study history</p></div><a href="{{ route('practice.history') }}">View history </a></div>
            @forelse($recentPracticeSessions as $session)
                <a class="practice-activity-row" href="{{ route('practice.sessions.show', $session) }}"><span class="quick-icon {{ $session->status === 'submitted' ? 'green' : 'blue' }}">◷</span><span><strong>{{ $session->examSubject->exam->examBody->code }} {{ $session->examSubject->exam->code }} · {{ $session->examSubject->subject->name }}</strong><small>{{ str_replace('_', ' ', ucfirst($session->status)) }} · {{ $session->created_at->diffForHumans() }}</small></span></a>
            @empty
                <div class="empty-activity"><span>◷</span><strong>No practice activity yet</strong><p>Choose a subject to begin your first set.</p><a class="admin-row-link" href="{{ route('practice.index') }}">Find questions </a></div>
            @endforelse
        </div>
    </section>
    <!-- <p class="workspace-disclaimer">ExamPilot is an independent study platform. Examination content is added only after source and usage-rights review.</p> -->
@endsection
