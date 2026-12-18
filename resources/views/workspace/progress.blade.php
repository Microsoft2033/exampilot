@extends('layouts.workspace')

@section('title', 'Student overview')

@section('content')
    @php($accuracy = $responseCount ? round($correctCount / $responseCount * 100) : 0)
    <div class="page-heading admin-heading">
        <div><h1>Student overview</h1><p>Track your learning progress and preparation signals for each examination.</p></div>
        <a class="admin-outline-button" href="{{ route('practice.history') }}">Practice history</a>
    </div>

    <section class="stat-grid progress-stat-grid" aria-label="Your learning summary">
        <article class="stat-card"><span class="stat-icon blue">◷</span><div><span>Completed sessions</span><strong>{{ $completedSessionCount }}</strong><small>Submitted practice sets</small></div></article>
        <article class="stat-card"><span class="stat-icon green">✓</span><div><span>Scored questions</span><strong>{{ $responseCount }}</strong><small>{{ $correctCount }} correct answers</small></div></article>
        <article class="stat-card"><span class="stat-icon purple">%</span><div><span>Practice accuracy</span><strong>{{ $accuracy }}%</strong><small>Across scored answers</small></div></article>
    </section>

    <section class="panel admin-panel readiness-panel" aria-labelledby="readiness-heading">
        <div class="panel-heading">
            <div><h2 id="readiness-heading">Exam readiness</h2><p>An indicative study signal based on scored answers and subject coverage.</p></div>
        </div>
        <p class="readiness-method">Readiness indicator = 70% scored-answer accuracy + 30% of active subjects practised. It is a study-planning aid, not a prediction or guarantee of exam results. Estimates based on fewer than 20 scored answers are early estimates.</p>
        <div class="readiness-grid">
            @forelse($examReadiness as $item)
                @php($score = $item['readiness'])
                <article class="readiness-card">
                    <div class="readiness-card-heading">
                        <div><span class="readiness-exam-code">{{ $item['exam']->examBody->code }} · {{ $item['exam']->code }}</span><h3>{{ $item['exam']->name }}</h3></div>
                        @if($score === null)
                            <span class="readiness-score readiness-score-empty">—</span>
                        @else
                            <span class="readiness-score {{ $score >= 80 ? 'is-strong' : ($score >= 60 ? 'is-building' : 'is-focus') }}">{{ $score }}<small>/100</small></span>
                        @endif
                    </div>
                    <p class="readiness-status">
                        @if($score === null)
                            No scored practice yet
                        @elseif($score >= 80)
                            Strong preparation signals
                        @elseif($score >= 60)
                            Building your preparation
                        @else
                            More practice recommended
                        @endif
                        @if($score !== null)<span>{{ $item['confidence'] }}</span>@endif
                    </p>
                    @if($score !== null)
                        <div class="readiness-track" role="progressbar" aria-label="{{ $item['exam']->examBody->code }} {{ $item['exam']->code }} readiness indicator" aria-valuemin="0" aria-valuemax="100" aria-valuenow="{{ $score }}"><span style="width: {{ $score }}%"></span></div>
                    @endif
                    <div class="readiness-metrics">
                        <div><span>Scored accuracy</span><strong>{{ $item['accuracy'] === null ? '—' : $item['accuracy'].'%' }}</strong></div>
                        <div><span>Subjects practised</span><strong>{{ $item['covered_subjects'] }} / {{ $item['subject_count'] }}</strong></div>
                        <div><span>Mock exams</span><strong>{{ $item['mock_exam_count'] }}</strong></div>
                    </div>
                    <a class="readiness-link" href="{{ route('exams.show', ['examBody' => $item['exam']->examBody->code, 'examCode' => $item['exam']->code]) }}">Practise this examination <span aria-hidden="true">→</span></a>
                </article>
            @empty
                <div class="admin-empty"><strong>No examinations are available yet</strong><span>Examination readiness will appear when the catalogue is available.</span></div>
            @endforelse
        </div>
    </section>

    <section class="progress-layout readiness-detail-layout">
        <div class="panel admin-panel">
            <div class="panel-heading"><div><h2>Progress by subject</h2><p>Accuracy is calculated from scored answers in submitted practice sessions.</p></div></div>
            @forelse($subjectProgress as $subject)
                @php($subjectAccuracy = $subject->response_count ? round($subject->correct_count / $subject->response_count * 100) : 0)
                <div class="subject-progress-row">
                    <div class="subject-progress-heading"><strong>{{ $subject->body_code }} {{ $subject->exam_code }} · {{ $subject->subject_name }}</strong><span>{{ $subject->correct_count }} / {{ $subject->response_count }} · {{ $subjectAccuracy }}%</span></div>
                    <div class="progress-track"><span style="width: {{ $subjectAccuracy }}%"></span></div>
                </div>
            @empty
                <div class="admin-empty"><strong>Your subject progress will appear here</strong><span>Submit a scored practice session to start tracking results.</span></div>
            @endforelse
        </div>
        <div class="panel admin-panel">
            <div class="panel-heading"><div><h2>Recent sessions</h2><p>Your latest practice activity.</p></div><a href="{{ route('practice.history') }}">All history</a></div>
            @forelse($sessions as $session)
                <a class="practice-activity-row" href="{{ route('practice.sessions.show', $session) }}"><span class="quick-icon {{ $session->status === 'submitted' ? 'green' : 'blue' }}">◷</span><span><strong>{{ $session->examSubject->subject->name }}</strong><small>{{ $session->examSubject->exam->examBody->code }} {{ $session->examSubject->exam->code }} · {{ $session->created_at->diffForHumans() }}</small></span><b>{{ $session->status === 'submitted' ? $session->correct_count.'/'.$session->questions_count : str_replace('_', ' ', $session->status) }}</b></a>
            @empty
                <div class="admin-empty"><strong>No recent sessions</strong><span>Start a practice set when you’re ready.</span></div>
            @endforelse
            <div class="admin-pagination">{{ $sessions->links() }}</div>
        </div>
    </section>
@endsection
