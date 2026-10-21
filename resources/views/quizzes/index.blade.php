@extends('layouts.workspace')

@section('title', 'Student Quizzes')

@section('content')
    <div class="page-heading quiz-arena-heading"><div><h1>Quiz Arena</h1><p>Create a free quiz for yourself or challenge students who are online.</p></div><button class="admin-outline-button" type="button" data-enable-quiz-notifications>Enable quiz alerts</button></div>
    @if ($errors->has('quiz')) <div class="ai-tutor-error" role="alert">{{ $errors->first('quiz') }}</div> @endif
    <section class="panel quiz-create-panel">
        <div class="ai-tutor-panel-heading"><span class="ai-tutor-mark" aria-hidden="true">?</span><div><h2>Start a quiz</h2><p>Choose a topic, question count, and time limit. Your quiz is scored when you finish or time runs out.</p></div></div>
        <form class="quiz-create-form" method="POST" action="{{ route('quizzes.store') }}">
            @csrf <input type="hidden" name="idempotency_key" value="{{ $idempotencyKey }}">
            <label for="quiz-topic">Subject or topic</label>
            <input id="quiz-topic" name="topic" value="{{ old('topic') }}" maxlength="160" placeholder="For example: quadratic equations" required @disabled(!$aiEnabled)>
            @error('topic') <span class="field-error">{{ $message }}</span> @enderror
            <label for="quiz-count">Number of questions <span>(3 to 30)</span></label>
            <input id="quiz-count" type="number" name="question_count" min="3" max="30" value="{{ old('question_count', 5) }}" required @disabled(!$aiEnabled)>
            @error('question_count') <span class="field-error">{{ $message }}</span> @enderror
            <label for="quiz-duration">Time limit</label>
            <select id="quiz-duration" name="duration_minutes" required @disabled(!$aiEnabled)>
                @foreach([5, 10, 15, 20, 30, 45, 60, 90, 120] as $minutes)
                    <option value="{{ $minutes }}" @selected((int) old('duration_minutes', 15) === $minutes)>{{ $minutes }} minutes</option>
                @endforeach
            </select>
            @error('duration_minutes') <span class="field-error">{{ $message }}</span> @enderror
            <label for="quiz-mode">Quiz type</label>
            <select id="quiz-mode" name="mode" required @disabled(!$aiEnabled)>
                <option value="solo" @selected(old('mode', 'solo') === 'solo')>Solo quiz</option>
                <option value="challenge" @selected(old('mode') === 'challenge')>Challenge students online</option>
            </select>
            <div class="quiz-create-actions"><span>Free for every student. Challenge invitations go to students currently online.</span><button class="primary-button" type="submit" @disabled(!$aiEnabled)>Generate quiz</button></div>
            @unless($aiEnabled) <p class="ai-tutor-notice">Quizzes are temporarily unavailable.</p> @endunless
        </form>
    </section>

    <section class="quiz-list-section">
        <div class="section-title-row"><div><h2>Live challenges</h2><p>Join a challenge before the host starts. Group questions rotate between students.</p></div><span class="panel-count">{{ $challenges->count() }} live</span></div>
        <div class="quiz-card-grid">
            @forelse($challenges as $challenge)
                @php($myEntry = $challenge->participants->firstWhere('user_id', auth()->id()))
                <article class="panel quiz-list-card"><span class="quiz-live-tag">{{ $challenge->started_at ? 'LIVE' : 'LOBBY' }}</span><h3>{{ $challenge->topic }}</h3><p>{{ $challenge->question_count }} questions · hosted by {{ $challenge->creator->name }}</p><small>{{ $challenge->players_count }} {{ \Illuminate\Support\Str::plural('player', $challenge->players_count) }} joined</small>
                    @if($myEntry && in_array($myEntry->status, ['joined', 'completed'], true))
                        <a class="admin-outline-button" href="{{ route('quizzes.show', $challenge->public_id) }}">Open challenge</a>
                    @else
                        <form method="POST" action="{{ route('quizzes.respond', $challenge->public_id) }}">@csrf<input type="hidden" name="response" value="join"><button class="primary-button" type="submit">Join challenge</button></form>
                    @endif
                </article>
            @empty
                <div class="panel quiz-empty"><strong>No live challenges right now</strong><p>Create a challenge and students who are online will receive an invitation.</p></div>
            @endforelse
        </div>
    </section>

    @if($myQuizzes->isNotEmpty())
        <section class="quiz-list-section"><div class="section-title-row"><div><h2>Recent quizzes</h2><p>Return to your quiz or review completed rankings.</p></div></div>
            <div class="quiz-card-grid">
                @foreach($myQuizzes as $quiz)
                    <a class="panel quiz-list-card quiz-recent-card" href="{{ route('quizzes.show', $quiz->public_id) }}"><span class="quiz-status-tag">{{ $quiz->status === 'open' ? 'In progress' : 'Completed' }}</span><h3>{{ $quiz->topic }}</h3><p>{{ $quiz->question_count }} questions | {{ $quiz->duration_minutes }} minutes | {{ $quiz->mode === 'challenge' ? 'Challenge' : 'Solo quiz' }}</p><small>{{ $quiz->created_at->diffForHumans() }}</small></a>
                @endforeach
            </div>
        </section>
    @endif
@endsection
