<?php

namespace App\Services\Exams;

use App\Models\ExamAttempt;
use App\Models\ExamAttemptQuestion;
use App\Models\ExamSubject;
use App\Models\MockExamBlueprintSection;
use App\Models\User;
use App\Services\Practice\PracticeSessionService;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

final class MockExamService
{
    public function __construct(private readonly PracticeSessionService $questions) {}

    public function availableCount(int $examSubjectId, ?int $examYearId = null): int
    {
        return $this->questions->availableQuestions($examSubjectId, $examYearId)->count();
    }

    public function start(User $user, ExamSubject $subject, ?int $yearId, int $count, int $minutes): ExamAttempt
    {
        return DB::transaction(function () use ($user, $subject, $yearId, $count, $minutes): ExamAttempt {
            $selected = $this->questions->availableQuestions($subject->id, $yearId)->with('currentVersion')->inRandomOrder()->limit($count)->get();
            if ($selected->count() < $count) {
                throw ValidationException::withMessages(['question_count' => 'There are not enough rights-cleared questions for this paper. Choose a smaller paper or another subject.']);
            }
            $started = now();
            $attempt = ExamAttempt::query()->create([
                'user_id' => $user->id, 'exam_subject_id' => $subject->id, 'exam_year_id' => $yearId,
                'mode' => 'timed', 'duration_seconds' => $minutes * 60, 'status' => 'in_progress',
                'started_at' => $started, 'deadline_at' => $started->copy()->addMinutes($minutes),
            ]);
            foreach ($selected as $index => $question) {
                $attempt->questions()->create([
                    'question_id' => $question->id, 'question_version_id' => $question->current_version_id,
                    'position' => $index + 1, 'marks_available' => $question->marks ?? 1,
                ]);
            }
            return $attempt;
        });
    }

    public function startFromBlueprintSection(User $user, MockExamBlueprintSection $section, int $minutes, ?ExamAttempt $attempt = null): ExamAttempt
    {
        return DB::transaction(function () use ($user, $section, $minutes, $attempt): ExamAttempt {
            $selected = $this->questions->availableQuestions($section->exam_subject_id, $section->exam_year_id)
                ->with('currentVersion')->inRandomOrder()->limit($section->question_count)->get();
            if ($selected->count() < $section->question_count) {
                throw ValidationException::withMessages(['blueprint' => 'There are not enough rights-cleared questions for one section of this paper.']);
            }
            if ($attempt === null) {
                $started = now();
                $attempt = ExamAttempt::query()->create([
                    'user_id' => $user->id, 'exam_subject_id' => $section->exam_subject_id, 'exam_year_id' => $section->exam_year_id,
                    'mode' => 'blueprint', 'duration_seconds' => $minutes * 60, 'status' => 'in_progress',
                    'started_at' => $started, 'deadline_at' => $started->copy()->addMinutes($minutes),
                    'result_summary' => ['blueprint_section_id' => $section->id],
                ]);
                $position = 0;
            } else {
                if ((int) $attempt->user_id !== (int) $user->id || $attempt->status !== 'in_progress') {
                    throw ValidationException::withMessages(['blueprint' => 'This paper cannot be extended.']);
                }
                $position = (int) $attempt->questions()->max('position');
            }
            foreach ($selected as $question) {
                $position++;
                $attempt->questions()->create([
                    'question_id' => $question->id, 'question_version_id' => $question->current_version_id,
                    'position' => $position, 'marks_available' => $question->marks ?? 1,
                ]);
            }
            return $attempt->fresh();
        });
    }

    public function saveAnswer(ExamAttempt $attempt, int $attemptQuestionId, ?string $option): void
    {
        DB::transaction(function () use ($attempt, $attemptQuestionId, $option): void {
            $attempt = ExamAttempt::query()->whereKey($attempt->id)->lockForUpdate()->firstOrFail();
            if ($attempt->status !== 'in_progress' || now()->greaterThanOrEqualTo($attempt->deadline_at)) {
                throw ValidationException::withMessages(['attempt' => 'This exam is no longer accepting answers.']);
            }
            $item = $attempt->questions()->with('version.options')->whereKey($attemptQuestionId)->first();
            if (! $item) throw ValidationException::withMessages(['attempt' => 'That question is not part of this exam.']);
            if ($option !== null && ! $item->version->options->contains('option_key', $option)) {
                throw ValidationException::withMessages(['answer' => 'Choose an option belonging to this question.']);
            }
            $item->response()->updateOrCreate([], [
                'response_payload' => $option === null ? null : ['option' => $option],
                'evaluation_status' => 'pending', 'answered_at' => $option === null ? null : now(),
            ]);
        });
    }

    public function submit(ExamAttempt $attempt, bool $automatic = false): ExamAttempt
    {
        $automatic = $automatic || now()->greaterThanOrEqualTo($attempt->deadline_at);
        return DB::transaction(function () use ($attempt, $automatic): ExamAttempt {
            $attempt = ExamAttempt::query()->whereKey($attempt->id)->lockForUpdate()->firstOrFail();
            if (in_array($attempt->status, ['submitted', 'auto_submitted'], true)) return $attempt;
            if ($attempt->status !== 'in_progress') throw ValidationException::withMessages(['attempt' => 'This exam cannot be submitted.']);
            $rows = $attempt->questions()->with(['question', 'version.source', 'version.options', 'version.answerKeys.source', 'response'])->get();
            $score = 0.0; $maximum = 0.0;
            foreach ($rows as $item) {
                $question = $item->question; $source = $item->version->source;
                if ($question->status !== 'published' || (int) $question->current_version_id !== (int) $item->question_version_id
                    || ! $source?->allows('display') || ! $source?->allows('practice')) {
                    if ($automatic) {
                        return $this->closeForReview($attempt);
                    }
                    throw ValidationException::withMessages(['attempt' => 'Question rights or publication changed during this exam. Your paper has been closed and referred for content review.']);
                }
                $key = $item->version->answerKeys->first(fn ($candidate) => $candidate->verification_status === 'verified' && ($candidate->source ?? $source)?->allows('answer_key'));
                if (! $key) {
                    if ($automatic) return $this->closeForReview($attempt);
                    throw ValidationException::withMessages(['attempt' => 'A verified answer key is no longer available. Your paper has been closed and referred for content review.']);
                }
                $answer = $item->response?->response_payload['option'] ?? null;
                $correct = $answer !== null && $answer === ($key->answer_payload['option'] ?? null);
                $marks = (float) ($item->marks_available ?? 1); $maximum += $marks; if ($correct) $score += $marks;
                $item->response()->updateOrCreate([], ['is_correct' => $correct, 'marks_awarded' => $correct ? $marks : 0, 'evaluation_status' => 'auto_graded', 'evaluated_at' => now()]);
            }
            $submittedAt = now();
            $attempt->forceFill([
                'status' => $automatic || $submittedAt->greaterThanOrEqualTo($attempt->deadline_at) ? 'auto_submitted' : 'submitted',
                'submitted_at' => $submittedAt, 'score' => $score, 'max_score' => $maximum,
                'percentage' => $maximum > 0 ? round($score / $maximum * 100, 2) : 0,
            ])->save();
            return $attempt->fresh();
        });
    }

    public function expireIfDue(ExamAttempt $attempt): ExamAttempt
    {
        if ($attempt->status === 'in_progress' && now()->greaterThanOrEqualTo($attempt->deadline_at)) return $this->submit($attempt, true);
        return $attempt;
    }

    private function closeForReview(ExamAttempt $attempt): ExamAttempt
    {
        $attempt->forceFill(['status' => 'expired', 'submitted_at' => now(), 'result_summary' => ['review_required' => true]])->save();
        return $attempt->fresh();
    }
}
