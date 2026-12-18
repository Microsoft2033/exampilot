@extends('layouts.workspace')

@section('title', $attempt->status === 'in_progress' ? 'Timed mock exam' : 'Mock exam results')

@section('content')
    <div class="page-heading admin-heading">
        <div><h1>{{ $attempt->examSubject?->subject?->name ?? 'Mock exam' }}</h1><p>{{ $attempt->questions->count() }} questions · {{ (int) ($attempt->duration_seconds / 60) }} minutes</p></div>
        @if($attempt->status === 'in_progress')<div class="practice-availability"><strong id="exam-timer" data-deadline="{{ $attempt->deadline_at->timestamp }}">--:--</strong><span>time remaining</span></div>@endif
    </div>
    @if(session('status'))<div class="practice-availability" role="status">{{ session('status') }}</div>@endif
    @if(session('success'))<div class="practice-availability" role="status">{{ session('success') }}</div>@endif

    @if($attempt->status !== 'in_progress')
        <section class="panel practice-score"><strong>{{ $attempt->score }} / {{ $attempt->max_score }}</strong><span>Score · {{ $attempt->percentage }}%</span></section>
        @if(! empty($attempt->integrity_signals))<p class="practice-rights-note">Integrity notes: {{ collect($attempt->integrity_signals)->map(fn ($count, $signal) => str_replace('_', ' ', $signal).' ('.$count.')')->values()->join(', ') }}. These are practice signals, not cheating findings.</p>@endif
    @else
        <nav class="practice-navigator" aria-label="Question navigator"><ol>
            @foreach($attempt->questions as $item)
                <li><a href="#question-{{ $item->position }}" class="{{ $item->response?->response_payload ? 'is-answered' : '' }} {{ $item->response?->flagged_for_review ? 'is-flagged' : '' }}">{{ $item->position }}</a></li>
            @endforeach
        </ol></nav>
        <p class="practice-rights-note">Your selected answers save automatically. The server closes and scores this paper when the deadline is reached.</p>
    @endif

    <div class="practice-questions">
        @foreach($attempt->questions as $item)
            @php($version = $item->version)
            @php($submitted = $attempt->status !== 'in_progress')
            @php($answerKey = $submitted ? $version->answerKeys->first(fn ($candidate) => $candidate->verification_status === 'verified' && ($candidate->source ?? $version->source)?->allows('answer_key')) : null)
            @php($correctOption = $answerKey?->answer_payload['option'] ?? null)
            @php($selectedOption = $item->response?->response_payload['option'] ?? null)
            <article class="panel practice-question-card" id="question-{{ $item->position }}">
                <div class="practice-question-heading"><span>Question {{ $item->position }}</span>@if($item->response?->flagged_for_review)<strong>Flagged</strong>@endif</div>
                <div class="external-attempt-stem">{{ \App\Support\QuestionTextFormatter::format($version->stem) }}</div>
                @if($submitted)
                    <div class="practice-options">
                        @foreach($version->options->sortBy('sort_order') as $option)
                            @php($isAnswer = $correctOption === $option->option_key)
                            @php($isSelectedWrong = $selectedOption === $option->option_key && ! $item->response?->is_correct)
                            <div class="practice-option {{ $isAnswer ? 'is-answer' : '' }} {{ $isSelectedWrong ? 'is-incorrect' : '' }}"><span class="practice-option-key">{{ $option->option_key }}</span><span>{{ \App\Support\QuestionTextFormatter::format($option->option_text) }}</span>@if($isAnswer)<strong>Verified answer</strong>@elseif($isSelectedWrong)<strong>Your answer</strong>@endif</div>
                        @endforeach
                    </div>
                @else
                    <form method="POST" action="{{ route('local-mock-exams.answer', [$attempt->public_id, $item->id]) }}" class="practice-options mock-answer-options">
                        @csrf
                        @foreach($version->options->sortBy('sort_order') as $option)
                            <label class="practice-option"><input type="radio" name="option" value="{{ $option->option_key }}" @checked(($item->response?->response_payload['option'] ?? null) === $option->option_key) onchange="this.form.requestSubmit()"><span class="practice-option-key">{{ $option->option_key }}</span><span>{{ \App\Support\QuestionTextFormatter::format($option->option_text) }}</span></label>
                        @endforeach
                    </form>
                @endif
                @if(!$submitted)
                    <form method="POST" action="{{ route('local-mock-exams.answer', [$attempt->public_id, $item->id]) }}">@csrf<input type="hidden" name="option" value="{{ $item->response?->response_payload['option'] ?? '' }}"><input type="hidden" name="flag" value="{{ $item->response?->flagged_for_review ? '0' : '1' }}"><button class="secondary-button" type="submit">{{ $item->response?->flagged_for_review ? 'Unflag' : 'Flag for review' }}</button></form>
                @endif
                @if($submitted)<p class="{{ $item->response?->is_correct ? 'practice-correct' : 'practice-incorrect' }}">{{ $item->response?->is_correct ? 'Correct' : 'Incorrect' }} · {{ $item->response?->marks_awarded ?? 0 }} / {{ $item->marks_available }} marks</p>@endif
            </article>
        @endforeach
    </div>

    @if($attempt->status === 'in_progress')
        <form id="mock-submit" method="POST" action="{{ route('local-mock-exams.submit', $attempt->public_id) }}">@csrf<button class="primary-button" type="submit">Submit exam</button></form>
        <script nonce="{{ \Illuminate\Support\Facades\Vite::cspNonce() }}">
            (() => {
                const timer = document.getElementById('exam-timer');
                if (!timer) return;
                const deadline = Number(timer.dataset.deadline) * 1000;
                let submitted = false;
                const tick = () => {
                    const seconds = Math.max(0, Math.floor((deadline - Date.now()) / 1000));
                    timer.textContent = `${String(Math.floor(seconds / 60)).padStart(2, '0')}:${String(seconds % 60).padStart(2, '0')}`;
                    if (seconds <= 0 && !submitted) { submitted = true; document.getElementById('mock-submit').requestSubmit(); }
                };
                const visibility = () => {
                    fetch('', { method: 'POST', headers: { 'X-Requested-With': 'XMLHttpRequest', 'X-CSRF-TOKEN': document.querySelector('#mock-submit input[name=_token]').value }, body: new URLSearchParams({ integrity_signal: 'tab_hidden', _token: document.querySelector('#mock-submit input[name=_token]').value }), keepalive: true }).catch(() => {});
                };
                document.addEventListener('visibilitychange', () => { if (document.hidden) visibility(); });
                tick(); window.setInterval(tick, 1000);
            })();
        </script>
    @endif
    <p class="practice-rights-note"><a href="{{ route('local-mock-exams.history') }}">Back to saved papers</a> · The answer key is revealed after submission.</p>
@endsection
