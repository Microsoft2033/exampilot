<?php

namespace App\Services\Quizzes;

use App\Models\StudentQuiz;
use App\Models\StudentQuizParticipant;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

final class StudentQuizExpirationService
{
    public function expireDue(): int
    {
        $count = 0;
        StudentQuiz::query()->where('status', 'open')->where('expires_at', '<=', now())
            ->orderBy('id')->chunkById(100, function ($quizzes) use (&$count): void {
                foreach ($quizzes as $quiz) {
                    if ($this->expire($quiz)) $count++;
                }
            });

        return $count + $this->advanceExpiredQuestions();
    }

    public function prepareSoloQuestion(StudentQuiz $quiz, StudentQuizParticipant $participant): void
    {
        DB::transaction(function () use ($quiz, $participant): void {
            $lockedQuiz = StudentQuiz::query()->whereKey($quiz->id)->lockForUpdate()->first();
            $lockedParticipant = StudentQuizParticipant::query()->whereKey($participant->id)->lockForUpdate()->first();
            if (! $lockedQuiz || ! $lockedParticipant || $lockedQuiz->status !== 'open' || $lockedParticipant->status !== 'joined') return;
            do {
                $this->advanceSoloQuestionIfDue($lockedQuiz, $lockedParticipant);
            } while ($lockedQuiz->status === 'open' && $lockedParticipant->status === 'joined' && $lockedParticipant->question_expires_at && ! $lockedParticipant->question_expires_at->isFuture());
        });
    }

    public function timeoutChallengeTurn(StudentQuiz $quiz): bool
    {
        return DB::transaction(function () use ($quiz): bool {
            $lockedQuiz = StudentQuiz::query()->whereKey($quiz->id)->lockForUpdate()->first();
            if (! $lockedQuiz || $lockedQuiz->mode !== 'challenge' || $lockedQuiz->status !== 'open' || $lockedQuiz->expires_at->isPast()) return false;
            $question = $lockedQuiz->questions()->whereDoesntHave('response')->orderBy('position')->first();
            if (! $question || ! $question->turn_expires_at || $question->turn_expires_at->isFuture()) return false;

            $players = $lockedQuiz->participants()->where('status', 'joined')->orderBy('joined_at')->orderBy('id')->get();
            $participant = $players[((int) $question->position - 1) % max(1, $players->count())] ?? null;
            if (! $participant) return false;

            $lockedQuiz->responses()->create([
                'student_quiz_question_id' => $question->id,
                'student_quiz_participant_id' => $participant->id,
                'selected_option' => '0',
                'is_correct' => false,
            ]);
            $this->startNextChallengeQuestion($lockedQuiz, (int) $question->position, $question->turn_expires_at);

            return true;
        });
    }

    public function prepareChallengeTurn(StudentQuiz $quiz): void
    {
        DB::transaction(function () use ($quiz): void {
            $lockedQuiz = StudentQuiz::query()->whereKey($quiz->id)->lockForUpdate()->first();
            if (! $lockedQuiz || $lockedQuiz->mode !== 'challenge' || $lockedQuiz->status !== 'open' || ! $lockedQuiz->started_at) return;
            $question = $lockedQuiz->questions()->whereDoesntHave('response')->orderBy('position')->first();
            if ($question && ! $question->turn_expires_at) {
                $question->forceFill(['turn_expires_at' => $this->questionDeadline($lockedQuiz)])->save();
            }
        });
    }

    public function advanceExpiredQuestions(): int
    {
        $advanced = 0;
        StudentQuiz::query()->where('status', 'open')->where('expires_at', '>', now())->orderBy('id')->chunkById(100, function ($quizzes) use (&$advanced): void {
            foreach ($quizzes as $quiz) {
                if ($quiz->mode === 'challenge') {
                    while ($this->timeoutChallengeTurn($quiz)) $advanced++;
                    continue;
                }

                $participants = $quiz->participants()->where('status', 'joined')->whereNotNull('question_expires_at')->where('question_expires_at', '<=', now())->get();
                foreach ($participants as $participant) {
                    DB::transaction(function () use ($quiz, $participant, &$advanced): void {
                        $lockedQuiz = StudentQuiz::query()->whereKey($quiz->id)->lockForUpdate()->first();
                        $lockedParticipant = StudentQuizParticipant::query()->whereKey($participant->id)->lockForUpdate()->first();
                        while ($lockedQuiz && $lockedParticipant && $lockedQuiz->status === 'open' && $lockedQuiz->expires_at->isFuture() && $lockedParticipant->status === 'joined' && $lockedParticipant->question_expires_at && ! $lockedParticipant->question_expires_at->isFuture()) {
                            $this->advanceSoloQuestionIfDue($lockedQuiz, $lockedParticipant);
                            $advanced++;
                        }
                    });
                }
            }
        });

        return $advanced;
    }

    public function expire(StudentQuiz $quiz): bool
    {
        return DB::transaction(function () use ($quiz): bool {
            $locked = StudentQuiz::query()->whereKey($quiz->id)->lockForUpdate()->first();
            if (! $locked || $locked->status !== 'open' || $locked->expires_at->isFuture()) return false;

            $participants = $locked->participants()->where('status', 'joined')->orderBy('joined_at')->orderBy('id')->get();
            $now = now();

            if ($locked->mode === 'solo') {
                $questions = $locked->questions()->get();
                foreach ($participants as $participant) {
                    $answers = $participant->answers ?? [];
                    foreach ($questions as $question) {
                        if (! array_key_exists((string) $question->id, $answers)) $answers[(string) $question->id] = '0';
                    }
                    $participant->forceFill(['answers' => $answers, 'score' => $this->scoreSoloAnswers($locked, $answers)])->save();
                }
            } elseif ($locked->started_at) {
                $players = $participants;
                foreach ($locked->questions()->get() as $question) {
                    if ($locked->responses()->where('student_quiz_question_id', $question->id)->exists()) continue;
                    $player = $players[((int) $question->position - 1) % max(1, $players->count())] ?? null;
                    if (! $player) continue;
                    $locked->responses()->create([
                        'student_quiz_question_id' => $question->id,
                        'student_quiz_participant_id' => $player->id,
                        'selected_option' => '0',
                        'is_correct' => false,
                    ]);
                }
            }

            foreach ($participants as $participant) {
                $participant->forceFill(['score' => $participant->score ?? 0, 'status' => 'completed', 'completed_at' => $now])->save();
            }

            $locked->participants()->where('status', 'invited')->update(['status' => 'declined', 'updated_at' => $now]);

            $locked->forceFill(['status' => 'completed', 'completed_at' => $now])->save();

            return true;
        });
    }

    public function startNextChallengeQuestion(StudentQuiz $quiz, int $answeredPosition, ?Carbon $startsAt = null): void
    {
        $next = $quiz->questions()->where('position', $answeredPosition + 1)->first();
        if (! $next) {
            $now = now();
            $quiz->participants()->where('status', 'joined')->update(['status' => 'completed', 'completed_at' => $now, 'updated_at' => $now]);
            $quiz->forceFill(['status' => 'completed', 'completed_at' => $now])->save();
            return;
        }

        $next->forceFill(['turn_expires_at' => $this->questionDeadline($quiz, $startsAt)])->save();
    }

    public function questionDeadline(StudentQuiz $quiz, ?Carbon $startsAt = null): Carbon
    {
        $candidate = ($startsAt?->copy() ?? now())->addSeconds(max(10, (int) floor($quiz->duration_minutes * 60 / max(1, $quiz->question_count))));
        return $candidate->greaterThan($quiz->expires_at) ? $quiz->expires_at->copy() : $candidate;
    }

    private function advanceSoloQuestionIfDue(StudentQuiz $quiz, StudentQuizParticipant $participant): void
    {
        if (! $participant->question_expires_at) {
            $participant->forceFill(['question_expires_at' => $this->questionDeadline($quiz)])->save();
            return;
        }
        if ($participant->question_expires_at->isFuture()) return;

        $answers = $participant->answers ?? [];
        $previousDeadline = $participant->question_expires_at->copy();
        $currentQuestion = $quiz->questions()->where('position', $participant->current_question_position)->first();
        if ($currentQuestion) $answers[(string) $currentQuestion->id] = 0;
        $nextPosition = (int) $participant->current_question_position + 1;
        $changes = ['answers' => $answers, 'current_question_position' => $nextPosition];
        if ($nextPosition > $quiz->question_count) {
            $changes['score'] = $this->scoreSoloAnswers($quiz, $answers);
            $changes['status'] = 'completed';
            $changes['completed_at'] = now();
            $changes['question_expires_at'] = null;
        } else {
            $changes['question_expires_at'] = $this->questionDeadline($quiz, $previousDeadline);
        }
        $participant->forceFill($changes)->save();

        if ($nextPosition > $quiz->question_count) {
            $quiz->forceFill(['status' => 'completed', 'completed_at' => now()])->save();
        }
    }

    public function scoreSoloAnswers(StudentQuiz $quiz, array $answers): int
    {
        $questions = $quiz->questions()->get();
        $score = 0;
        foreach ($questions as $question) {
            if (($answers[(string) $question->id] ?? null) === $question->answer) $score++;
        }
        return $score;
    }
}
