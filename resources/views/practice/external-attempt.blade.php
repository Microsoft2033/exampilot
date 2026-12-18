@extends('layouts.workspace')

@section('title', $submitted ? 'Practice results' : 'Question practice')

@section('content')
    <div class="page-heading admin-heading">
        <div><h1>{{ $submitted ? 'Practice results' : 'Question practice' }}</h1><p>{{ count($questions) }} questions in this set</p></div>
        <a class="admin-outline-button" href="{{ route('practice.index') }}">Back to question search</a>
    </div>
    @if(session('status'))<div class="admin-empty" role="status">{{ session('status') }}</div>@endif

    @if($submitted)
        <section class="panel practice-score external-practice-score"><strong>{{ $score['correct'] }} / {{ $score['total'] }}</strong><span>Correct answers · {{ round(($score['correct'] / max($score['total'], 1)) * 100) }}%</span></section>
    @else
        <p class="practice-rights-note">Choose your answers and submit when you are ready. Your score is calculated on the server.</p>
    @endif

    <form class="practice-questions external-attempt-questions" method="POST" action="{{ route('practice.attempts.submit', $attemptId) }}">
        @csrf
        @foreach($questions as $index => $question)
            <article class="panel practice-question-card external-attempt-card">
                <div class="practice-question-heading"><span>Question {{ $index + 1 }}</span></div>
                @if($question['passage'])<div class="external-question-passage">{{ \App\Support\QuestionTextFormatter::format($question['passage']) }}</div>@endif
                <div class="external-attempt-stem">{{ \App\Support\QuestionTextFormatter::format($question['stem']) }}</div>
                @if($question['image_url'])<img class="external-question-image" src="{{ $question['image_url'] }}" alt="Question illustration" loading="lazy">@endif
                <div class="practice-options">
                    @foreach($question['options'] as $key => $option)
                        @php
                            $isAnswer = $submitted && $key === $question['correct_option'];
                            $isSelectedWrong = $submitted && $key === $question['selected'] && ! $question['is_correct'];
                        @endphp
                        <label class="practice-option {{ $isAnswer ? 'is-answer' : '' }} {{ $isSelectedWrong ? 'is-incorrect' : '' }}">
                            @if(! $submitted)<input type="radio" name="answers[{{ $index }}]" value="{{ $key }}" @checked($question['selected'] === $key)>@endif
                            <span class="practice-option-key">{{ $key }}</span><span>{{ \App\Support\QuestionTextFormatter::format($option) }}</span>
                            @if($isAnswer)<strong>Verified answer</strong>@elseif($isSelectedWrong)<strong>Your answer</strong>@endif
                        </label>
                    @endforeach
                </div>
                @if($question['attribution'] && ($question['attribution_url'] !== 'https://aloc.com.ng' || config('past_questions.providers.aloc.attribution_required', true)))<small class="external-attribution">@if($question['attribution_url'])<a href="{{ $question['attribution_url'] }}" target="_blank" rel="noopener noreferrer">{{ $question['attribution'] }}</a>@else{{ $question['attribution'] }}@endif</small>@endif
                @if($submitted && filled($question['explanation']))<div class="practice-explanation"><strong>Explanation</strong><div>{{ \App\Support\QuestionTextFormatter::format($question['explanation']) }}</div></div>@endif
                @if($submitted && ! $question['is_correct'] && ! $question['selected'])<p class="practice-unanswered">No answer selected. The verified answer is highlighted above.</p>@endif
            </article>
        @endforeach

        @unless($submitted)
            <div class="practice-submit-row"><span>{{ count($questions) }} scored questions. You can submit with unanswered questions.</span><button class="primary-button" type="submit">Submit answers</button></div>
        @endunless
    </form>
    <p class="practice-rights-note">The verified answer key is used for scoring. This temporary attempt expires automatically.</p>
@endsection
