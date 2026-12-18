<?php

namespace App\Services\Practice;

use App\Models\ExamSubject;
use App\Models\PracticeResponse;
use App\Models\PracticeSession;
use App\Models\PracticeSessionQuestion;
use App\Models\Question;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Carbon;
use Illuminate\Validation\ValidationException;

final class PracticeSessionService
{
    public function abandonExpiredSessions(?Carbon $cutoff = null): int
    {
        $cutoff ??= now()->subDays(14);

        return PracticeSession::query()
            ->where('status', 'in_progress')
            ->where('started_at', '<=', $cutoff)
            ->update([
                'status' => 'abandoned',
                'updated_at' => now(),
            ]);
    }

    public function availableQuestions(int $examSubjectId, ?int $examYearId = null, ?int $topicId = null, ?string $questionType = null, ?string $search = null)
    {
        return $this->availableQuestionsInExamSubjects([$examSubjectId], $examYearId, $topicId, $questionType, $search);
    }

    /** @param list<int> $examSubjectIds */
    public function availableQuestionsInExamSubjects(array $examSubjectIds, ?int $examYearId = null, ?int $topicId = null, ?string $questionType = null, ?string $search = null)
    {
        return Question::query()
            ->where('status', 'published')
            ->whereIn('exam_subject_id', $examSubjectIds)
            ->where('question_type', $questionType ?? 'single_choice')
            ->when(($questionType ?? 'single_choice') === 'theory', fn ($query) => $query->whereHas('examSubject.exam.examBody', fn ($body) => $body->where('code', '!=', 'JAMB')))
            ->when($examYearId, fn ($query) => $query->where('exam_year_id', $examYearId))
            ->when($topicId, fn ($query) => $query->whereHas('topics', fn ($topics) => $topics->whereKey($topicId)->where('status', 'active')))
            ->when(filled($search), fn ($query) => $query->whereHas('currentVersion', fn ($version) => $version
                ->where('stem', 'like', '%'.$search.'%')
                ->orWhereHas('options', fn ($options) => $options->where('option_text', 'like', '%'.$search.'%'))))
            ->whereHas('examSubject', fn ($query) => $query->where('status', 'active')
                ->whereHas('subject', fn ($subject) => $subject->where('status', 'active'))
                ->whereHas('exam', fn ($exam) => $exam->where('status', 'active')))
            ->whereHas('currentVersion.source', fn ($source) => $source
                ->whereIn('rights_status', ['licensed', 'permission_granted', 'public_domain_confirmed'])
                ->whereJsonContains('permitted_uses', 'display')
                ->whereJsonContains('permitted_uses', 'practice')
                ->where(fn ($query) => $query->whereNull('license_start_at')->orWhere('license_start_at', '<=', now()))
                ->where(fn ($query) => $query->whereNull('license_end_at')->orWhere('license_end_at', '>', now())))
            ->whereHas('currentVersion.answerKeys', fn ($keys) => $keys->where('verification_status', 'verified')
                ->where(fn ($source) => $source->whereHas('source', fn ($rights) => $rights
                    ->whereIn('rights_status', ['licensed', 'permission_granted', 'public_domain_confirmed'])
                    ->whereJsonContains('permitted_uses', 'answer_key')
                    ->where(fn ($query) => $query->whereNull('license_start_at')->orWhere('license_start_at', '<=', now()))
                    ->where(fn ($query) => $query->whereNull('license_end_at')->orWhere('license_end_at', '>', now())))
                    ->orWhere(fn ($query) => $query->whereNull('source_id')->whereHas('version.source', fn ($rights) => $rights
                        ->whereIn('rights_status', ['licensed', 'permission_granted', 'public_domain_confirmed'])
                        ->whereJsonContains('permitted_uses', 'answer_key')
                        ->where(fn ($check) => $check->whereNull('license_start_at')->orWhere('license_start_at', '<=', now()))
                        ->where(fn ($check) => $check->whereNull('license_end_at')->orWhere('license_end_at', '>', now()))))));
    }

    public function start(User $user, ExamSubject $examSubject, ?int $examYearId, int $count, ?int $topicId = null, ?string $questionType = null, ?string $search = null): PracticeSession
    {
        return DB::transaction(function () use ($user, $examSubject, $examYearId, $count, $topicId, $questionType, $search): PracticeSession {
            $questions = $this->availableQuestions($examSubject->id, $examYearId, $topicId, $questionType, $search)
                ->with('currentVersion')->inRandomOrder()->limit($count)->get();

            if ($questions->isEmpty()) {
                throw ValidationException::withMessages(['exam_subject_id' => 'There are no published questions with current practice rights for that selection.']);
            }

            $session = PracticeSession::query()->create([
                'user_id' => $user->id,
                'exam_subject_id' => $examSubject->id,
                'session_type' => $examYearId ? 'year' : 'custom',
                'filters' => ['exam_year_id' => $examYearId, 'topic_id' => $topicId, 'question_type' => $questionType, 'search' => $search],
                'question_count' => $questions->count(),
                'status' => 'in_progress',
                'started_at' => now(),
            ]);

            foreach ($questions as $index => $question) {
                $session->questions()->create([
                    'question_id' => $question->id,
                    'question_version_id' => $question->current_version_id,
                    'position' => $index + 1,
                    'marks_available' => $question->marks,
                ]);
            }

            return $session;
        });
    }

    public function submit(PracticeSession $session, array $answers): PracticeSession
    {
        return $this->submitResponses($session, $answers, false);
    }

    public function submitOffline(PracticeSession $session, array $answers): PracticeSession
    {
        return $this->submitResponses($session, $answers, true);
    }

    private function submitResponses(PracticeSession $session, array $answers, bool $requireOfflineRights): PracticeSession
    {
        return DB::transaction(function () use ($session, $answers, $requireOfflineRights): PracticeSession {
            $session = PracticeSession::query()->whereKey($session->id)->lockForUpdate()->firstOrFail();
            if ($session->status !== 'in_progress') {
                throw ValidationException::withMessages(['session' => 'This practice session has already been submitted.']);
            }

            $items = $session->questions()->with(['version.options', 'version.answerKeys.source', 'version.source'])->get();
            foreach ($items as $item) {
                $question = $item->question()->firstOrFail();
                $currentSource = $item->version->source;
                if ($question->status !== 'published' || $question->current_version_id !== $item->question_version_id || ! $currentSource?->allows('display') || ! $currentSource?->allows('practice')) {
                    throw ValidationException::withMessages(['session' => 'Question rights or publication changed during this session. Please return to practice and start a new set.']);
                }
                if ($requireOfflineRights && ($question->question_type !== 'single_choice' || ! $currentSource?->allows('offline'))) {
                    throw ValidationException::withMessages(['session' => 'Offline-use rights for this practice set are no longer available. Please reconnect and start a new set.']);
                }

                $submitted = $answers[(string) $item->id] ?? $answers[$item->id] ?? null;
                $answerKey = $item->version->answerKeys->first(fn ($key) => $key->verification_status === 'verified'
                    && ($key->source ?? $item->version->source)?->allows('answer_key'));
                if ($answerKey === null) {
                    throw ValidationException::withMessages(['session' => 'A verified answer key is no longer available for this question. Please start a new set.']);
                }

                if ($question->question_type === 'theory') {
                    if ($submitted !== null && (! is_string($submitted) || mb_strlen($submitted) > 20000)) {
                        throw ValidationException::withMessages(['answers' => 'Theory responses must be no longer than 20,000 characters.']);
                    }
                    PracticeResponse::query()->updateOrCreate(
                        ['practice_session_question_id' => $item->id],
                        [
                            'response_payload' => filled($submitted) ? ['text' => trim($submitted)] : null,
                            'is_correct' => null,
                            'marks_awarded' => null,
                            'answered_at' => filled($submitted) ? now() : null,
                            'evaluated_at' => null,
                        ],
                    );
                    continue;
                }

                $optionKeys = $item->version->options->pluck('option_key')->all();
                if ($submitted !== null && ! in_array($submitted, $optionKeys, true)) {
                    throw ValidationException::withMessages(['answers' => 'One or more selected options do not belong to this question.']);
                }

                $correctOption = $answerKey->answer_payload['option'] ?? null;
                $correct = $submitted !== null && $submitted === $correctOption;
                PracticeResponse::query()->updateOrCreate(
                    ['practice_session_question_id' => $item->id],
                    [
                        'response_payload' => $submitted === null ? null : ['option' => $submitted],
                        'is_correct' => $submitted === null ? false : $correct,
                        'marks_awarded' => $correct ? ($item->marks_available ?? 1) : 0,
                        'answered_at' => $submitted === null ? null : now(),
                        'evaluated_at' => now(),
                    ],
                );
            }

            $session->forceFill(['status' => 'submitted', 'submitted_at' => now()])->save();

            return $session->fresh();
        });
    }
}
