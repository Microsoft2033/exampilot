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
use App\Models\Question;
use App\Models\PracticeSession;
use App\Services\Ai\TopicTutorService;
use App\Services\Ai\QuestionOcrService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Support\Facades\Cache;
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
            $this->extendAiExecutionTime();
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
            $this->extendAiExecutionTime();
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

    public function hint(Request $request, TopicTutorService $tutor): RedirectResponse
    {
        $validated = $request->validate(['question' => ['required', 'string', 'min:4', 'max:7000'], 'idempotency_key' => ['required', 'uuid']]);
        $question = trim($validated['question']);
        try {
            $this->extendAiExecutionTime();
            $response = $tutor->giveHint($request->user(), $question, $validated['idempotency_key']);
        } catch (AiTutorProviderException $exception) {
            report($exception);
            return redirect()->route('ai-tutor.index')->withInput(['hint_question' => $question])->withErrors(['ai' => 'The tutor could not create a hint. Any reserved credits have been returned. Please try again.']);
        }
        return $this->storeTutorConversation($request, $question, $response);
    }

    public function evaluateTheory(Request $request, TopicTutorService $tutor): RedirectResponse
    {
        $validated = $request->validate([
            'question' => ['required', 'string', 'min:4', 'max:3000'],
            'attempt' => ['required', 'string', 'min:1', 'max:5000'],
            'maximum_marks' => ['nullable', 'integer', 'min:1', 'max:1000'],
            'idempotency_key' => ['required', 'uuid'],
        ]);
        try {
            $this->extendAiExecutionTime();
            $response = $tutor->evaluateTheory($request->user(), trim($validated['question']), trim($validated['attempt']), isset($validated['maximum_marks']) ? (int) $validated['maximum_marks'] : null, $validated['idempotency_key']);
        } catch (AiTutorProviderException $exception) {
            report($exception);
            return redirect()->route('ai-tutor.index')->withInput($request->only('question', 'attempt', 'maximum_marks'))->withErrors(['ai' => 'The tutor could not review that answer. Any reserved credits have been returned. Please try again.']);
        }
        return $this->storeTutorConversation($request, 'Theory feedback: '.Str::limit(trim($validated['question']), 90), $response, "Question:\n{$validated['question']}\n\nMy answer:\n{$validated['attempt']}");
    }

    public function explainPracticeQuestion(Request $request, Question $question, TopicTutorService $tutor): RedirectResponse
    {
        $validated = $request->validate(['practice_session_id' => ['required', 'integer'], 'idempotency_key' => ['required', 'uuid']]);
        $session = PracticeSession::query()->whereKey($validated['practice_session_id'])->where('user_id', $request->user()->id)->where('status', 'submitted')->firstOrFail();
        $item = $session->questions()->where('question_id', $question->id)->firstOrFail();
        abort_unless($question->status === 'published' && $question->current_version_id === $item->question_version_id, 404);
        $question->load(['currentVersion.source', 'currentVersion.options', 'currentVersion.answerKeys.source', 'currentVersion.explanations.source']);
        try {
            $this->extendAiExecutionTime();
            $response = $tutor->explainExistingQuestion($request->user(), $question, $validated['idempotency_key']);
        } catch (AiTutorProviderException $exception) {
            report($exception);
            return redirect()->route('practice.sessions.show', $session)->withErrors(['ai' => 'The tutor could not explain that question. Any reserved credits have been returned. Please try again.']);
        }
        return $this->storeTutorConversation($request, 'Question explanation: '.Str::limit($question->currentVersion->stem, 90), $response);
    }

    public function generatePractice(Request $request, TopicTutorService $tutor): RedirectResponse
    {
        $validated = $request->validate(['topic' => ['required', 'string', 'min:3', 'max:120'], 'count' => ['required', 'integer', Rule::in([3, 5])], 'idempotency_key' => ['required', 'uuid']]);
        try {
            $this->extendAiExecutionTime();
            $generated = $tutor->generatePractice($request->user(), trim($validated['topic']), (int) $validated['count'], $validated['idempotency_key']);
        } catch (AiTutorProviderException $exception) {
            report($exception);
            return redirect()->route('ai-tutor.index')->withInput($request->only('topic', 'count'))->withErrors(['ai' => 'The tutor could not generate this practice set. Any reserved credits have been returned. Please try again.']);
        }
        $setId = (string) Str::uuid();
        $ttl = max(5, (int) config('ai.generated_practice_ttl_minutes', 60));
        Cache::put($this->practiceCacheKey($request, $setId), ['topic' => trim($validated['topic']), 'questions' => $generated['validated_output'], 'submitted' => false, 'request_id' => $generated['request']->public_id], now()->addMinutes($ttl));
        return redirect()->route('ai-tutor.practice.show', $setId);
    }

    public function showGeneratedPractice(Request $request, string $practiceSet): View
    {
        abort_unless(Str::isUuid($practiceSet), 404);
        $data = Cache::get($this->practiceCacheKey($request, $practiceSet));
        abort_unless(is_array($data), 404);
        return view('workspace.ai-tutor-practice', ['practiceSet' => $practiceSet, 'practice' => $data, 'aiEnabled' => (bool) config('ai.enabled', false)]);
    }

    public function submitGeneratedPractice(Request $request, string $practiceSet): RedirectResponse
    {
        abort_unless(Str::isUuid($practiceSet), 404);
        $key = $this->practiceCacheKey($request, $practiceSet);
        $data = Cache::get($key);
        abort_unless(is_array($data), 404);
        if ($data['submitted']) return redirect()->route('ai-tutor.practice.show', $practiceSet);
        $validated = $request->validate(['answers' => ['nullable', 'array'], 'answers.*' => ['nullable', 'string', 'in:A,B,C,D']]);
        $answers = $validated['answers'] ?? [];
        $score = 0;
        foreach ($data['questions'] as $index => $row) {
            $choice = $answers[$index] ?? null;
            abort_if($choice !== null && ! array_key_exists($choice, $row['options']), 422);
            if ($choice === $row['answer']) $score++;
        }
        $data['answers'] = $answers;
        $data['score'] = $score;
        $data['submitted'] = true;
        Cache::put($key, $data, now()->addMinutes(max(5, (int) config('ai.generated_practice_ttl_minutes', 60))));
        return redirect()->route('ai-tutor.practice.show', $practiceSet);
    }

    private function storeTutorConversation(Request $request, string $topic, array $response, ?string $userContent = null): RedirectResponse
    {
        $conversation = AiTutorConversation::query()->create(['user_id' => $request->user()->id, 'topic' => Str::limit($topic, 255), 'mode' => 'question_solver']);
        $conversation->messages()->create(['role' => 'user', 'content' => $userContent ?? $topic]);
        $conversation->messages()->create(['role' => 'assistant', 'content' => $response['result']->text, 'ai_request_id' => $response['request']->id, 'was_truncated' => ($response['result']->usageMetadata['finish_reason'] ?? null) === 'MAX_TOKENS']);
        return redirect()->route('ai-tutor.conversations.show', $conversation);
    }

    private function practiceCacheKey(Request $request, string $practiceSet): string
    {
        return 'ai-generated-practice:'.$request->user()->id.':'.$practiceSet;
    }

    public function previewQuestionImage(Request $request, QuestionOcrService $ocr): View|RedirectResponse
    {
        $validated = $request->validate([
            'image' => ['required', 'file', 'image', 'mimes:jpg,jpeg,png,webp', 'max:8192', 'dimensions:max_width=5000,max_height=5000'],
            'idempotency_key' => ['required', 'uuid'],
        ]);

        try {
            $this->extendAiExecutionTime();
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

    public function destroyConversation(Request $request, AiTutorConversation $conversation): RedirectResponse
    {
        abort_unless((int) $conversation->user_id === (int) $request->user()->id, 404);
        $conversation->delete();

        return redirect()->route('ai-tutor.index')->with('status', 'Conversation removed.');
    }

    public function reply(Request $request, AiTutorConversation $conversation, TopicTutorService $tutor): RedirectResponse
    {
        abort_unless($conversation->user_id === $request->user()->id, 404);
        $validated = $request->validate([
            'message' => ['required', 'string', 'min:1', 'max:1000'],
            'idempotency_key' => ['required', 'uuid'],
        ]);
        try {
            $this->extendAiExecutionTime();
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

    private function extendAiExecutionTime(): void
    {
        if (! function_exists('set_time_limit')) {
            return;
        }

        $currentLimit = (int) ini_get('max_execution_time');
        if ($currentLimit === 0) {
            return;
        }

        $requestTimeout = (int) (config('ai.provider') === 'groq'
            ? config('services.groq.timeout', 45)
            : config('services.gemini.timeout', 30));
        $ocrTimeout = (int) config('ocr.timeout', 20);
        set_time_limit(max($currentLimit, $requestTimeout + 15, $ocrTimeout + $requestTimeout + 15));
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
            'ocrFallbackDailyLimit' => (int) config('ocr.'.config('ai.provider', 'gemini').'_daily_limit_per_user', 3),
            'ocrProviderName' => match (config('ai.provider')) {
                'groq' => 'Groq',
                default => 'Gemini',
            },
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
