@extends('layouts.workspace')

@section('title', $session->status === 'submitted' ? 'Practice results' : 'Practice questions')

@section('content')
    <div class="page-heading admin-heading"><div><h1>{{ $session->status === 'submitted' ? 'Practice results' : 'Your practice set' }}</h1><p>{{ $session->questions->count() }} questions · Started {{ $session->started_at->format('M j, Y H:i') }}</p></div><div class="practice-heading-actions">@if($session->status === 'in_progress')<button class="admin-outline-button" type="button" data-offline-pack-download data-pack-url="{{ route('offline.practice.pack', $session) }}">Save for offline</button>@endif<a class="admin-outline-button" href="{{ route('practice.index') }}">New practice</a></div></div>
    @if($session->status === 'in_progress')
        <p class="practice-rights-note" data-offline-pack-status role="status" aria-live="polite">Offline copies are available only when the content source permits offline use. Packs are stored on this device and cleared when you sign out.</p>
        <p class="practice-rights-note"><a href="/offline-practice.html">Open saved offline practice</a></p>
    @endif

    @if($session->status === 'submitted')
        @php($gradedItems = $session->questions->filter(fn ($item) => $item->question->question_type === 'single_choice' && $item->response?->is_correct !== null))
        @php($correctCount = $gradedItems->filter(fn ($item) => $item->response->is_correct)->count())
        @php($gradedTheory = $session->questions->filter(fn ($item) => $item->question->question_type === 'theory' && $item->response?->evaluated_at !== null))
        @php($theoryMarksAwarded = $gradedTheory->sum(fn ($item) => (float) ($item->response?->marks_awarded ?? 0)))
        @php($theoryMarksAvailable = $gradedTheory->sum(fn ($item) => (float) ($item->marks_available ?? 0)))
        @php($pendingTheoryCount = $session->questions->filter(fn ($item) => $item->question->question_type === 'theory' && $item->response?->evaluated_at === null && filled($item->response?->response_payload['text'] ?? null))->count())
        @if($gradedItems->isNotEmpty())<div class="practice-score panel"><span>Objective score</span><strong>{{ $correctCount }} / {{ $gradedItems->count() }}</strong><span>{{ round($correctCount / $gradedItems->count() * 100) }}% correct</span></div>@endif
        @if($pendingTheoryCount > 0)<div class="practice-rights-note">{{ $pendingTheoryCount }} theory response(s) need manual grading and are excluded from this score.</div>@endif
        @if($gradedTheory->isNotEmpty())<div class="practice-score panel"><span>Theory marks</span><strong>{{ rtrim(rtrim(number_format($theoryMarksAwarded, 2), '0'), '.') }} / {{ rtrim(rtrim(number_format($theoryMarksAvailable, 2), '0'), '.') }}</strong><span>Marked by the ExamPilot content team</span></div>@endif
        @if(!$canReviewAnswers)<p class="practice-rights-note">Question review is unavailable because content rights have changed. Your recorded score remains available.</p>@endif
    @endif
    @if($session->status === 'abandoned')<p class="practice-rights-note">This set is no longer active. The questions or their usage rights changed while it was open.</p>@endif

    @if($session->status === 'in_progress' || ($session->status === 'submitted' && $canReviewAnswers))
    <form class="practice-questions" method="POST" action="{{ route('practice.sessions.submit', $session) }}" enctype="multipart/form-data">
        @csrf
        @if($session->status === 'submitted')<input type="hidden" name="practice_session_id" value="{{ $session->id }}">@endif
        @foreach($session->questions as $item)
            <article class="panel practice-question-card">
                @php($approvedExplanation = $canReviewAnswers ? $item->version->explanations->first(fn ($explanation) => $explanation->verification_status === 'verified' && ($explanation->source === null || $explanation->source->allows('explanation'))) : null)
                <div class="practice-question-heading"><span>Question {{ $item->position }}</span>@if($item->marks_available)<span>{{ $item->marks_available }} marks</span>@endif</div>
                @if($item->version->source?->source_type === 'original')<span class="question-origin-badge">ExamPilot Original Practice · Reviewed</span>@endif
                <div class="admin-question-stem">{{ $item->version->stem }}</div>
                @if($item->question->question_type === 'theory')
                    <label class="practice-theory-answer" for="answer-{{ $item->id }}">Your answer</label>
                    @php($answerOcrPreview = session('answer_ocr_preview'))
                    @php($answerText = is_array($answerOcrPreview) && (int) ($answerOcrPreview['question_id'] ?? 0) === (int) $item->id ? $answerOcrPreview['text'] : old('answers.'.$item->id, $item->response?->response_payload['text'] ?? ''))
                    @if(is_array($answerOcrPreview) && (int) ($answerOcrPreview['question_id'] ?? 0) === (int) $item->id)<p class="practice-rights-note" role="status">Text extracted from your image. Review and edit it below before submitting your answers.</p>@endif
                    <textarea id="answer-{{ $item->id }}" name="answers[{{ $item->id }}]" rows="7" maxlength="20000" placeholder="Write your answer here" @disabled($session->status !== 'in_progress')>{{ $answerText }}</textarea>
                    @if($session->status === 'in_progress')
                        <label class="practice-theory-answer" for="answer-image-{{ $item->id }}">Or upload a photo of your written answer</label>
                        <input id="answer-image-{{ $item->id }}" type="file" name="answer_image[{{ $item->id }}]" accept="image/jpeg,image/png,image/webp">
                        <button class="admin-outline-button" type="submit" formmethod="POST" formaction="{{ route('practice.sessions.answer-image', [$session, $item]) }}" formnovalidate>Extract text for preview</button>
                        <small>JPG, PNG, or WebP up to 8 MB. OCR is a draft: check and edit every word before submitting.</small>
                        @if($errors->has('answer_image.'.$item->id))<p class="practice-rights-note" role="alert">{{ $errors->first('answer_image.'.$item->id) }}</p>@endif
                    @endif
                    @if($session->status === 'submitted' && $canReviewAnswers)
                        @php($theoryKey = $item->version->answerKeys->first(fn ($key) => $key->verification_status === 'verified' && ($key->source ?? $item->version->source)?->allows('answer_key')))
                        @if($theoryKey)<div class="practice-explanation"><strong>Sample answer</strong><div>{{ $theoryKey->answer_payload['sample_answer'] ?? '' }}</div>@if($theoryKey->marking_notes)<strong>Marking guidance</strong><div>{{ $theoryKey->marking_notes }}</div>@endif</div>@endif
                        @if(!$item->response?->evaluated_at)<p class="practice-rights-note">Your written response has not been graded.</p>@endif
                    @endif
                    @if($session->status === 'submitted' && $item->response?->evaluated_at)
                        <div class="practice-explanation"><strong>Marks awarded: {{ $item->response->marks_awarded }} / {{ $item->marks_available }}</strong>@if($item->response->feedback)<div>{{ $item->response->feedback }}</div>@endif</div>
                    @endif
                @else
                <div class="practice-options">
                    @foreach($item->version->options as $option)
                        @php($selected = $item->response?->response_payload['option'] ?? null)
                        @php($answerKey = $canReviewAnswers ? $item->version->answerKeys->first(fn ($key) => $key->verification_status === 'verified' && ($key->source ?? $item->version->source)?->allows('answer_key')) : null)
                        <label class="practice-option {{ $session->status === 'submitted' && $selected === $option->option_key ? ($item->response->is_correct ? 'is-correct' : 'is-incorrect') : '' }} {{ $session->status === 'submitted' && $canReviewAnswers && ($answerKey->answer_payload['option'] ?? null) === $option->option_key ? 'is-answer' : '' }}">
                            <input type="radio" name="answers[{{ $item->id }}]" value="{{ $option->option_key }}" @checked($selected === $option->option_key) @disabled($session->status !== 'in_progress')>
                            <span class="practice-option-key">{{ $option->option_key }}</span><span>{{ $option->option_text }}</span>
                            @if($session->status === 'submitted' && $canReviewAnswers && ($answerKey->answer_payload['option'] ?? null) === $option->option_key)<strong>Correct answer</strong>@endif
                        </label>
                    @endforeach
                </div>
                @endif
                @if($session->status === 'submitted' && $approvedExplanation)
                    <div class="practice-explanation"><strong>Reviewed explanation</strong><div>{{ $approvedExplanation->body }}</div></div>
                @endif
                @if($session->status === 'submitted' && $canReviewAnswers && $item->version->source?->allows('ai_process'))
                    <button class="admin-outline-button" type="submit" formaction="{{ route('ai-tutor.question.explain', $item->question_id) }}" formmethod="POST" name="idempotency_key" value="{{ \Illuminate\Support\Str::uuid() }}">Explain this question with AI</button>
                @endif
                @if($session->status === 'submitted')
                    <details class="practice-report-details"><summary>Report a problem with this question</summary>
                        <form method="POST" action="{{ route('practice.questions.report', [$session, $item->question_id]) }}" class="practice-report-form">@csrf
                            <label>What needs review?<select name="report_type" required><option value="wrong_answer">Answer may be incorrect</option><option value="unclear">Question is unclear</option><option value="duplicate">Possible duplicate</option><option value="rights">Content or rights concern</option><option value="other">Other issue</option></select></label>
                            <label>Details (optional)<textarea name="details" rows="2" maxlength="2000" placeholder="Tell the review team what you noticed"></textarea></label>
                            <button class="admin-outline-button" type="submit">Send report</button>
                        </form>
                    </details>
                @endif
                @if($session->status === 'submitted' && !$item->response?->response_payload)<p class="practice-unanswered">Not answered</p>@endif
            </article>
        @endforeach
        @if($session->status === 'in_progress')<div class="practice-submit-row"><span>Your score is calculated after you submit.</span><button class="primary-button" type="submit">Submit practice</button></div>@endif
    </form>
    @endif
@endsection
