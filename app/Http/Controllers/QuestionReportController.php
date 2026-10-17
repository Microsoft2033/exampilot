<?php

namespace App\Http\Controllers;

use App\Models\PracticeSession;
use App\Models\QuestionReport;
use App\Support\AccountActivity;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class QuestionReportController
{
    public function store(Request $request, PracticeSession $session, int $question): RedirectResponse
    {
        abort_unless((int) $session->user_id === (int) $request->user()->id, 404);
        abort_unless($session->status === 'submitted', 404);

        $data = $request->validate([
            'report_type' => ['required', Rule::in(['wrong_answer', 'unclear', 'duplicate', 'rights', 'other'])],
            'details' => ['nullable', 'string', 'max:2000'],
        ]);
        $sessionQuestion = $session->questions()->where('question_id', $question)->firstOrFail();

        $existingReport = QuestionReport::query()->where('question_id', $question)
            ->where('question_version_id', $sessionQuestion->question_version_id)
            ->where('reported_by', $request->user()->id)->whereIn('status', ['open', 'triaged'])->exists();
        if ($existingReport) {
            return back()->with('status', 'You already have an open report for this question version.');
        }

        $report = QuestionReport::query()->create([
            'question_id' => $question,
            'question_version_id' => $sessionQuestion->question_version_id,
            'reported_by' => $request->user()->id,
            'report_type' => $data['report_type'],
            'details' => $data['details'] ?? null,
            'status' => 'open',
        ]);
        app(AccountActivity::class)->audit($request, 'question.reported', $request->user(), QuestionReport::class, $report->id, [
            'question_id' => $question,
            'version_id' => $sessionQuestion->question_version_id,
            'report_type' => $report->report_type,
        ]);

        return back()->with('success', 'Thanks. Your report has been sent to the content review team.');
    }
}
