<?php

namespace App\Http\Controllers;

use App\Exceptions\AiTutorProviderException;
use App\Models\StudentQuiz;
use App\Models\StudentQuizParticipant;
use App\Services\Ai\TopicTutorService;
use App\Services\Quizzes\StudentQuizExpirationService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\View\View;

final class StudentQuizController
{
    public function index(Request $request): View
    {
        $this->touchPresence($request);
        return view('quizzes.index', [
            'idempotencyKey' => (string) Str::uuid(),
            'aiEnabled' => (bool) config('ai.enabled', false),
            'challenges' => StudentQuiz::query()->where('mode', 'challenge')->where('status', 'open')->where('expires_at', '>', now())
                ->where(fn ($query) => $query->whereNull('started_at')->orWhereHas('participants', fn ($players) => $players->where('user_id', $request->user()->id)->whereIn('status', ['joined', 'completed'])))
                ->with('creator')->withCount(['participants as players_count' => fn ($q) => $q->whereIn('status', ['joined', 'completed'])])
                ->with(['participants' => fn ($q) => $q->where('user_id', $request->user()->id)])
                ->latest()->limit(20)->get(),
            'myQuizzes' => StudentQuiz::query()->whereHas('participants', fn ($q) => $q->where('user_id', $request->user()->id)->whereIn('status', ['joined', 'completed']))
                ->with('creator')->latest()->limit(10)->get(),
        ]);
    }

    public function store(Request $request, TopicTutorService $tutor): RedirectResponse
    {
        $data = $request->validate([
            'topic' => ['required', 'string', 'min:3', 'max:160'],
            'question_count' => ['required', 'integer', 'min:3', 'max:30'],
            'duration_minutes' => ['required', 'integer', 'in:5,10,15,20,30,45,60,90,120'],
            'mode' => ['required', 'in:solo,challenge'],
            'idempotency_key' => ['required', 'uuid'],
        ]);
        if (! config('ai.enabled')) {
            return back()->withInput()->withErrors(['quiz' => 'Quizzes are temporarily unavailable. Please try again later.']);
        }

        try {
            $this->extendAiExecutionTime();
            $result = $tutor->generateStudentQuiz($request->user(), trim($data['topic']), (int) $data['question_count'], $data['idempotency_key']);
        } catch (AiTutorProviderException $exception) {
            report($exception);
            return back()->withInput()->withErrors(['quiz' => 'The quiz could not be created right now. Please try again.']);
        } catch (\Throwable $exception) {
            report($exception);
            return back()->withInput()->withErrors(['quiz' => 'The quiz could not be created right now. Please try again.']);
        }

        $mode = $data['mode'] === 'challenge' ? 'challenge' : 'solo';
        $quiz = DB::transaction(function () use ($request, $data, $result, $mode): StudentQuiz {
            $startedAt = $mode === 'solo' ? now() : null;
            $quiz = StudentQuiz::query()->create([
                'created_by' => $request->user()->id,
                'topic' => trim($data['topic']),
                'question_count' => (int) $data['question_count'],
                'duration_minutes' => (int) $data['duration_minutes'],
                'mode' => $mode,
                'status' => 'open',
                'expires_at' => ($startedAt ?? now())->addMinutes($mode === 'solo' ? (int) $data['duration_minutes'] : 30),
                'started_at' => $startedAt,
            ]);
            foreach ($result['validated_output'] as $index => $row) {
                $quiz->questions()->create(['position' => $index + 1, ...$row]);
            }
            $quiz->participants()->create([
                'user_id' => $request->user()->id, 'status' => 'joined', 'score' => 0, 'joined_at' => now(),
            ]);

            if ($mode === 'challenge') {
                $onlineUsers = \App\Models\User::query()->where('status', 'active')->where('id', '!=', $request->user()->id)
                    ->whereHas('roles', fn ($query) => $query->where('name', 'student'))
                    ->whereDoesntHave('roles', fn ($query) => $query->whereIn('name', ['administrator', 'content_editor', 'content_reviewer']))
                    ->where('last_seen_at', '>=', now()->subMinutes(2))->orderByDesc('last_seen_at')->limit(min(49, (int) $data['question_count'] - 1))->pluck('id');
                foreach ($onlineUsers as $userId) {
                    $quiz->participants()->create(['user_id' => $userId, 'status' => 'invited', 'invited_at' => now()]);
                }
            }
            return $quiz;
        });

        return redirect()->route('quizzes.show', $quiz->public_id)->with('status', $mode === 'challenge'
            ? 'Challenge created. Students who are online have been invited.' : 'Your free quiz is ready.');
    }

    public function show(Request $request, string $quiz, StudentQuizExpirationService $expiration): View|RedirectResponse
    {
        $quiz = StudentQuiz::query()->where('public_id', $quiz)->with(['creator', 'questions'])->withCount('responses')->firstOrFail();
        $participant = $quiz->participants()->where('user_id', $request->user()->id)->first();
        abort_unless($participant && in_array($participant->status, ['joined', 'completed'], true), 404);
        if ($quiz->expires_at->isPast() && $quiz->status === 'open') {
            $expiration->expire($quiz);
            $quiz->refresh()->load(['creator', 'questions'])->loadCount('responses');
            $participant->refresh();
        }
        if ($quiz->mode === 'solo' && $quiz->status === 'open' && $participant->status === 'joined') {
            $expiration->prepareSoloQuestion($quiz, $participant);
            $quiz->refresh()->load(['creator', 'questions'])->loadCount('responses');
            $participant->refresh();
        }
        if ($quiz->mode === 'challenge' && $quiz->status === 'open' && $quiz->started_at) {
            $expiration->prepareChallengeTurn($quiz);
            $quiz->load('questions');
        }
        $rankings = $this->rankings($quiz);
        $players = $quiz->participants()->whereIn('status', ['joined', 'completed'])->with('user:id,name')->orderBy('joined_at')->orderBy('id')->get();
        $currentQuestion = null;
        $currentTurnParticipant = null;
        $isCurrentTurn = false;
        $answeredCount = (int) $quiz->responses_count;
        if ($quiz->mode === 'challenge' && $quiz->status === 'open' && $quiz->started_at) {
            $currentQuestion = $quiz->questions->first(fn ($question) => ! $quiz->responses()->where('student_quiz_question_id', $question->id)->exists());
            if ($currentQuestion?->turn_expires_at && ! $currentQuestion->turn_expires_at->isFuture() && $expiration->timeoutChallengeTurn($quiz)) {
                return redirect()->route('quizzes.show', $quiz->public_id);
            }
            if ($currentQuestion && $players->isNotEmpty()) {
                $currentTurnParticipant = $players[((int) $currentQuestion->position - 1) % $players->count()];
                $isCurrentTurn = (int) $currentTurnParticipant->user_id === (int) $request->user()->id;
            }
        }
        if ($quiz->mode === 'solo' && $quiz->status === 'open' && $participant->status === 'joined') {
            $currentQuestion = $quiz->questions->firstWhere('position', (int) $participant->current_question_position);
        }
        $isLobby = $quiz->mode === 'challenge' && $quiz->status === 'open' && ! $quiz->started_at;
        $questionDeadline = $quiz->mode === 'solo' ? $participant->question_expires_at : $currentQuestion?->turn_expires_at;
        $shouldPoll = $isLobby || ($quiz->mode === 'challenge' && $quiz->status === 'open' && ! $isCurrentTurn);
        return view('quizzes.show', compact('quiz', 'participant', 'rankings', 'players', 'currentQuestion', 'currentTurnParticipant', 'isCurrentTurn', 'answeredCount', 'isLobby', 'shouldPoll', 'questionDeadline'));
    }

    public function start(Request $request, string $quiz, StudentQuizExpirationService $expiration): RedirectResponse
    {
        $quiz = StudentQuiz::query()->where('public_id', $quiz)->where('mode', 'challenge')
            ->where('created_by', $request->user()->id)->where('status', 'open')->whereNull('started_at')->where('expires_at', '>', now())->firstOrFail();
        DB::transaction(function () use ($quiz, $expiration): void {
            $locked = StudentQuiz::query()->whereKey($quiz->id)->lockForUpdate()->firstOrFail();
            if ($locked->started_at || $locked->status !== 'open') return;
            $players = $locked->participants()->where('status', 'joined')->count();
            if ($players < 2) {
                throw \Illuminate\Validation\ValidationException::withMessages(['players' => 'At least two students must join before the challenge can start.']);
            }
            $locked->participants()->where('status', 'invited')->update(['status' => 'declined', 'updated_at' => now()]);
            $locked->participants()->where('status', 'joined')->whereNull('score')->update(['score' => 0, 'updated_at' => now()]);
            $startedAt = now();
            $locked->forceFill(['started_at' => $startedAt, 'expires_at' => $startedAt->copy()->addMinutes($locked->duration_minutes)])->save();
            $firstQuestion = $locked->questions()->where('position', 1)->first();
            $firstQuestion?->forceFill(['turn_expires_at' => $expiration->questionDeadline($locked)])->save();
        });
        return redirect()->route('quizzes.show', $quiz->public_id)->with('status', 'Challenge started. Students will answer one question per turn.');
    }

    public function respond(Request $request, string $quiz): RedirectResponse
    {
        $data = $request->validate(['response' => ['required', 'in:join,reject']]);
        $quiz = StudentQuiz::query()->where('public_id', $quiz)->where('mode', 'challenge')->where('status', 'open')->whereNull('started_at')->where('expires_at', '>', now())->firstOrFail();
        $participant = $quiz->participants()->where('user_id', $request->user()->id)->first();
        if ($data['response'] === 'reject') {
            abort_unless($participant?->status === 'invited', 404);
            $participant->forceFill(['status' => 'declined'])->save();
            return redirect()->route('quizzes.index')->with('status', 'Quiz invitation declined.');
        }
        if (! $participant) {
            abort_if($quiz->participants()->whereIn('status', ['invited', 'joined', 'completed'])->count() >= min(50, (int) $quiz->question_count), 409, 'This challenge is full.');
            $participant = $quiz->participants()->create(['user_id' => $request->user()->id, 'status' => 'invited', 'score' => 0, 'invited_at' => now()]);
        }
        if ($participant->status === 'declined') {
            abort_if($quiz->participants()->whereIn('status', ['invited', 'joined', 'completed'])->count() >= min(50, (int) $quiz->question_count), 409, 'This challenge is full.');
        }
        abort_unless(in_array($participant->status, ['invited', 'declined'], true), 404);
        $participant->forceFill(['status' => 'joined', 'score' => $participant->score ?? 0, 'joined_at' => now()])->save();
        return redirect()->route('quizzes.show', $quiz->public_id)->with('status', 'You joined the quiz challenge.');
    }

    public function submit(Request $request, string $quiz): RedirectResponse
    {
        $mode = StudentQuiz::query()->where('public_id', $quiz)->value('mode');
        if ($mode === 'challenge') return $this->submitTurn($request, $quiz);
        return $this->submitSoloQuestion($request, $quiz);
    }

    private function submitSoloQuestion(Request $request, string $publicId): RedirectResponse
    {
        $data = $request->validate([
            'question_id' => ['required', 'integer'],
            'selected_option' => ['nullable', 'in:A,B,C,D'],
        ]);
        $quiz = StudentQuiz::query()->where('public_id', $publicId)->where('mode', 'solo')->where('status', 'open')->firstOrFail();
        if ($quiz->expires_at->isPast()) {
            app(StudentQuizExpirationService::class)->expire($quiz);
            return redirect()->route('quizzes.show', $quiz->public_id)->with('status', 'Time is up. Your score is ready.');
        }
        $participant = $quiz->participants()->where('user_id', $request->user()->id)->where('status', 'joined')->firstOrFail();
        $recorded = DB::transaction(function () use ($quiz, $participant, $data): bool {
            $lockedQuiz = StudentQuiz::query()->whereKey($quiz->id)->lockForUpdate()->firstOrFail();
            $lockedParticipant = StudentQuizParticipant::query()->whereKey($participant->id)->lockForUpdate()->firstOrFail();
            abort_unless($lockedQuiz->status === 'open' && $lockedParticipant->status === 'joined', 409, 'This quiz is no longer accepting answers.');
            $question = $lockedQuiz->questions()->where('position', $lockedParticipant->current_question_position)->first();
            abort_unless($question && (int) $question->id === (int) $data['question_id'], 409, 'The quiz has moved to another question. Refresh the page.');

            if (! $lockedParticipant->question_expires_at) {
                $lockedParticipant->forceFill(['question_expires_at' => app(StudentQuizExpirationService::class)->questionDeadline($lockedQuiz)])->save();
            }
            $previousDeadline = $lockedParticipant->question_expires_at->copy();
            $timedOut = ! $lockedParticipant->question_expires_at->isFuture();
            $choice = $timedOut ? '0' : ($data['selected_option'] ?? null);
            abort_unless($timedOut || $choice !== null, 422, 'Choose an answer before submitting.');

            $answers = $lockedParticipant->answers ?? [];
            $answers[(string) $question->id] = $choice;
            $nextPosition = (int) $lockedParticipant->current_question_position + 1;
            $score = (int) ($lockedParticipant->score ?? 0) + ($choice === $question->answer ? 1 : 0);
            $changes = ['answers' => $answers, 'score' => $score, 'current_question_position' => $nextPosition];

            if ($nextPosition > $lockedQuiz->question_count) {
                $changes['status'] = 'completed';
                $changes['completed_at'] = now();
                $changes['question_expires_at'] = null;
                $lockedQuiz->forceFill(['status' => 'completed', 'completed_at' => now()])->save();
            } else {
                $changes['question_expires_at'] = app(StudentQuizExpirationService::class)->questionDeadline($lockedQuiz, $timedOut ? $previousDeadline : null);
            }
            $lockedParticipant->forceFill($changes)->save();

            return ! $timedOut;
        });

        return redirect()->route('quizzes.show', $quiz->public_id)->with('status', $recorded
            ? 'Answer recorded. Here is your next question.'
            : 'Time ran out. This question was recorded as 0 and the quiz moved on.');
    }

    public function end(Request $request, string $quiz): RedirectResponse
    {
        $quiz = StudentQuiz::query()->where('public_id', $quiz)->where('mode', 'challenge')->where('created_by', $request->user()->id)->firstOrFail();
        if ($quiz->status === 'open') $this->completeQuiz($quiz);
        return redirect()->route('quizzes.show', $quiz->public_id)->with('status', 'Challenge ended. Final rankings are shown below.');
    }

    private function submitTurn(Request $request, string $publicId): RedirectResponse
    {
        $existingQuiz = StudentQuiz::query()->where('public_id', $publicId)->where('mode', 'challenge')->where('status', 'open')->firstOrFail();
        if ($existingQuiz->expires_at->isPast()) {
            app(StudentQuizExpirationService::class)->expire($existingQuiz);
            return redirect()->route('quizzes.show', $existingQuiz->public_id)->with('status', 'Time is up. Final scores are ready.');
        }
        $data = $request->validate([
            'question_id' => ['required', 'integer'],
            'selected_option' => ['nullable', 'in:A,B,C,D'],
        ]);
        $quiz = StudentQuiz::query()->where('public_id', $publicId)->where('mode', 'challenge')->where('status', 'open')
            ->whereNotNull('started_at')->where('expires_at', '>', now())->firstOrFail();
        $participant = $quiz->participants()->where('user_id', $request->user()->id)->where('status', 'joined')->firstOrFail();
        $feedback = DB::transaction(function () use ($quiz, $participant, $data): array {
            $lockedQuiz = StudentQuiz::query()->whereKey($quiz->id)->lockForUpdate()->firstOrFail();
            abort_unless($lockedQuiz->status === 'open' && $lockedQuiz->started_at && $lockedQuiz->expires_at->isFuture(), 409, 'This quiz is no longer accepting answers.');
            $players = $lockedQuiz->participants()->where('status', 'joined')->orderBy('joined_at')->orderBy('id')->get();
            $question = $lockedQuiz->questions()->whereDoesntHave('response')->orderBy('position')->first();
            abort_unless($question && (int) $question->id === (int) $data['question_id'], 409, 'The quiz has moved to another turn. Refresh the page.');
            $turnPlayer = $players[((int) $question->position - 1) % max(1, $players->count())] ?? null;
            abort_unless($turnPlayer && (int) $turnPlayer->id === (int) $participant->id, 403, 'It is another student’s turn.');
            $timedOut = $question->turn_expires_at && ! $question->turn_expires_at->isFuture();
            $choice = $timedOut ? '0' : ($data['selected_option'] ?? null);
            abort_unless($timedOut || $choice !== null, 422, 'Choose an answer before submitting.');
            $correct = $choice !== null && $question->answer === $choice;
            $quiz->responses()->create([
                'student_quiz_question_id' => $question->id,
                'student_quiz_participant_id' => $participant->id,
                'selected_option' => $choice,
                'is_correct' => $correct,
            ]);
            if ($correct) $participant->increment('score');
            $answers = $participant->answers ?? [];
            $answers[(string) $question->id] = $choice;
            $participant->forceFill(['answers' => $answers])->save();
            app(StudentQuizExpirationService::class)->startNextChallengeQuestion($lockedQuiz, (int) $question->position, $timedOut ? $question->turn_expires_at : null);
            return ['correct' => $correct, 'timed_out' => (bool) $timedOut];
        });
        $message = $feedback['timed_out']
            ? 'Time ran out. This question was recorded as 0 and moved to the next turn.'
            : ($feedback['correct'] ? 'Correct answer. Your point has been added.' : 'That answer was incorrect. Your turn has been recorded.');
        return redirect()->route('quizzes.show', $quiz->public_id)->with('turn_result', $message);
    }

    private function completeQuiz(StudentQuiz $quiz): void
    {
        $now = now();
        $quiz->participants()->where('status', 'joined')->update([
            'status' => 'completed', 'score' => DB::raw('COALESCE(score, 0)'), 'completed_at' => $now, 'updated_at' => $now,
        ]);
        $quiz->forceFill(['status' => 'completed', 'completed_at' => $now])->save();
    }

    public function invitations(Request $request): JsonResponse
    {
        $this->touchPresence($request);
        $invitations = StudentQuizParticipant::query()->where('user_id', $request->user()->id)->where('status', 'invited')
            ->whereHas('quiz', fn ($q) => $q->where('status', 'open')->where('expires_at', '>', now()))
            ->with(['quiz.creator'])->latest('invited_at')->limit(5)->get()
            ->map(fn ($item) => ['quiz' => $item->quiz->public_id, 'topic' => $item->quiz->topic, 'host' => $item->quiz->creator->name, 'count' => $item->quiz->question_count]);
        return response()->json(['invitations' => $invitations]);
    }

    public function presence(Request $request): JsonResponse
    {
        $this->touchPresence($request);
        return response()->json(['ok' => true]);
    }

    private function rankings(StudentQuiz $quiz): array
    {
        $participants = $quiz->participants()->where('status', 'completed')->with('user:id,name')->withCount([
            'responses as turns_count',
        ])->get()->sort(function ($left, $right): int {
            return ((int) $right->score <=> (int) $left->score) ?: ($left->completed_at <=> $right->completed_at);
        })->values();
        $rows = [];
        $previousScore = null;
        $rank = 0;
        foreach ($participants as $index => $participant) {
            $score = (int) $participant->score;
            $turns = (int) $participant->turns_count;
            $rate = $turns > 0 ? $score / $turns : 0;
            if ($score !== $previousScore) $rank = $index + 1;
            $previousScore = $score;
            $rows[] = ['rank' => $rank, 'name' => $participant->user->name, 'score' => $score, 'turns' => $turns, 'percentage' => $turns > 0 ? (int) round($rate * 100) : 0,
                'completed_at' => $participant->completed_at, 'is_current_user' => (int) $participant->user_id === (int) auth()->id()];
        }
        return $rows;
    }

    private function touchPresence(Request $request): void
    {
        $user = $request->user();
        if (! $user->last_seen_at || $user->last_seen_at->lt(now()->subSeconds(30))) {
            $user->forceFill(['last_seen_at' => now()])->saveQuietly();
        }
    }

    private function extendAiExecutionTime(): void
    {
        if (! function_exists('set_time_limit')) return;
        $current = (int) ini_get('max_execution_time');
        if ($current > 0) set_time_limit(max($current, (int) config('services.groq.timeout', 45) + 15));
    }
}
