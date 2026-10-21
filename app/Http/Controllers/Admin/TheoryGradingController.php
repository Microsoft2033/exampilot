<?php

namespace App\Http\Controllers\Admin;

use App\Models\PracticeResponse;
use App\Support\AccountActivity;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

final class TheoryGradingController
{
    public function index(): View
    {
        $responses = PracticeResponse::query()
            ->whereNull('is_correct')
            ->whereNotNull('response_payload')
            ->whereHas('sessionQuestion.session', fn ($query) => $query->where('status', 'submitted'))
            ->whereHas('sessionQuestion.question', fn ($query) => $query->where('question_type', 'theory'))
            ->with([
                'sessionQuestion.session.user',
                'sessionQuestion.session.examSubject.exam.examBody',
                'sessionQuestion.session.examSubject.subject',
                'sessionQuestion.question',
                'sessionQuestion.version.answerKeys',
            ])
            ->oldest('answered_at')->paginate(25);

        return view('admin.content.questions.theory-grading', compact('responses'));
    }

    public function grade(Request $request, PracticeResponse $response, AccountActivity $activity): RedirectResponse
    {
        $response->loadMissing([
            'sessionQuestion.session',
            'sessionQuestion.question',
        ]);
        $item = $response->sessionQuestion;
        abort_unless($item && $item->question?->question_type === 'theory' && $item->session?->status === 'submitted' && filled($response->response_payload['text'] ?? null), 404);

        $data = $request->validate([
            'marks_awarded' => ['required', 'numeric', 'min:0'],
            'feedback' => ['nullable', 'string', 'max:5000'],
        ]);
        $maxMarks = (float) ($item->marks_available ?? 0);
        if ($maxMarks <= 0 || (float) $data['marks_awarded'] > $maxMarks) {
            throw ValidationException::withMessages(['marks_awarded' => 'Marks must be between 0 and the question’s available marks.']);
        }

        DB::transaction(function () use ($response, $data, $maxMarks): void {
            $locked = PracticeResponse::query()->whereKey($response->id)->lockForUpdate()->firstOrFail();
            if ($locked->is_correct !== null) {
                throw ValidationException::withMessages(['response' => 'This response has already been graded.']);
            }
            $awarded = (float) $data['marks_awarded'];
            $locked->forceFill([
                'marks_awarded' => $awarded,
                'is_correct' => $awarded >= $maxMarks,
                'feedback' => filled($data['feedback'] ?? null) ? trim($data['feedback']) : null,
                'evaluated_at' => now(),
            ])->save();
        });

        $activity->audit($request, 'practice.theory_response_graded', $request->user(), PracticeResponse::class, $response->id, [
            'marks_awarded' => (float) $data['marks_awarded'],
            'marks_available' => $maxMarks,
            'feedback_provided' => filled($data['feedback'] ?? null),
        ]);

        return redirect()->route('admin.content.theory-responses.index')->with('success', 'Theory response graded successfully.');
    }
}
