@extends('layouts.workspace')

@section('title', 'AI Tutor')

@section('content')
    <div class="page-heading">
        <div><h1>AI Tutor</h1><p>Explore a topic and ask follow-up questions as you learn.</p></div>
    </div>

    @if (session('status'))<div class="ai-tutor-notice">{{ session('status') }}</div>@endif
    @if ($errors->has('ai'))<div class="ai-tutor-error" role="alert">{{ $errors->first('ai') }}</div>@endif

    @isset($questionPreview)
        <section class="panel ai-image-ocr-preview">
            <div class="ai-tutor-panel-heading"><span class="ai-tutor-mark" aria-hidden="true">OCR</span><div><h2>Review the recognized question</h2><p>Image reading can misread text, symbols, and diagrams. Correct the text before sending it to the tutor.</p></div></div>
            <form method="POST" action="{{ route('ai-tutor.question') }}" class="ai-tutor-form">
                @csrf
                <input type="hidden" name="idempotency_key" value="{{ $idempotencyKey }}">
                <label for="question-preview">Recognized question</label>
                <textarea id="question-preview" name="question" rows="8" maxlength="7000" required>{{ $questionPreview }}</textarea>
                <div class="ai-tutor-submit-row"><span>{{ $creditCost }} credit per solution Â· {{ number_format($creditBalance) }} available</span><button class="primary-button" type="submit" @disabled(!$aiEnabled)>Solve this question</button></div>
            </form>
        </section>
    @endisset

    <div class="ai-tutor-layout">
        <section class="panel ai-tutor-form-panel">
            <div class="ai-tutor-panel-heading"><span class="ai-tutor-mark" aria-hidden="true">✦</span><div><h2>{{ isset($conversation) ? ($conversation->mode === 'question_solver' ? 'Question solver' : $conversation->topic) : 'Learn a topic' }}</h2><p>{{ isset($conversation) ? 'Continue this conversation with your tutor.' : 'Tell your tutor what you are studying.' }}</p></div></div>
            @if (!$aiEnabled)
                <div class="ai-tutor-notice" role="status">The AI Tutor is currently unavailable while {{ $ocrProviderName }} is being configured. Your request will not be sent.</div>
            @endif
            @if ($recentConversations->isNotEmpty())
                <nav class="ai-tutor-recent" aria-label="Recent tutor conversations">
                    <strong>Recent conversations</strong>
                    @foreach ($recentConversations as $recentConversation)
                        <div class="ai-tutor-recent-item">
                            <a href="{{ route('ai-tutor.conversations.show', $recentConversation) }}">{{ $recentConversation->topic }}</a>
                            <form method="POST" action="{{ route('ai-tutor.conversations.destroy', $recentConversation) }}" onsubmit="return confirm('Remove this conversation?')">
                                @csrf
                                @method('DELETE')
                                <button type="submit" class="ai-tutor-conversation-remove" aria-label="Remove conversation: {{ $recentConversation->topic }}" title="Remove conversation">&times;</button>
                            </form>
                        </div>
                    @endforeach
                </nav>
            @endif
            @isset($conversation)
                <form method="POST" action="{{ route('ai-tutor.conversations.reply', $conversation) }}" class="ai-tutor-form">
                    @csrf
                    <input type="hidden" name="idempotency_key" value="{{ $idempotencyKey }}">
                    <label for="message">Ask a follow-up about {{ $conversation->topic }}</label>
                    <textarea id="message" name="message" rows="3" maxlength="1000" required placeholder="Ask for another example, a simpler explanation, or a practice question" @disabled(!$aiEnabled)>{{ old('message') }}</textarea>
                    @error('message')<span class="field-error">{{ $message }}</span>@enderror
                    <div class="ai-tutor-submit-row">
                        <span>{{ $creditCost }} credit per response · {{ number_format($creditBalance) }} available</span>
                        <div class="ai-tutor-submit-actions">
                            <a class="admin-outline-button" href="{{ route('ai-tutor.index') }}">New conversation</a>
                            <button class="primary-button" type="submit" @disabled(!$aiEnabled)>Send follow-up</button>
                        </div>
                    </div>
                </form>
            @else
            <form method="POST" action="{{ route('ai-tutor.topic') }}" class="ai-tutor-form">
                @csrf
                <input type="hidden" name="idempotency_key" value="{{ $idempotencyKey }}">
                <label for="topic">Topic</label>
                <input id="topic" name="topic" value="{{ old('topic', $topic ?? '') }}" maxlength="120" required placeholder="For example: quadratic equations" @disabled(!$aiEnabled)>
                @error('topic')<span class="field-error">{{ $message }}</span>@enderror
                <label for="focus">What would you like help with? <span>(optional)</span></label>
                <textarea id="focus" name="focus" rows="4" maxlength="1000" placeholder="For example: how to factorise and solve them" @disabled(!$aiEnabled)>{{ old('focus', $focus ?? '') }}</textarea>
                @error('focus')<span class="field-error">{{ $message }}</span>@enderror
                <div class="ai-tutor-submit-row">
                    <span>{{ $creditCost }} credit per lesson · {{ number_format($creditBalance) }} available</span>
                    <button class="primary-button" type="submit" @disabled(!$aiEnabled)>Start learning</button>
                </div>
            </form>
            @unless (isset($questionPreview))
            <details class="ai-question-solver-entry" @if (old('question')) open @endif>
                <summary>Solve a specific exam question</summary>
                <p>Paste the full question, including answer options when available. The tutor will explain its reasoning.</p>
                <form method="POST" action="{{ route('ai-tutor.question') }}" class="ai-tutor-form">
                    @csrf
                    <input type="hidden" name="idempotency_key" value="{{ $idempotencyKey }}">
                    <label for="question">Exam question</label>
                    <textarea id="question" name="question" rows="5" maxlength="7000" required placeholder="Paste your question here…" @disabled(!$aiEnabled)>{{ old('question') }}</textarea>
                    @error('question')<span class="field-error">{{ $message }}</span>@enderror
                    <div class="ai-tutor-submit-row">
                        <span>{{ $creditCost }} credit per solution Â· {{ number_format($creditBalance) }} available</span>
                        <button class="primary-button" type="submit" @disabled(!$aiEnabled)>Solve question</button>
                    </div>
                </form>
            </details>
            <details class="ai-question-solver-entry" @if ($errors->has('image')) open @endif>
                <summary>Upload a question image</summary>
                <p>Upload a clear JPG, PNG, or WebP image up to 8 MB. Tesseract drafts the text and {{ $ocrProviderName }} checks it against the image. Review and correct the preview before using a credit. Diagrams and complex equations may need to be described in the recognized text.</p>
                <form method="POST" action="{{ route('ai-tutor.question.image') }}" enctype="multipart/form-data" class="ai-tutor-form">
                    @csrf
                    <input type="hidden" name="idempotency_key" value="{{ $idempotencyKey }}">
                    <label for="question-image">Question image</label>
                    <input id="question-image" name="image" type="file" accept="image/jpeg,image/png,image/webp" required @disabled(!$aiEnabled)>
                    @error('image')<span class="field-error">{{ $message }}</span>@enderror
                    <div class="ai-tutor-submit-row"><span>OCR preview does not use tutor credits; solving uses {{ $creditCost }} credit. {{ $ocrProviderName }} image checks today: {{ $ocrFallbackUsedToday }}/{{ $ocrFallbackDailyLimit }}.</span><button class="primary-button" type="submit" @disabled(!$aiEnabled)>Read image with OCR</button></div>
                </form>
            </details>
            <details class="ai-question-solver-entry" @if (old('hint_question')) open @endif>
                <summary>Get a hint</summary>
                <p>Receive one nudge toward the next step without seeing the full solution.</p>
                <form method="POST" action="{{ route('ai-tutor.hint') }}" class="ai-tutor-form">
                    @csrf<input type="hidden" name="idempotency_key" value="{{ \Illuminate\Support\Str::uuid() }}">
                    <label for="hint-question">Question</label>
                    <textarea id="hint-question" name="question" rows="4" maxlength="7000" required @disabled(!$aiEnabled)>{{ old('hint_question') }}</textarea>
                    <div class="ai-tutor-submit-row"><span>{{ $creditCost }} credit per hint</span><button class="primary-button" type="submit" @disabled(!$aiEnabled)>Give me a hint</button></div>
                </form>
            </details>
            <details class="ai-question-solver-entry" @if (old('attempt')) open @endif>
                <summary>Review my theory answer</summary>
                <p>Get criterion-based feedback. Any score is an AI estimate, not an official mark.</p>
                <form method="POST" action="{{ route('ai-tutor.theory.evaluate') }}" class="ai-tutor-form">
                    @csrf<input type="hidden" name="idempotency_key" value="{{ \Illuminate\Support\Str::uuid() }}">
                    <label for="theory-question">Question</label><textarea id="theory-question" name="question" rows="3" maxlength="3000" required @disabled(!$aiEnabled)>{{ old('question') }}</textarea>
                    <label for="theory-attempt">My answer</label><textarea id="theory-attempt" name="attempt" rows="5" maxlength="5000" required @disabled(!$aiEnabled)>{{ old('attempt') }}</textarea>
                    <label for="maximum-marks">Maximum marks <span>(optional)</span></label><input id="maximum-marks" name="maximum_marks" type="number" min="1" max="1000" value="{{ old('maximum_marks') }}" @disabled(!$aiEnabled)>
                    <div class="ai-tutor-submit-row"><span>{{ $creditCost }} credit per review</span><button class="primary-button" type="submit" @disabled(!$aiEnabled)>Review my answer</button></div>
                </form>
            </details>
            <details class="ai-question-solver-entry">
                <summary>Generate practice questions</summary>
                <p>Practice questions are AI-generated and are not official past questions. Answers appear after you submit.</p>
                <form method="POST" action="{{ route('ai-tutor.practice.generate') }}" class="ai-tutor-form">
                    @csrf<input type="hidden" name="idempotency_key" value="{{ \Illuminate\Support\Str::uuid() }}">
                    <label for="practice-topic">Topic</label><input id="practice-topic" name="topic" maxlength="120" value="{{ old('topic') }}" required @disabled(!$aiEnabled)>
                    <label for="practice-count">Number of questions</label><select id="practice-count" name="count" @disabled(!$aiEnabled)><option value="3" @selected(old('count', 3) == 3)>3</option><option value="5" @selected(old('count') == 5)>5</option></select>
                    <div class="ai-tutor-submit-row"><span>{{ $creditCost }} credit per set</span><button class="primary-button" type="submit" @disabled(!$aiEnabled)>Create practice set</button></div>
                </form>
            </details>
            @endunless
            @endisset
            <p class="ai-tutor-disclaimer">Lessons are AI-generated learning support and may contain mistakes. Check important information with your teacher or approved study materials.</p>
        </section>

        @isset($conversation)
            @foreach ($conversation->messages as $message)
                @if ($message->role === 'user')
                    <article class="ai-tutor-user-message"><span>You</span><p>{{ $message->content }}</p></article>
                @else
            <section class="panel ai-tutor-answer" aria-live="polite">
            <div class="ai-tutor-answer-heading"><div><span class="ai-generated-badge">AI tutor</span><h2>Tutor response</h2></div><span class="ai-tutor-model">{{ $message->aiRequest?->provider ?? 'Gemini' }} · {{ $message->aiRequest?->model }}</span></div>
                <div class="ai-tutor-answer-text">{!! \Illuminate\Support\Str::markdown($message->content, ['html_input' => 'strip', 'allow_unsafe_links' => false]) !!}</div>
            @if ($message->was_truncated)
                <div class="ai-tutor-notice" role="status">This answer reached the response length limit and may be incomplete. You can ask the tutor to continue.</div>
            @endif
                <div class="ai-voice-controls" data-ai-voice-controls>
                    <button class="primary-button" type="button" data-ai-voice-action="play"><span aria-hidden="true">🔊</span> Read answer aloud</button>
                    <button class="admin-outline-button" type="button" data-ai-voice-action="pause" disabled>Pause</button>
                    <button class="admin-outline-button" type="button" data-ai-voice-action="resume" disabled>Resume</button>
                    <button class="admin-outline-button" type="button" data-ai-voice-action="stop" disabled>Stop</button>
                    <label class="ai-voice-setting">Voice <select data-ai-voice-select aria-label="Voice for reading the answer"><option value="auto">Nigerian English if available</option></select></label>
                    <label class="ai-voice-setting ai-voice-speed">Speed <input data-ai-voice-rate type="range" min="0.6" max="1.4" step="0.1" value="0.9" aria-label="Reading speed"><output data-ai-voice-rate-value>0.9×</output></label>
                    <span class="ai-voice-status" role="status" aria-live="polite">Uses voice playback supported by your browser.</span>
                </div>
            </section>
                @endif
            @endforeach
            @if ($latestAssistantMessage?->aiRequest)
            <section class="panel ai-feedback-panel" aria-labelledby="ai-feedback-heading">
                <div class="ai-feedback-panel-heading"><div><span class="ai-feedback-icon" aria-hidden="true">✎</span><div><h2 id="ai-feedback-heading">Share feedback</h2><p>Help us improve your AI tutor experience.</p></div></div><span class="ai-generated-badge">Optional</span></div>
                <form class="ai-tutor-feedback" data-ai-feedback-form method="POST" action="{{ route('ai-tutor.feedback') }}">
                    @csrf
                    <input type="hidden" name="request_id" value="{{ $latestAssistantMessage->aiRequest->public_id }}">
                    <div class="ai-feedback-fields">
                        <label for="feedback-rating">Was this lesson helpful?<select id="feedback-rating" name="rating"><option value="helpful">Yes, it helped</option><option value="unhelpful">Needs improvement</option></select></label>
                        <label for="feedback-type">What should we review?<select id="feedback-type" name="feedback_type"><option value="">Choose a reason (optional)</option><option value="incorrect">Possibly incorrect</option><option value="unclear">Unclear explanation</option><option value="off_topic">Did not answer my topic</option><option value="unsafe">Concerning content</option><option value="other">Other issue</option></select></label>
                        <button class="admin-outline-button" type="submit">Send feedback</button>
                    </div>
                    <span class="ai-feedback-status" aria-live="polite"></span>
                </form>
            </section>
            @endif
        @endisset
    </div>

    <section class="panel ai-credit-history">
        <div class="panel-heading"><div><h2>AI credit activity</h2><p>Your balance is {{ number_format($creditBalance) }} credits. Credit pack purchases appear after payment is verified.</p></div><a class="admin-outline-button" href="{{ route('billing.entitlements') }}">View plans</a></div>
        @forelse($creditEntries as $entry)
            @php
                $entryLabel = match ($entry->entry_type) {
                    'grant' => 'Credits added',
                    'reserve' => 'Credits reserved',
                    'charge' => 'Lesson charged',
                    'release' => 'Credits returned',
                    default => 'Credit activity',
                };
                $entryDelta = match ($entry->entry_type) {
                    'grant' => '+'.number_format($entry->available_delta),
                    'reserve' => number_format($entry->reserved_delta).' reserved',
                    'charge' => number_format($entry->reserved_delta).' charged',
                    'release' => '+'.number_format($entry->available_delta).' returned',
                    default => '—',
                };
            @endphp
            <article class="ai-credit-entry">
                <div><strong>{{ $entryLabel }}</strong><small>{{ $entry->description ?: 'AI credit balance update' }}</small></div>
                <span class="ai-credit-delta ai-credit-{{ $entry->entry_type }}">{{ $entryDelta }}</span>
                <time datetime="{{ $entry->created_at->toIso8601String() }}">{{ $entry->created_at->timezone(config('app.timezone'))->format('M j, Y g:i A') }}</time>
            </article>
        @empty
            <div class="admin-empty"><strong>No AI credit activity yet</strong><span>Verified credit pack purchases and lesson usage will appear here.</span></div>
        @endforelse
        @if($creditEntries->hasPages())<div class="admin-pagination">{{ $creditEntries->links() }}</div>@endif
    </section>
    @if (isset($conversation) || isset($questionPreview))
        <script>
            (() => {
                const navigation = performance.getEntriesByType('navigation')[0];

                if (navigation?.type === 'reload') {
                    window.location.replace(@json(route('ai-tutor.index')));
                }
            })();
        </script>
    @endif
@endsection
