<?php

namespace App\Http\Controllers;

use App\Models\ExamBody;
use App\Services\Questions\PastQuestionProviderRegistry;
use Illuminate\View\View;

class ExamCatalogueController
{
    public function index(): View
    {
        $examBodies = ExamBody::query()
            ->where('status', 'active')
            ->with(['exams' => fn ($query) => $query
                ->where('status', 'active')
                ->withCount('subjects')])
            ->orderBy('name')
            ->get();

        return view('exams.index', compact('examBodies'));
    }

    public function show(ExamBody $examBody, string $examCode, PastQuestionProviderRegistry $providers): View
    {
        abort_unless($examBody->status === 'active', 404);

        $exam = $examBody->exams()
            ->where('code', strtoupper($examCode))
            ->where('status', 'active')
            ->firstOrFail();

        $practiceExamType = match (strtolower($examBody->code)) {
            'jamb', 'utme' => 'jamb',
            'waec', 'wassce' => 'waec',
            'neco' => 'neco',
            default => null,
        };
        $providerSubjects = $practiceExamType === null ? [] : $providers->subjectCatalog($practiceExamType);
        $providerSubjects = array_values(array_filter($providerSubjects, static function (array $subject) use ($practiceExamType): bool {
            if ($practiceExamType === null) {
                return false;
            }

            $supportedTypes = array_map(
                static fn (mixed $type): string => is_string($type) ? strtolower(str_replace(['-', '_', ' '], '', $type)) : '',
                $subject['exam_types'] ?? [],
            );
            $acceptedTypes = match ($practiceExamType) {
                'jamb' => ['jamb', 'utme'],
                'waec' => ['waec', 'wassce'],
                'neco' => ['neco'],
            };

            return $supportedTypes === [] || array_intersect($acceptedTypes, $supportedTypes) !== [];
        }));
        usort($providerSubjects, static fn (array $left, array $right): int => strcasecmp($left['display_name'], $right['display_name']));

        return view('exams.show', compact('examBody', 'exam', 'practiceExamType', 'providerSubjects'));
    }
}
