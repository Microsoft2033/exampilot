<?php

namespace App\Http\Controllers;

use App\Exceptions\AiTutorProviderException;
use App\Models\CreditAccount;
use App\Models\CreditLedgerEntry;
use App\Models\AiFeedbackReport;
use App\Models\AiRequest;
use App\Services\Ai\TopicTutorService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

final class AiTutorController
{
    public function index(Request $request): View
    {
        return view('workspace.ai-tutor', [
            'idempotencyKey' => (string) Str::uuid(),
            'aiEnabled' => (bool) config('ai.enabled', false),
            'creditBalance' => (int) CreditAccount::query()->where('user_id', $request->user()->id)->value('available_credits'),
            'creditEntries' => CreditLedgerEntry::query()->where('user_id', $request->user()->id)->latest('id')->paginate(10),
            'creditCost' => (int) config('ai.topic_credit_cost', 1),
        ]);
    }

    public function teach(Request $request, TopicTutorService $tutor): View|RedirectResponse
    {
        $validated = $request->validate([
            'topic' => ['required', 'string', 'min:3', 'max:120'],
            'focus' => ['nullable', 'string', 'max:1000'],
            'idempotency_key' => ['required', 'uuid'],
        ]);

        try {
            $lesson = $tutor->teach($request->user(), $validated['topic'], $validated['focus'] ?? null, $validated['idempotency_key']);
        } catch (AiTutorProviderException $exception) {
            report($exception);

            return redirect()->route('ai-tutor.index')
                ->withInput($request->only('topic', 'focus'))
                ->withErrors(['ai' => 'The AI tutor could not complete that lesson. Any reserved credits have been returned. Please try again.']);
        }

        return view('workspace.ai-tutor', [
            'idempotencyKey' => (string) Str::uuid(),
            'aiEnabled' => true,
            'creditBalance' => (int) CreditAccount::query()->where('user_id', $request->user()->id)->value('available_credits'),
            'creditEntries' => CreditLedgerEntry::query()->where('user_id', $request->user()->id)->latest('id')->paginate(10),
            'creditCost' => (int) config('ai.topic_credit_cost', 1),
            'lesson' => $lesson['result'],
            'lessonRequest' => $lesson['request'],
            'topic' => $validated['topic'],
            'focus' => $validated['focus'] ?? '',
        ]);
    }

    public function feedback(Request $request): \Illuminate\Http\JsonResponse|RedirectResponse
    {
        $validated = $request->validate([
            'request_id' => ['required', 'uuid'],
            'rating' => ['required', Rule::in(['helpful', 'unhelpful'])],
            'feedback_type' => ['nullable', Rule::in(['incorrect', 'unclear', 'off_topic', 'unsafe', 'other'])],
        ]);
        if ($validated['rating'] === 'unhelpful' && blank($validated['feedback_type'] ?? null)) {
            return $request->expectsJson()
                ? response()->json(['message' => 'Choose a reason so we can review the issue.'], 422)
                : back()->withErrors(['feedback_type' => 'Choose a reason so we can review the issue.']);
        }

        $aiRequest = AiRequest::query()->where('public_id', $validated['request_id'])
            ->where('user_id', $request->user()->id)->where('status', 'succeeded')->firstOrFail();
        AiFeedbackReport::query()->updateOrCreate(
            ['ai_request_id' => $aiRequest->id, 'user_id' => $request->user()->id],
            ['rating' => $validated['rating'], 'feedback_type' => $validated['feedback_type'] ?? null],
        );

        return $request->expectsJson()
            ? response()->json(['message' => 'Thanks. Your feedback helps us improve the tutor.'])
            : redirect()->route('ai-tutor.index')->with('status', 'Thanks. Your feedback helps us improve the tutor.');
    }
}
