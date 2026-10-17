@extends('layouts.workspace')

@section('title', 'Mock exam')

@section('content')
    @php($finished = in_array($attempt->status, ['submitted', 'auto_submitted', 'expired'], true))
    <div class="page-heading admin-heading"><div><span class="eyebrow">{{ $attempt->examSubject->exam->examBody->code }} · {{ $attempt->examYear?->label ?: ($attempt->examYear?->year ?? 'Mixed years') }}</span><h1>{{ $attempt->examSubject->subject->name }} mock exam</h1><p>{{ $attempt->questions->count() }} questions · {{ intdiv($attempt->duration_seconds, 60) }} minutes · Practice assessment</p></div>@if(!$finished)<div class="practice-availability"><strong id="exam-timer" data-deadline="{{ $attempt->deadline_at->toIso8601String() }}">--:--</strong><span>time remaining</span></div>@endif</div>
    @if($finished)
        <section class="panel admin-panel"><div class="panel-heading"><div><h2>@if($attempt->status === 'expired')Paper closed for content review @elseif($attempt->status === 'auto_submitted')Time expired — paper submitted @else Paper submitted @endif</h2>@if($attempt->status === 'expired')<p>This paper could not be scored because a question's content rights or verified answer key changed. The saved answers are retained while the content is reviewed.</p>@else<p>Score: {{ $attempt->score }} / {{ $attempt->max_score }} ({{ $attempt->percentage }}%) · Submitted {{ $attempt->submitted_at->format('M j, Y g:i A') }}</p>@endif</div></div></section>
        @if($canReviewAnswers)
            <section class="panel admin-panel" style="margin-top:1rem"><div class="panel-heading"><div><h2>Answer review</h2><p>Correct answers are shown after submission.</p></div></div>
                @foreach($attempt->questions as $item)
                    @php($key = $item->version->answerKeys->first(fn ($candidate) => $candidate->verification_status === 'verified' && ($candidate->source ?? $item->version->source)?->allows('answer_key')))
                    <article class="practice-search-result"><div class="practice-search-meta"><strong>Question {{ $item->position }}</strong><span>{{ ($item->response?->is_correct ?? false) ? 'Correct' : 'Review' }}</span></div><div>{!! nl2br(e(strip_tags($item->version->stem))) !!}</div>@foreach($item->version->options as $option)<p><strong>{{ $option->option_key }}.</strong> {!! nl2br(e(strip_tags($option->option_text))) !!} @if($option->option_key === ($key?->answer_payload['option'] ?? null))<strong>Correct answer</strong>@endif</p>@endforeach</article>
                @endforeach
            </section>
        @endif
    @else
        <div class="panel admin-panel"><p>Your answers save when you select an option. You can leave and resume before the deadline. The timer uses server time.</p>
            @foreach($attempt->questions as $item)
                <article class="practice-search-result" id="question-{{ $item->id }}"><div class="practice-search-meta"><strong>Question {{ $item->position }}</strong><span>{{ $item->marks_available }} mark(s)</span></div><div>{!! nl2br(e(strip_tags($item->version->stem))) !!}</div>
                    <form method="POST" action="{{ route('mock-exams.attempts.answer', [$attempt, $item]) }}" class="admin-form">@csrf
                        @foreach($item->version->options as $option)<label style="display:flex;align-items:flex-start;gap:.6rem"><input type="radio" name="option" value="{{ $option->option_key }}" @checked(($item->response?->response_payload['option'] ?? null) === $option->option_key) onchange="this.form.requestSubmit()"><span><strong>{{ $option->option_key }}.</strong> {!! nl2br(e(strip_tags($option->option_text))) !!}</span></label>@endforeach
                    </form>
                </article>
            @endforeach
            <form id="mock-submit" method="POST" action="{{ route('mock-exams.attempts.submit', $attempt) }}" onsubmit="return confirm('Submit this mock exam? You cannot change answers after submission.');">@csrf<button class="primary-button" type="submit">Submit exam</button></form>
        </div>
        <script>
            (() => {
                const timer = document.getElementById('exam-timer');
                if (!timer) return;
                const deadline = new Date(timer.dataset.deadline).getTime();
                let submitted = false;
                const tick = () => {
                    const seconds = Math.max(0, Math.floor((deadline - Date.now()) / 1000));
                    timer.textContent = `${String(Math.floor(seconds / 60)).padStart(2, '0')}:${String(seconds % 60).padStart(2, '0')}`;
                    if (seconds <= 0 && !submitted) { submitted = true; document.getElementById('mock-submit').requestSubmit(); }
                };
                tick(); window.setInterval(tick, 1000);
            })();
        </script>
    @endif
    <p class="practice-rights-note"><a href="{{ route('mock-exams.index') }}">Back to mock exams</a> · Scores are calculated by ExamPilot from verified answer keys.</p>
@endsection
