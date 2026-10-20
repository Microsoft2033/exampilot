<?php

namespace App\Http\Controllers\Admin;

use App\Models\Question;
use Illuminate\Database\Query\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

final class QuestionQualityController
{
    public function index(Request $request): View
    {
        $duplicateFingerprints = DB::table('question_versions')
            ->select('content_fingerprint')
            ->whereNotNull('content_fingerprint')
            ->whereIn('id', function (Builder $query): void {
                $query->select('current_version_id')->from('questions')->whereNotNull('current_version_id');
            })
            ->groupBy('content_fingerprint')
            ->havingRaw('COUNT(*) > 1');

        $duplicates = Question::query()
            ->with(['examSubject.exam.examBody', 'examSubject.subject', 'currentVersion'])
            ->whereHas('currentVersion', fn ($query) => $query->whereIn('content_fingerprint', $duplicateFingerprints))
            ->orderBy('current_version_id')
            ->paginate(15, ['*'], 'duplicates_page')
            ->withQueryString();

        $incomplete = Question::query()
            ->with(['examSubject.exam.examBody', 'examSubject.subject', 'currentVersion', 'topics'])
            ->where(function ($query): void {
                $query->whereNull('exam_year_id')
                    ->orWhereNull('paper_code')
                    ->orWhereNull('question_number')
                    ->orWhereNull('current_version_id')
                    ->orWhereDoesntHave('currentVersion.source')
                    ->orWhereDoesntHave('topics');
            })
            ->latest()
            ->paginate(15, ['*'], 'incomplete_page')
            ->withQueryString();

        $incomplete->getCollection()->transform(function (Question $question): Question {
            $question->setAttribute('quality_issues', array_values(array_filter([
                $question->exam_year_id === null ? 'Exam year' : null,
                blank($question->paper_code) ? 'Paper code' : null,
                blank($question->question_number) ? 'Question number' : null,
                $question->currentVersion?->source_id === null ? 'Content source' : null,
                $question->topics->isEmpty() ? 'Topic' : null,
            ])));

            return $question;
        });

        return view('admin.content.questions.quality', [
            'duplicates' => $duplicates,
            'incomplete' => $incomplete,
            'duplicateGroupCount' => DB::query()->fromSub($duplicateFingerprints, 'duplicates')->count(),
            'incompleteCount' => Question::query()
                ->where(function ($query): void {
                    $query->whereNull('exam_year_id')
                        ->orWhereNull('paper_code')
                        ->orWhereNull('question_number')
                        ->orWhereNull('current_version_id')
                        ->orWhereDoesntHave('currentVersion.source')
                        ->orWhereDoesntHave('topics');
                })->count(),
        ]);
    }
}
