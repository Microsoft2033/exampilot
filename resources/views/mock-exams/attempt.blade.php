@extends('layouts.workspace')

@section('title', $submitted ? 'Mock exam results' : 'Timed mock exam')

@section('content')
    <div class="page-heading admin-heading">
        <div><h1>{{ $subject }} mock exam</h1><p>{{ $examType }}@if($year) · {{ $year }}@endif · {{ count($questions) }} questions · {{ $durationMinutes }} minutes</p></div>
        @unless($submitted)<div class="practice-availability"><strong id="exam-timer" data-deadline="{{ $deadlineAt }}">--:--</strong><span>time remaining</span></div>@endunless
    </div>
    @if(session('status'))<div class="practice-availability" role="status">{{ session('status') }}</div>@endif

    @if($submitted)
        <section class="panel practice-score external-practice-score"><strong>{{ $score['correct'] }} / {{ $score['total'] }}</strong><span>Correct answers · {{ round(($score['correct'] / max($score['total'], 1)) * 100) }}%</span></section>
        <p class="practice-rights-note">Your submitted answers are shown with the answer keys returned by the question source.</p>
    @else
        <p class="practice-rights-note">Your selected answers save automatically. The server closes and scores this paper when the deadline is reached.</p>
    @endif

    <div class="practice-questions external-attempt-questions">
        @foreach($questions as $index => $question)
            <article class="panel practice-question-card external-attempt-card">
                <div class="practice-question-heading"><span>Question {{ $index + 1 }}</span></div>
                @if($question['passage'])<div class="external-question-passage">{{ \App\Support\QuestionTextFormatter::format($question['passage']) }}</div>@endif
                <div class="external-attempt-stem">{{ \App\Support\QuestionTextFormatter::format($question['stem']) }}</div>
                @if($question['image_url'])<img class="external-question-image" src="{{ $question['image_url'] }}" alt="Question illustration" loading="lazy">@endif
                @if($submitted)
                    <div class="practice-options">
                        @foreach($question['options'] as $key => $option)
                            @php($isAnswer = $key === $question['correct_option'])
                            @php($isSelectedWrong = $key === $question['selected'] && ! $question['is_correct'])
                            <div class="practice-option {{ $isAnswer ? 'is-answer' : '' }} {{ $isSelectedWrong ? 'is-incorrect' : '' }}"><span class="practice-option-key">{{ $key }}</span><span>{{ \App\Support\QuestionTextFormatter::format($option) }}</span>@if($isAnswer)<strong>Verified answer</strong>@elseif($isSelectedWrong)<strong>Your answer</strong>@endif</div>
                        @endforeach
                    </div>
                @else
                    <form method="POST" action="{{ route('mock-exams.attempts.answer', [$attemptId, $index]) }}" class="practice-options mock-answer-options">
                        @csrf
                        @foreach($question['options'] as $key => $option)
                            <label class="practice-option"><input type="radio" name="option" value="{{ $key }}" @checked($question['selected'] === $key) onchange="this.form.requestSubmit()"><span class="practice-option-key">{{ $key }}</span><span>{{ \App\Support\QuestionTextFormatter::format($option) }}</span></label>
                        @endforeach
                    </form>
                @endif
                @if($question['attribution'] && ($question['attribution_url'] !== 'https://aloc.com.ng' || config('past_questions.providers.aloc.attribution_required', true)))<small class="external-attribution">@if($question['attribution_url'])<a href="{{ $question['attribution_url'] }}" target="_blank" rel="noopener noreferrer">{{ $question['attribution'] }}</a>@else{{ $question['attribution'] }}@endif</small>@endif
                @if($submitted && filled($question['explanation']))<div class="practice-explanation"><strong>Explanation</strong><div>{{ \App\Support\QuestionTextFormatter::format($question['explanation']) }}</div></div>@endif
                @if($submitted && ! $question['is_correct'] && ! $question['selected'])<p class="practice-unanswered">No answer selected. The verified answer is highlighted above.</p>@endif
            </article>
        @endforeach
    </div>

    @unless($submitted)
        <form id="mock-submit" method="POST" action="{{ route('mock-exams.attempts.submit', $attemptId) }}">@csrf<button class="primary-button" type="submit">Submit exam</button></form>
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
                tick(); window.setInterval(tick, 1000);
            })();
        </script>
    @endunless
    <p class="practice-rights-note"><a href="{{ route('mock-exams.index') }}">Back to mock exams</a> · The answer key is revealed after submission.</p>
@endsection
