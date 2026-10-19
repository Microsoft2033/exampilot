<?php

namespace App\Http\Controllers;

use App\Exceptions\AiTutorProviderException;
use App\Exceptions\QuestionOcrException;
use App\Models\CreditAccount;
use App\Models\CreditLedgerEntry;
use App\Models\AiOcrUsage;
use App\Models\AiFeedbackReport;
use App\Models\AiRequest;
use App\Models\AiTutorConversation;
use App\Services\Ai\TopicTutorService;
use App\Services\Ai\QuestionOcrService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

final class AiTutorController
{
    public function index(Request $request): View
    {
        return view('workspace.ai-tutor', $this->viewData($request) + [
            'idempotencyKey' => (string) Str::uuid(),
        ]);
    }

    public function teach(Request $request, TopicTutorService $tutor): View|RedirectResponse
    {
        $validated = $request->validate([
            'topic' => ['required', 'string', 'min:3', 'max:120'],
            'focus' => ['nullable', 'string', 'max:1000'],
            'idempotency_key' => ['required', 'uuid'],
        ]);

        $firstPrompt = trim((string) ($validated['focus'] ?? ''));
        if ($firstPrompt === '') $firstPrompt = "Teach me about: {$validated['topic']}";

        try {
            $lesson = $tutor->teach($request->user(), $validated['topic'], $validated['focus'] ?? null, $validated['idempotency_key']);
        } catch (AiTutorProviderException $exception) {
            report($exception);
            return redirect()->route('ai-tutor.index')
                ->withInput($request->only('topic', 'focus'))
                ->withErrors(['ai' => 'The AI tutor could not complete that lesson. Any reserved credits have been returned. Please try again.']);
        }

        $conversation = AiTutorConversation::query()->create([
            'user_id' => $request->user()->id,
            'topic' => trim($validated['topic']),
        ]);
        $conversation->messages()->create(['role' => 'user', 'content' => $firstPrompt]);
        $conversation->messages()->create([
            'role' => 'assistant', 'content' => $lesson['result']->text, 'ai_request_id' => $lesson['request']->id,
            'was_truncated' => ($lesson['result']->usageMetadata['finish_reason'] ?? null) === 'MAX_TOKENS',
        ]);

        return redirect()->route('ai-tutor.conversations.show', $conversation);
    }

    public function solveQuestion(Request $request, TopicTutorService $tutor): RedirectResponse
    {
        $validated = $request->validate([
            'question' => ['required', 'string', 'min:4', 'max:7000'],
            'idempotency_key' => ['required', 'uuid'],
        ]);
        $question = trim($validated['question']);

        try {
            $solution = $tutor->solveQuestion($request->user(), $question, $validated['idempotency_key']);
        } catch (AiTutorProviderException $exception) {
            report($exception);

            return redirect()->route('ai-tutor.index')
                ->withInput(['question' => $question])
                ->withErrors(['ai' => 'The AI tutor could not solve that question. Any reserved credits have been returned. Please try again.']);
        }

        $conversation = AiTutorConversation::query()->create([
            'user_id' => $request->user()->id,
            'topic' => 'Question: '.Str::limit($question, 105),
            'mode' => 'question_solver',
        ]);
        $conversation->messages()->create(['role' => 'user', 'content' => $question]);
        $conversation->messages()->create([
            'role' => 'assistant', 'content' => $solution['result']->text, 'ai_request_id' => $solution['request']->id,
            'was_truncated' => ($solution['result']->usageMetadata['finish_reason'] ?? null) === 'MAX_TOKENS',
        ]);

        return redirect()->route('ai-tutor.conversations.show', $conversation);
    }

    public function previewQuestionImage(Request $request, QuestionOcrService $ocr): View|RedirectResponse
    {
        $validated = $request->validate([
            'image' => ['required', 'file', 'image', 'mimes:jpg,jpeg,png,webp', 'max:8192', 'dimensions:max_width=5000,max_height=5000'],
            'idempotency_key' => ['required', 'uuid'],
        ]);

        try {
            $questionPreview = $ocr->extract($validated['image'], $request->user(), $validated['idempotency_key']);
        } catch (QuestionOcrException $exception) {
            report($exception);

            return redirect()->route('ai-tutor.index')->withErrors(['image' => $exception->getMessage()]);
        }

        return view('workspace.ai-tutor', $this->viewData($request) + [
            'questionPreview' => $questionPreview,
            'idempotencyKey' => (string) Str::uuid(),
        ]);
    }

    public function show(Request $request, AiTutorConversation $conversation): View
    {
        abort_unless($conversation->user_id === $request->user()->id, 404);
        $conversation->load(['messages.aiRequest']);
        $latestAssistantMessage = $conversation->messages->where('role', 'assistant')->last();

        return view('workspace.ai-tutor', $this->viewData($request) + [
            'conversation' => $conversation,
            'latestAssistantMessage' => $latestAssistantMessage,
            'idempotencyKey' => (string) Str::uuid(),
        ]);
    }

    public function reply(Request $request, AiTutorConversation $conversation, TopicTutorService $tutor): RedirectResponse
    {
        abort_unless($conversation->user_id === $request->user()->id, 404);
        $validated = $request->validate([
            'message' => ['required', 'string', 'min:1', 'max:1000'],
            'idempotency_key' => ['required', 'uuid'],
        ]);
        try {
            $reply = $tutor->continueConversation($request->user(), $conversation, trim($validated['message']), $validated['idempotency_key']);
        } catch (AiTutorProviderException $exception) {
            report($exception);

            return redirect()->route('ai-tutor.conversations.show', $conversation)
                ->withInput(['message' => $validated['message']])
                ->withErrors(['ai' => 'The tutor could not answer this message. Any reserved credits have been returned. Please try again.']);
        }

        $conversation->messages()->create(['role' => 'user', 'content' => trim($validated['message'])]);
        $conversation->messages()->create([
            'role' => 'assistant', 'content' => $reply['result']->text, 'ai_request_id' => $reply['request']->id,
            'was_truncated' => ($reply['result']->usageMetadata['finish_reason'] ?? null) === 'MAX_TOKENS',
        ]);

        return redirect()->route('ai-tutor.conversations.show', $conversation);
    }

    /** @return array<string, mixed> */
    private function viewData(Request $request): array
    {
        return [
            'aiEnabled' => (bool) config('ai.enabled', false),
            'creditBalance' => (int) CreditAccount::query()->where('user_id', $request->user()->id)->value('available_credits'),
            'creditEntries' => CreditLedgerEntry::query()->where('user_id', $request->user()->id)->latest('id')->paginate(10),
            'creditCost' => (int) config('ai.topic_credit_cost', 1),
            'ocrFallbackUsedToday' => AiOcrUsage::query()->where('user_id', $request->user()->id)->where('created_at', '>=', now()->startOfDay())->count(),
            'ocrFallbackDailyLimit' => (int) config('ocr.gemini_daily_limit_per_user', 3),
            'recentConversations' => AiTutorConversation::query()->where('user_id', $request->user()->id)->latest('updated_at')->limit(8)->get(),
        ];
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
            : back()->with('status', 'Thanks. Your feedback helps us improve the tutor.');
    }
}
