<?php

namespace App\Services\Questions;

use App\Models\ContentSource;
use App\Models\ExamSubject;
use App\Models\Question;
use App\Models\QuestionAnswerKey;
use App\Models\QuestionExplanation;
use App\Models\QuestionReview;
use App\Models\QuestionOption;
use App\Models\QuestionReport;
use App\Models\QuestionVersion;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use InvalidArgumentException;
use RuntimeException;

final class QuestionContentService
{
    /** Create a new immutable draft version and move the logical question into review. */
    public function createRevision(
        Question $question,
        ContentSource $source,
        User $author,
        string $stem,
        array $options,
        string $correctOption,
        string $changeSummary,
        ?string $explanation = null,
    ): QuestionVersion {
        if (trim($stem) === '' || trim($changeSummary) === '' || count($options) < 2) {
            throw new InvalidArgumentException('Question text, a change summary, and at least two options are required.');
        }

        $normalizedOptions = [];
        foreach ($options as $key => $value) {
            $optionKey = Str::upper(trim((string) $key));
            if ($value === null || (is_string($value) && trim($value) === '')) {
                continue;
            }
            if (! preg_match('/^[A-H]$/', $optionKey) || ! is_string($value) || isset($normalizedOptions[$optionKey])) {
                throw new InvalidArgumentException('Question options must have unique labels and non-empty text.');
            }
            $normalizedOptions[$optionKey] = trim($value);
        }
        if (count($normalizedOptions) < 2) {
            throw new InvalidArgumentException('At least two non-empty options are required.');
        }
        $correctOption = Str::upper(trim($correctOption));
        if (! array_key_exists($correctOption, $normalizedOptions)) {
            throw new InvalidArgumentException('The correct option must match one of the supplied option labels.');
        }

        return DB::transaction(function () use ($question, $source, $author, $stem, $normalizedOptions, $correctOption, $changeSummary, $explanation): QuestionVersion {
            $question = Question::query()->whereKey($question->id)->lockForUpdate()->firstOrFail();
            if (! in_array($question->status, ['published', 'blocked', 'retired'], true)) {
                throw new RuntimeException('Only a published, blocked, or retired question can receive a correction revision.');
            }

            $previous = $question->currentVersion()->firstOrFail();
            $version = $question->versions()->create([
                'version_number' => ((int) $question->versions()->max('version_number')) + 1,
                'stem' => trim($stem),
                'instructions' => $previous->instructions,
                'answer_format' => $previous->answer_format,
                'language_code' => $previous->language_code,
                'source_id' => $source->id,
                'source_page' => $previous->source_page,
                'source_reference' => $previous->source_reference,
                'content_fingerprint' => hash('sha256', Str::lower(trim($stem)).'|'.json_encode($normalizedOptions)),
                'change_summary' => trim($changeSummary),
                'previous_question_status' => $question->status,
                'created_by' => $author->id,
                'created_at' => now(),
            ]);

            $sortOrder = 0;
            foreach ($normalizedOptions as $key => $text) {
                $sortOrder++;
                QuestionOption::query()->create([
                    'question_version_id' => $version->id,
                    'option_key' => $key,
                    'option_text' => $text,
                    'sort_order' => $sortOrder,
                ]);
            }

            $version->answerKeys()->create([
                'answer_type' => 'option',
                'answer_payload' => ['option' => $correctOption],
                'verification_status' => 'unverified',
                'source_id' => $source->id,
            ]);
            if (filled($explanation)) {
                $version->explanations()->create([
                    'body' => trim($explanation),
                    'explanation_type' => 'editorial',
                    'verification_status' => 'unreviewed',
                    'created_by' => $author->id,
                ]);
            }

            $question->forceFill(['current_version_id' => $version->id, 'status' => 'in_review'])->save();

            QuestionReview::query()->create([
                'question_id' => $question->id,
                'question_version_id' => $version->id,
                'reviewer_id' => $author->id,
                'review_type' => 'correction',
                'decision' => 'submitted',
                'comments' => trim($changeSummary),
                'reviewed_at' => now(),
                'created_at' => now(),
            ]);

            return $version->load('options', 'answerKeys');
        });
    }

    public function rejectRevision(Question $question, User $reviewer, string $reason): Question
    {
        if (trim($reason) === '') {
            throw new InvalidArgumentException('A rejection reason is required.');
        }

        return DB::transaction(function () use ($question, $reviewer, $reason): Question {
            $question = Question::query()->whereKey($question->id)->lockForUpdate()
                ->with('currentVersion')->firstOrFail();
            $failedVersion = $question->currentVersion;

            if ($question->status !== 'in_review' || $failedVersion === null || $failedVersion->previous_question_status === null) {
                throw new RuntimeException('Only a correction revision under review can be rejected and rolled back.');
            }

            $previousVersion = $question->versions()
                ->where('version_number', '<', $failedVersion->version_number)
                ->orderByDesc('version_number')->first();
            if ($previousVersion === null) {
                throw new RuntimeException('The previous question version could not be found.');
            }

            $restoredStatus = $failedVersion->previous_question_status;
            if ($restoredStatus === 'published') {
                $previousVersion->load('source', 'answerKeys.source');
                $hasCurrentRights = $previousVersion->source?->allows('display')
                    && $previousVersion->source?->allows('practice');
                $hasVerifiedAnswer = $previousVersion->answerKeys->contains(fn ($answer) =>
                    $answer->verification_status === 'verified'
                    && $answer->verified_by !== null
                    && $answer->verified_at !== null
                    && ($answer->source ?? $previousVersion->source)?->allows('answer_key')
                );
                $hasOpenReports = QuestionReport::query()->where('question_id', $question->id)
                    ->whereIn('status', ['open', 'triaged'])->exists();

                if (! $hasCurrentRights || ! $hasVerifiedAnswer || $hasOpenReports) {
                    $restoredStatus = 'blocked';
                }
            }

            if (! in_array($restoredStatus, ['published', 'blocked', 'retired'], true)) {
                throw new RuntimeException('The previous question status is not eligible for restoration.');
            }

            $question->forceFill([
                'current_version_id' => $previousVersion->id,
                'status' => $restoredStatus,
            ])->save();

            QuestionReview::query()->create([
                'question_id' => $question->id,
                'question_version_id' => $failedVersion->id,
                'reviewer_id' => $reviewer->id,
                'review_type' => 'correction',
                'decision' => 'rejected',
                'comments' => trim($reason),
                'reviewed_at' => now(),
                'created_at' => now(),
            ]);

            return $question->fresh(['currentVersion.options']);
        });
    }

    /**
     * @param array{exam_year_id?: int|null, paper_code?: string|null, question_number?: string|null, question_type?: string, difficulty?: string|null, marks?: numeric-string|float|null} $attributes
     * @param array<string, string> $options
     */
    public function createDraft(
        ExamSubject $examSubject,
        ContentSource $source,
        User $author,
        array $attributes,
        string $stem,
        array $options,
        string $correctOption,
        array $topicIds = [],
        ?string $explanation = null,
    ): Question {
        if (trim($stem) === '' || count($options) < 2) {
            throw new InvalidArgumentException('A question stem and at least two options are required.');
        }

        $normalizedOptions = [];
        foreach ($options as $key => $value) {
            $optionKey = Str::upper(trim($key));
            if (! preg_match('/^[A-H]$/', $optionKey) || trim($value) === '' || isset($normalizedOptions[$optionKey])) {
                throw new InvalidArgumentException('Question options must have unique labels and non-empty text.');
            }
            $normalizedOptions[$optionKey] = trim($value);
        }

        $correctOption = Str::upper(trim($correctOption));
        if (! array_key_exists($correctOption, $normalizedOptions)) {
            throw new InvalidArgumentException('The correct option must match one of the supplied option labels.');
        }

        return DB::transaction(function () use ($examSubject, $source, $author, $attributes, $stem, $normalizedOptions, $correctOption, $topicIds, $explanation): Question {
            $question = Question::query()->create([
                'exam_subject_id' => $examSubject->id,
                'exam_year_id' => $attributes['exam_year_id'] ?? null,
                'paper_code' => $attributes['paper_code'] ?? null,
                'question_number' => $attributes['question_number'] ?? null,
                'question_type' => $attributes['question_type'] ?? 'single_choice',
                'difficulty' => $attributes['difficulty'] ?? null,
                'marks' => $attributes['marks'] ?? null,
                'status' => 'draft',
                'created_by' => $author->id,
            ]);

            $version = $question->versions()->create([
                'version_number' => 1,
                'stem' => trim($stem),
                'source_id' => $source->id,
                'content_fingerprint' => hash('sha256', Str::lower(trim($stem)).'|'.json_encode($normalizedOptions)),
                'created_by' => $author->id,
                'created_at' => now(),
            ]);

            $sortOrder = 0;
            foreach ($normalizedOptions as $key => $value) {
                $sortOrder++;
                $version->options()->create([
                    'option_key' => $key,
                    'option_text' => $value,
                    'sort_order' => $sortOrder,
                ]);
            }

            $version->answerKeys()->create([
                'answer_type' => 'option',
                'answer_payload' => ['option' => $correctOption],
                'verification_status' => 'unverified',
                'source_id' => $source->id,
            ]);

            $question->forceFill(['current_version_id' => $version->id])->save();
            if ($topicIds !== []) {
                $question->topics()->sync($topicIds);
            }
            if (filled($explanation)) {
                $version->explanations()->create([
                    'body' => trim($explanation),
                    'explanation_type' => 'editorial',
                    'verification_status' => 'unreviewed',
                    'created_by' => $author->id,
                ]);
            }

            return $question->load('currentVersion.options', 'currentVersion.answerKeys');
        });
    }

    /** Create a theory question draft with a sample answer and marking guidance. */
    public function createTheoryDraft(
        ExamSubject $examSubject,
        ContentSource $source,
        User $author,
        array $attributes,
        string $stem,
        string $sampleAnswer,
        string $markingNotes,
        array $acceptedAnswers = [],
        array $topicIds = [],
    ): Question {
        $examSubject->loadMissing('exam.examBody');
        if (strtoupper((string) $examSubject->exam?->examBody?->code) === 'JAMB') {
            throw new InvalidArgumentException('JAMB question-bank items must be objective questions.');
        }
        if (trim($stem) === '' || trim($sampleAnswer) === '' || trim($markingNotes) === '') {
            throw new InvalidArgumentException('Theory question text, sample answer, and marking notes are required.');
        }

        return DB::transaction(function () use ($examSubject, $source, $author, $attributes, $stem, $sampleAnswer, $markingNotes, $acceptedAnswers, $topicIds): Question {
            $question = Question::query()->create([
                'exam_subject_id' => $examSubject->id,
                'exam_year_id' => $attributes['exam_year_id'] ?? null,
                'paper_code' => $attributes['paper_code'] ?? null,
                'question_number' => $attributes['question_number'] ?? null,
                'question_type' => 'theory',
                'difficulty' => $attributes['difficulty'] ?? null,
                'marks' => $attributes['marks'] ?? null,
                'status' => 'draft',
                'created_by' => $author->id,
            ]);
            $version = $question->versions()->create([
                'version_number' => 1,
                'stem' => trim($stem),
                'instructions' => $attributes['instructions'] ?? null,
                'answer_format' => 'text',
                'source_id' => $source->id,
                'content_fingerprint' => hash('sha256', Str::lower(trim($stem))),
                'created_by' => $author->id,
                'created_at' => now(),
            ]);
            $version->answerKeys()->create([
                'answer_type' => 'text',
                'answer_payload' => ['sample_answer' => trim($sampleAnswer)],
                'accepted_answers' => array_values(array_filter(array_map('trim', $acceptedAnswers))),
                'marking_notes' => trim($markingNotes),
                'marks_available' => $attributes['marks'] ?? null,
                'verification_status' => 'unverified',
                'source_id' => $source->id,
            ]);
            $question->forceFill(['current_version_id' => $version->id])->save();
            if ($topicIds !== []) {
                $question->topics()->sync($topicIds);
            }

            return $question->load('currentVersion.answerKeys');
        });
    }

    public function submitForReview(Question $question): Question
    {
        if ($question->status !== 'draft') {
            throw new RuntimeException('Only draft questions can be submitted for review.');
        }

        $question->forceFill(['status' => 'in_review'])->save();

        return $question;
    }

    public function verifyAnswerKey(QuestionAnswerKey $answerKey, User $reviewer): QuestionAnswerKey
    {
        $answerKey->loadMissing('version.source', 'version.question');
        $source = $answerKey->source ?? $answerKey->version->source;

        if ($answerKey->version->question->status !== 'in_review'
            || (int) $answerKey->version->question->current_version_id !== (int) $answerKey->question_version_id) {
            throw new RuntimeException('Only the current question version under review can have its answer verified.');
        }
        if ((int) $answerKey->version->created_by === (int) $reviewer->id) {
            throw new RuntimeException('A different reviewer must verify this answer.');
        }

        if (! $source?->allows('answer_key')) {
            throw new RuntimeException('The answer-key source does not permit this use.');
        }

        return DB::transaction(function () use ($answerKey, $reviewer): QuestionAnswerKey {
            $answerKey->forceFill([
                'verification_status' => 'verified',
                'verified_by' => $reviewer->id,
                'verified_at' => now(),
            ])->save();

            QuestionReview::query()->create([
                'question_id' => $answerKey->version->question_id,
                'question_version_id' => $answerKey->question_version_id,
                'reviewer_id' => $reviewer->id,
                'review_type' => 'answer',
                'decision' => 'approved',
                'reviewed_at' => now(),
                'created_at' => now(),
            ]);

            return $answerKey->fresh();
        });
    }

    public function verifyExplanation(QuestionExplanation $explanation, User $reviewer): QuestionExplanation
    {
        $explanation->loadMissing('version.question', 'source');
        if ($explanation->version->question->status !== 'in_review') {
            throw new RuntimeException('Only explanations attached to a question under review can be verified.');
        }
        if ((int) $explanation->created_by === (int) $reviewer->id) {
            throw new RuntimeException('A different reviewer must verify this explanation.');
        }
        if ($explanation->verification_status === 'verified') {
            throw new RuntimeException('This explanation has already been verified.');
        }
        if ($explanation->source === null && $explanation->explanation_type !== 'editorial') {
            throw new RuntimeException('This explanation type requires an approved source reference.');
        }
        if ($explanation->source !== null && ! $explanation->source->allows('explanation')) {
            throw new RuntimeException('The explanation source does not permit this use.');
        }

        return DB::transaction(function () use ($explanation, $reviewer): QuestionExplanation {
            $explanation->forceFill([
                'verification_status' => 'verified',
                'reviewed_by' => $reviewer->id,
                'reviewed_at' => now(),
            ])->save();
            QuestionReview::query()->create([
                'question_id' => $explanation->version->question_id,
                'question_version_id' => $explanation->question_version_id,
                'reviewer_id' => $reviewer->id,
                'review_type' => 'explanation',
                'decision' => 'approved',
                'reviewed_at' => now(),
                'created_at' => now(),
            ]);

            return $explanation->fresh();
        });
    }

    public function retire(Question $question, User $reviewer, string $reason): Question
    {
        if (trim($reason) === '') {
            throw new InvalidArgumentException('A retirement reason is required.');
        }

        return DB::transaction(function () use ($question, $reviewer, $reason): Question {
            $question = Question::query()->whereKey($question->id)->lockForUpdate()->firstOrFail();
            if (! in_array($question->status, ['published', 'blocked'], true)) {
                throw new RuntimeException('Only a published or blocked question can be retired.');
            }

            $question->forceFill(['status' => 'retired'])->save();
            QuestionReview::query()->create([
                'question_id' => $question->id,
                'question_version_id' => $question->current_version_id,
                'reviewer_id' => $reviewer->id,
                'review_type' => 'content',
                'decision' => 'retired',
                'comments' => trim($reason),
                'reviewed_at' => now(),
                'created_at' => now(),
            ]);

            return $question->fresh();
        });
    }

    public function publish(Question $question, User $reviewer): Question
    {
        return DB::transaction(function () use ($question, $reviewer): Question {
            $question = Question::query()->whereKey($question->id)->lockForUpdate()
                ->with('currentVersion.source', 'currentVersion.answerKeys.source')->firstOrFail();
            $version = $question->currentVersion;

            if ($question->status !== 'in_review' || $version === null) {
                throw new RuntimeException('Only a question under review with a current version can be published.');
            }

            if (! $version->source?->allows('display') || ! $version->source?->allows('practice')) {
                throw new RuntimeException('The question source does not have current rights for display and practice.');
            }

            $verifiedAnswer = $version->answerKeys->first(fn ($answer) =>
                $answer->verification_status === 'verified'
                && $answer->verified_by !== null
                && $answer->verified_at !== null
                && ($answer->source ?? $version->source)?->allows('answer_key')
            );

            if ($verifiedAnswer === null) {
                throw new RuntimeException('A verified answer key with approved answer-key rights is required before publication.');
            }

            foreach (['content', 'rights'] as $type) {
                QuestionReview::query()->create([
                    'question_id' => $question->id,
                    'question_version_id' => $version->id,
                    'reviewer_id' => $reviewer->id,
                    'review_type' => $type,
                    'decision' => 'approved',
                    'reviewed_at' => now(),
                    'created_at' => now(),
                ]);
            }

            $question->forceFill(['status' => 'published', 'published_at' => now()])->save();

            return $question->fresh(['currentVersion.options']);
        });
    }
}
