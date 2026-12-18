<?php

namespace App\Http\Controllers;

use App\Models\ExamAttempt;
use App\Models\MockExamBlueprint;
use App\Services\Billing\EntitlementService;
use App\Services\Exams\MockExamService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

final class LocalMockExamController
{
    public function history(Request $request): View
    {
        $attempts = ExamAttempt::query()->where('user_id', $request->user()->id)
            ->with(['examSubject.subject', 'examSubject.exam'])
            ->whereIn('status', ['submitted', 'auto_submitted', 'expired'])
            ->latest('id')->paginate(15);

        return view('mock-exams.history', compact('attempts'));
    }

    public function startFromBlueprint(Request $request, MockExamBlueprint $blueprint, MockExamService $exams, EntitlementService $entitlements): RedirectResponse
    {
        if ($blueprint->status !== 'published') {
            abort(404);
        }
        if (! $entitlements->allows($request->user(), 'mock_exams')) {
            return redirect()->route('billing.entitlements')->with('status', 'Timed mock exams require an active plan that includes mock exams. Basic question practice remains free.');
        }
        $blueprint->load('sections');
        if ($blueprint->sections->isEmpty()) {
            return back()->withErrors(['blueprint' => 'This paper is not ready yet.']);
        }

        $attempt = null;
        foreach ($blueprint->sections as $section) {
            $attempt = $exams->startFromBlueprintSection($request->user(), $section, $blueprint->duration_minutes, $attempt);
        }

        return redirect()->route('local-mock-exams.show', $attempt->public_id);
    }

    public function show(Request $request, string $attempt): View|RedirectResponse
    {
        $record = $this->ownedAttempt($request, $attempt);
        $record = app(MockExamService::class)->expireIfDue($record);
        $record->load(['questions.version.options', 'questions.version.source', 'questions.version.answerKeys.source', 'questions.response', 'examSubject.subject']);

        return view('mock-exams.local-attempt', ['attempt' => $record]);
    }

    public function answer(Request $request, string $attempt, int $question, MockExamService $exams): RedirectResponse
    {
        $record = $this->ownedAttempt($request, $attempt);
        $data = $request->validate([
            'option' => ['nullable', 'string', 'max:8'],
            'flag' => ['nullable', 'in:0,1'],
            'integrity_signal' => ['nullable', 'in:tab_hidden,window_blurred,paste_attempt'],
        ]);

        if ($request->expectsJson() && isset($data['integrity_signal'])) {
            $signals = $record->integrity_signals ?? [];
            $signal = $data['integrity_signal'];
            $signals[$signal] = (int) ($signals[$signal] ?? 0) + 1;
            $record->forceFill(['integrity_signals' => $signals])->save();
            return back();
        }

        $exams->saveAnswer($record, $question, isset($data['option']) && $data['option'] !== '' ? strtoupper(trim($data['option'])) : null);
        if (array_key_exists('flag', $data)) {
            $item = $record->questions()->whereKey($question)->firstOrFail();
            $item->response()->updateOrCreate([], ['flagged_for_review' => $data['flag'] === '1']);
        }

        return back()->with('status', 'Answer saved.');
    }

    public function submit(Request $request, string $attempt, MockExamService $exams): RedirectResponse
    {
        $record = $this->ownedAttempt($request, $attempt);
        $exams->submit($record);

        return redirect()->route('local-mock-exams.show', $record->public_id)->with('success', 'Your mock exam has been submitted. Review the results below.');
    }

    private function ownedAttempt(Request $request, string $attempt): ExamAttempt
    {
        $record = ExamAttempt::query()->where('public_id', $attempt)
            ->where('user_id', $request->user()->id)->first();
        abort_unless($record !== null, 404);

        return $record;
    }
}
