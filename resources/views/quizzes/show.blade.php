@extends('layouts.workspace')

@section('title', 'Quiz: '.$quiz->topic)

@section('head')
    @if($shouldPoll)<meta http-equiv="refresh" content="4">@endif
@endsection

@section('content')
    <div class="page-heading quiz-page-heading"><div><span class="quiz-status-tag">{{ $quiz->mode === 'challenge' ? ($isLobby ? 'Challenge lobby' : 'Group challenge') : 'Solo quiz' }}</span><h1>{{ $quiz->topic }}</h1><p>{{ $quiz->question_count }} questions | {{ $quiz->duration_minutes }} minutes | Created by {{ $quiz->creator->name }}</p></div><a class="admin-outline-button" href="{{ route('quizzes.index') }}">Quiz Arena</a></div>
    @if(session('status')) <div class="ai-tutor-notice" role="status">{{ session('status') }}</div> @endif
    @if(session('turn_result')) <div class="ai-tutor-notice" role="status">{{ session('turn_result') }}</div> @endif
    @if($quiz->status === 'open' && ! $isLobby)
        <p class="quiz-timer" data-quiz-remaining="{{ max(0, ($questionDeadline ?? $quiz->expires_at)->timestamp - now()->timestamp) }}" data-quiz-mode="{{ $quiz->mode }}"><strong>Time for this question:</strong> <span data-quiz-countdown>--:--</span></p>
    @endif

    @if($quiz->mode === 'challenge' && (int) $quiz->created_by === (int) auth()->id() && $quiz->status === 'open')
        <form class="quiz-end-form" method="POST" action="{{ route('quizzes.end', $quiz->public_id) }}">@csrf<button class="admin-outline-button" type="submit">End challenge and finalize rankings</button></form>
    @endif

    @if($isLobby)
        <section class="panel quiz-lobby-panel"><h2>Students in this challenge</h2><p>Players answer in join order, one question per turn. Everyone can see each question, but only the student taking that turn can answer.</p>
            @error('players') <p class="field-error">{{ $message }}</p> @enderror
            <ol class="quiz-lobby-list">@foreach($players as $player)<li><span>#{{ $loop->iteration }}</span><strong>{{ $player->user->name }} @if((int) $player->user_id === (int) auth()->id())<small>You</small>@endif</strong></li>@endforeach</ol>
            @if((int) $quiz->created_by === (int) auth()->id())
                @if($players->count() >= 2)
                    <form method="POST" action="{{ route('quizzes.start', $quiz->public_id) }}">@csrf<button class="primary-button" type="submit">Start group quiz</button></form>
                @else
                    <p class="quiz-waiting-note">Waiting for at least one more student to join. This page refreshes automatically.</p>
                @endif
            @else
                <p class="quiz-waiting-note">Waiting for {{ $quiz->creator->name }} to start the quiz. This page refreshes automatically.</p>
            @endif
        </section>
    @elseif($quiz->mode === 'challenge' && $quiz->status === 'open')
        @if($currentQuestion && $currentTurnParticipant)
            <section class="panel quiz-turn-panel">
                <div class="quiz-question-number">Question {{ $currentQuestion->position }} of {{ $quiz->question_count }} · {{ $answeredCount }} completed</div>
                <div class="quiz-question-text">{{ $currentQuestion->question }}</div>
                @if($isCurrentTurn)
                    <p class="quiz-turn-notice">It is your turn. Choose one answer to record your score.</p>
                    <form method="POST" action="{{ route('quizzes.submit', $quiz->public_id) }}" class="quiz-turn-form">
                        @csrf <input type="hidden" name="question_id" value="{{ $currentQuestion->id }}">
                        <div class="quiz-answer-options">
                            @foreach($currentQuestion->options as $key => $option)
                                <label><input type="radio" name="selected_option" value="{{ $key }}" required><strong>{{ $key }}</strong><span>{{ $option }}</span></label>
                            @endforeach
                        </div>
                        <button class="primary-button" type="submit">Submit my answer</button>
                    </form>
                @else
                    <div class="quiz-answer-options quiz-answer-options-disabled">
                        @foreach($currentQuestion->options as $key => $option)
                            <div><strong>{{ $key }}</strong><span>{{ $option }}</span></div>
                        @endforeach
                    </div>
                    <p class="quiz-waiting-note">{{ $currentTurnParticipant->user->name }} is answering this turn. Your answer controls will be available on your turn. This page refreshes automatically.</p>
                @endif
            </section>
        @else
            <section class="panel quiz-lobby-panel"><p class="quiz-waiting-note">Loading the next question and turn. This page refreshes automatically.</p></section>
        @endif
        <section class="panel quiz-turn-progress"><strong>Turn order</strong><div>@foreach($players as $player)<span class="{{ $currentTurnParticipant && $player->id === $currentTurnParticipant->id ? 'is-active-turn' : '' }}">{{ $player->user->name }}{{ (int) $player->user_id === (int) auth()->id() ? ' (you)' : '' }}</span>@endforeach</div></section>
    @elseif($quiz->mode === 'solo' && $participant->status === 'joined' && $quiz->status === 'open')
        <form class="quiz-play-form" method="POST" action="{{ route('quizzes.submit', $quiz->public_id) }}" data-quiz-question-form>
            @csrf
            <input type="hidden" name="question_id" value="{{ $currentQuestion->id }}">
            <article class="panel quiz-question-card"><div class="quiz-question-number">Question {{ $currentQuestion->position }} of {{ $quiz->question_count }}</div><div class="quiz-question-text">{{ $currentQuestion->question }}</div>
                <div class="quiz-answer-options">
                    @foreach($currentQuestion->options as $key => $option)
                        <label><input type="radio" name="selected_option" value="{{ $key }}" required><strong>{{ $key }}</strong><span>{{ $option }}</span></label>
                    @endforeach
                </div>
            </article>
            <div class="quiz-submit-row"><p>Submit before the question timer reaches zero.</p><button class="primary-button" type="submit">Submit answer</button></div>
        </form>
    @else
        @if($participant->status === 'completed')
            @php($myRank = collect($rankings)->firstWhere('is_current_user', true))
            <section class="panel quiz-result-summary"><span>Your score</span>
                @if($quiz->mode === 'challenge' && $myRank)
                    <strong>{{ $myRank['score'] }} / {{ $myRank['turns'] }}</strong><span>{{ $myRank['percentage'] }}% of your turns correct</span><span>Final rank: #{{ $myRank['rank'] }}</span>
                @else
                    <strong>{{ $participant->score }} / {{ $quiz->question_count }}</strong><span>{{ round(($participant->score / max(1, $quiz->question_count)) * 100) }}%</span>
                @endif
            </section>
        @endif
        @if($quiz->mode === 'challenge')
            <section class="panel quiz-ranking-panel"><div class="panel-heading"><div><h2>Final rankings</h2><p>Scores are based on each student's turns.</p></div></div>
                @if($rankings)
                    <ol class="quiz-ranking-list">@foreach($rankings as $row)<li class="{{ $row['is_current_user'] ? 'is-current-player' : '' }}"><span class="quiz-rank-number">#{{ $row['rank'] }}</span><strong>{{ $row['name'] }} @if($row['is_current_user'])<small>You</small>@endif</strong><span>{{ $row['score'] }} / {{ $row['turns'] }} · {{ $row['percentage'] }}%</span></li>@endforeach</ol>
                    @if($rankings[0]['rank'] === 1)<p class="quiz-winner-callout">Winner{{ count(array_filter($rankings, fn ($row) => $row['rank'] === 1)) > 1 ? 's' : '' }}: {{ collect($rankings)->where('rank', 1)->pluck('name')->join(', ') }}</p>@endif
                @else <p class="quiz-empty">No scores were recorded for this challenge.</p> @endif
            </section>
        @else
            <section class="panel quiz-ranking-panel"><h2>Quiz complete</h2><p>Your score is shown above. Start another quiz whenever you are ready.</p></section>
        @endif
        @if($participant->status === 'completed')
            <section class="quiz-review-section"><h2>Answer review</h2>@foreach($quiz->questions as $question)<article class="panel quiz-question-card"><div class="quiz-question-number">Question {{ $loop->iteration }}</div><div class="quiz-question-text">{{ $question->question }}</div><p><strong>Correct answer:</strong> {{ $question->answer }}. {{ $question->options[$question->answer] }}</p><p class="quiz-explanation">{{ $question->explanation }}</p></article>@endforeach</section>
        @endif
    @endif
    @if($quiz->status === 'open' && ! $isLobby)
    <script nonce="{{ Vite::cspNonce() }}">
        (() => {
            const timer = document.querySelector('[data-quiz-remaining]');
            const countdown = timer?.querySelector('[data-quiz-countdown]');
            if (!timer || !countdown) return;

            const deadline = performance.now() + Number(timer.dataset.quizRemaining) * 1000;
            const form = document.querySelector('[data-quiz-question-form]');
            let ended = false;

            const tick = () => {
                const remaining = Math.max(0, Math.ceil((deadline - performance.now()) / 1000));
                const minutes = Math.floor(remaining / 60).toString().padStart(2, '0');
                const seconds = (remaining % 60).toString().padStart(2, '0');
                const hours = Math.floor(remaining / 3600);
                countdown.textContent = hours ? `${hours}:${minutes}:${seconds}` : `${minutes}:${seconds}`;
                if (remaining > 0 || ended) return;
                ended = true;
                timer.classList.add('is-expired');
                if (form) form.submit();
                else window.location.reload();
            };

            tick();
            window.setInterval(tick, 1000);
        })();
    </script>
    @endif
@endsection
