<?php

namespace App\Http\Controllers\Admin;

use App\Models\QuestionReport;
use App\Models\QuestionReview;
use App\Support\AccountActivity;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class QuestionReportController
{
    public function index(Request $request): View
    {
        $status = $request->query('status', 'open');
        if (! in_array($status, ['open', 'triaged', 'resolved', 'dismissed'], true)) {
            $status = 'open';
        }
        $reports = QuestionReport::query()->with([
            'question.examSubject.exam.examBody', 'question.examSubject.subject',
            'version.source', 'reporter', 'triager', 'resolver',
        ])
            ->where('status', $status)
            ->latest()->paginate(20)->withQueryString();

        return view('admin.content.reports.index', compact('reports', 'status'));
    }

    public function update(Request $request, QuestionReport $report): RedirectResponse
    {
        $data = $request->validate([
            'status' => ['required', Rule::in(['triaged', 'resolved', 'dismissed'])],
            'resolution_notes' => ['nullable', 'string', 'max:2000', Rule::requiredIf(fn () => in_array($request->input('status'), ['resolved', 'dismissed'], true))],
            'block_question' => ['nullable', 'boolean'],
            'restore_question' => ['nullable', 'boolean'],
        ]);

        if (in_array($report->status, ['resolved', 'dismissed'], true)) {
            return back()->withErrors(['status' => 'Closed reports cannot be changed.']);
        }
        $blockQuestion = (bool) ($data['block_question'] ?? false);
        $restoreQuestion = (bool) ($data['restore_question'] ?? false);
        if ($blockQuestion && ($data['status'] !== 'triaged' || ! in_array($report->report_type, ['wrong_answer', 'rights'], true))) {
            return back()->withErrors(['block_question' => 'Only an answer or rights report can block its published question while being triaged.']);
        }
        if ($restoreQuestion && ! in_array($data['status'], ['resolved', 'dismissed'], true)) {
            return back()->withErrors(['restore_question' => 'A blocked question can only be restored when closing the report.']);
        }

        $report->loadMissing('question.currentVersion.source', 'question.currentVersion.answerKeys.source');
        $questionStillBlockedByThisReport = $report->question_blocked_at !== null
            && $report->question->status === 'blocked'
            && (int) $report->question->current_version_id === (int) $report->question_version_id;
        if ($questionStillBlockedByThisReport && in_array($data['status'], ['resolved', 'dismissed'], true) && ! $restoreQuestion) {
            return back()->withErrors(['restore_question' => 'Keep this report triaged until the blocked question can be safely restored or replaced with a reviewed revision.']);
        }
        if ($restoreQuestion) {
            $question = $report->question;
            $version = $question->currentVersion;
            $hasUsableAnswer = $version?->answerKeys->contains(fn ($key) => $key->verification_status === 'verified'
                && ($key->source ?? $version->source)?->allows('answer_key'));
            $canRestore = $report->question_blocked_at !== null
                && $question->status === 'blocked'
                && (int) $question->current_version_id === (int) $report->question_version_id
                && $version?->source?->allows('display')
                && $version?->source?->allows('practice')
                && $hasUsableAnswer
                && ! QuestionReport::query()->where('question_id', $question->id)->whereIn('status', ['open', 'triaged'])->where('id', '!=', $report->id)->exists();
            if (! $canRestore) {
                return back()->withErrors(['restore_question' => 'The question still has an open report, its version changed, or current rights and answer verification do not permit restoration.']);
            }
        }

        DB::transaction(function () use ($request, $report, $data, $blockQuestion, $restoreQuestion): void {
            $update = [
                'status' => $data['status'],
                'resolution_notes' => $data['resolution_notes'] ?? null,
            ];
            if ($report->triaged_at === null) {
                $update['triaged_by'] = $request->user()->id;
                $update['triaged_at'] = now();
            }
            if (in_array($data['status'], ['resolved', 'dismissed'], true)) {
                $update['resolved_by'] = $request->user()->id;
                $update['resolved_at'] = now();
            }
            if ($blockQuestion && $report->question->status === 'published') {
                $update['question_blocked_at'] = now();
            }
            if ($restoreQuestion) {
                $update['question_restored_at'] = now();
            }
            $report->forceFill($update)->save();

            if ($blockQuestion && $report->question->status === 'published') {
                $report->question->forceFill(['status' => 'blocked'])->save();
            }
            if ($restoreQuestion) {
                $report->question->forceFill(['status' => 'published'])->save();
            }

            QuestionReview::query()->create([
                'question_id' => $report->question_id,
                'question_version_id' => $report->question_version_id,
                'reviewer_id' => $request->user()->id,
                'review_type' => 'report',
                'decision' => match ($data['status']) {
                    'triaged' => 'escalated',
                    'resolved' => 'approved',
                    default => 'rejected',
                },
                'comments' => $data['resolution_notes'] ?? null,
                'reviewed_at' => now(),
                'created_at' => now(),
            ]);

            app(AccountActivity::class)->audit($request, 'question.report_reviewed', $request->user(), QuestionReport::class, $report->id, [
                'status' => $data['status'],
                'question_blocked' => $blockQuestion,
                'question_restored' => $restoreQuestion,
            ]);
        });

        return back()->with('success', 'Question report updated.');
    }
}
