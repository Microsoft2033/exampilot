<?php

namespace App\Http\Controllers;

use App\DataTransferObjects\SyllabusCriteria;
use App\DataTransferObjects\SyllabusResult;
use App\DataTransferObjects\SyllabusTopic;
use App\Services\Questions\PastQuestionProviderRegistry;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\View\View;

final class SyllabusController
{
    public function index(Request $request, PastQuestionProviderRegistry $providers): View
    {
        $data = $request->validate([
            'exam_type' => ['nullable', 'string', 'in:jamb,waec,neco,post_utme,university'],
            'subject' => ['nullable', 'string', 'max:80'],
        ]);

        $hasFilters = filled($data['exam_type'] ?? null) || filled($data['subject'] ?? null);

        $topics = [];
        $errors = [];
        $attributions = [];
        $activeSourceCount = count($providers->syllabusKeys());

        if ($hasFilters) {
            $criteria = new SyllabusCriteria(
                examType: $data['exam_type'] ?? null,
                subject: isset($data['subject']) ? trim($data['subject']) : null,
            );

            $cached = Cache::remember(
                $this->cacheKey($criteria),
                now()->addMinutes((int) config('past_questions.external_syllabus_cache_minutes', 60)),
                static fn (): array => $providers->syllabusAll($criteria),
            );

            $errors = is_array($cached['errors'] ?? null) ? $cached['errors'] : [];

            $results = is_array($cached['results'] ?? null) ? $cached['results'] : [];
            foreach ($results as $providerKey => $result) {
                if (! $result instanceof SyllabusResult) {
                    continue;
                }
                if (filled($result->attribution)
                    && ($providerKey !== 'aloc' || config('past_questions.providers.aloc.attribution_required', true))) {
                    $attributions[] = (string) $result->attribution;
                }
                foreach ($result->topics as $topic) {
                    if ($topic instanceof SyllabusTopic) {
                        $topics[] = [
                            'title' => $topic->title,
                            'description' => $topic->description,
                            'objectives' => $topic->objectives,
                            'subtopics' => array_map(
                                static fn (SyllabusTopic $subtopic): array => [
                                    'title' => $subtopic->title,
                                    'description' => $subtopic->description,
                                    'objectives' => $subtopic->objectives,
                                ],
                                array_filter($topic->subtopics, static fn (mixed $subtopic): bool => $subtopic instanceof SyllabusTopic),
                            ),
                            'exam_type' => $topic->examType,
                            'subject' => $topic->subject,
                        ];
                    }
                }
            }
        }

        return view('syllabus.index', [
            'examType' => $data['exam_type'] ?? '',
            'subject' => $data['subject'] ?? '',
            'hasFilters' => $hasFilters,
            'topics' => $topics,
            'providerErrors' => $errors,
            'hasSearchIssues' => $hasFilters && (count($errors) > 0 || $activeSourceCount === 0),
            'activeSourceCount' => $activeSourceCount,
            'attribution' => count($attributions) > 0 ? implode(' · ', array_unique($attributions)) : null,
        ]);
    }

    private function cacheKey(SyllabusCriteria $criteria): string
    {
        return 'syllabus-outline:'.md5(json_encode([
            'exam_type' => $criteria->examType,
            'subject' => $criteria->subject,
        ]) ?: 'empty');
    }
}
