<?php

namespace App\Http\Controllers;

use App\Exceptions\AiTutorProviderException;
use App\Models\CreditAccount;
use App\Models\CreditLedgerEntry;
use App\Services\Ai\TopicTutorService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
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
        ]);
    }
}
