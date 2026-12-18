<?php

namespace App\Services\Questions;

use App\DataTransferObjects\ExternalQuestion;
use App\DataTransferObjects\ProviderFetchResult;
use App\DataTransferObjects\QuestionSearchCriteria;
use App\Models\PastQuestionSearchCache as CacheRecord;

final class PastQuestionSearchCache
{
    public function enabled(string $providerKey): bool
    {
        return (bool) config("past_questions.providers.{$providerKey}.enabled", false)
            && (bool) config("past_questions.providers.{$providerKey}.rights_approved", false)
            && (bool) config("past_questions.providers.{$providerKey}.database_cache_enabled", false)
            && (bool) config("past_questions.providers.{$providerKey}.database_cache_rights_approved", false);
    }

    public function get(string $providerKey, QuestionSearchCriteria $criteria): ?ProviderFetchResult
    {
        if (! $this->enabled($providerKey)) {
            return null;
        }

        $record = CacheRecord::query()
            ->where('provider_key', $providerKey)
            ->where('criteria_hash', $this->criteriaHash($criteria))
            ->where('expires_at', '>', now())
            ->first();

        if ($record === null) {
            return null;
        }

        $questions = [];
        foreach ($record->questions ?? [] as $question) {
            $normalized = $this->hydrateQuestion($question);
            if ($normalized === null) {
                $record->delete();

                return null;
            }
            $questions[] = $normalized;
        }

        return new ProviderFetchResult(questions: $questions);
    }

    public function put(string $providerKey, QuestionSearchCriteria $criteria, ProviderFetchResult $result): void
    {
        if (! $this->enabled($providerKey) || $result->hasMore) {
            return;
        }

        $hours = min(48, max(1, (int) config("past_questions.providers.{$providerKey}.database_cache_hours", 48)));
        $now = now();
        $hash = $this->criteriaHash($criteria);

        CacheRecord::query()->updateOrCreate(
            ['provider_key' => $providerKey, 'criteria_hash' => $hash],
            [
                'exam_type' => $criteria->examType,
                'subject' => $criteria->subject,
                'year' => $criteria->year,
                'country' => $criteria->country,
                'questions' => array_map(fn (ExternalQuestion $question): array => $this->serializeQuestion($question), $result->questions),
                'fetched_at' => $now,
                'expires_at' => $now->copy()->addHours($hours),
            ],
        );
    }

    public function prune(): int
    {
        $deleted = CacheRecord::query()->where('expires_at', '<=', now())->delete();
        foreach (array_keys((array) config('past_questions.providers', [])) as $providerKey) {
            if (! $this->enabled((string) $providerKey)) {
                $deleted += CacheRecord::query()->where('provider_key', $providerKey)->delete();
            }
        }

        return $deleted;
    }

    private function criteriaHash(QuestionSearchCriteria $criteria): string
    {
        return hash('sha256', json_encode([
            'exam_type' => $criteria->examType,
            'subject' => $criteria->subject,
            'year' => $criteria->year,
            'country' => $criteria->country,
            'limit' => $criteria->limit,
        ], JSON_THROW_ON_ERROR));
    }

    private function serializeQuestion(ExternalQuestion $question): array
    {
        return [
            'provider' => $question->provider,
            'external_id' => $question->externalId,
            'stem' => $question->stem,
            'options' => $question->options,
            'correct_option' => $question->correctOption,
            'exam_type' => $question->examType,
            'subject' => $question->subject,
            'year' => $question->year,
            'passage' => $question->passage,
            'country' => $question->country,
            'source_name' => $question->sourceName,
            'attribution' => $question->attribution,
            'explanation' => $question->explanation,
            'image_url' => $question->imageUrl,
            'institution' => $question->institution,
        ];
    }

    private function hydrateQuestion(mixed $question): ?ExternalQuestion
    {
        if (! is_array($question)
            || ! is_string($question['provider'] ?? null)
            || ! is_string($question['external_id'] ?? null)
            || ! is_string($question['stem'] ?? null)
            || ! is_array($question['options'] ?? null)
        ) {
            return null;
        }

        foreach ($question['options'] as $key => $value) {
            if (! is_string($key) || ! is_string($value)) {
                return null;
            }
        }

        return new ExternalQuestion(
            provider: $question['provider'],
            externalId: $question['external_id'],
            stem: $question['stem'],
            options: $question['options'],
            correctOption: is_string($question['correct_option'] ?? null) ? $question['correct_option'] : null,
            examType: is_string($question['exam_type'] ?? null) ? $question['exam_type'] : null,
            subject: is_string($question['subject'] ?? null) ? $question['subject'] : null,
            year: is_numeric($question['year'] ?? null) ? (int) $question['year'] : null,
            passage: is_string($question['passage'] ?? null) ? $question['passage'] : null,
            country: is_string($question['country'] ?? null) ? $question['country'] : null,
            sourceName: is_string($question['source_name'] ?? null) ? $question['source_name'] : null,
            attribution: is_string($question['attribution'] ?? null) ? $question['attribution'] : null,
            explanation: is_string($question['explanation'] ?? null) ? $question['explanation'] : null,
            imageUrl: is_string($question['image_url'] ?? null) ? $question['image_url'] : null,
            institution: is_string($question['institution'] ?? null) ? $question['institution'] : null,
        );
    }
}
