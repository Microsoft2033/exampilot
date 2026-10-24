@extends('layouts.admin')

@section('title', 'Review question')

@section('content')
    <div class="page-heading admin-heading"><div><a class="breadcrumb" href="{{ route('admin.content.questions.index') }}">Content admin <span aria-hidden="true">/</span> Question bank</a><h1>Question review</h1><p>{{ $question->question_number ? 'Question '.$question->question_number.' · ' : '' }}{{ $question->examYear?->year ?? 'Original practice' }}</p></div><span class="content-status content-status-{{ $question->status }}">{{ str_replace('_', ' ', ucfirst($question->status)) }}</span></div>

    <div class="admin-review-grid">
        <section class="panel admin-review-card"><div class="panel-heading"><div><h2>Question content</h2><p>Version {{ $question->currentVersion?->version_number }}</p></div></div><div class="admin-question-stem">{{ $question->currentVersion?->stem }}</div>
            @if ($question->currentVersion)
                @if($question->question_type === 'theory')
                    @foreach($question->currentVersion->answerKeys as $theoryKey)
                        <div class="admin-answer-key"><strong>Sample answer</strong><div>{{ $theoryKey->answer_payload['sample_answer'] ?? 'Not provided' }}</div></div>
                        @if($theoryKey->marking_notes)<div class="practice-explanation"><strong>Marking notes</strong><div>{{ $theoryKey->marking_notes }}</div></div>@endif
                        @if($theoryKey->accepted_answers)<div class="admin-review-meta"><span>Accepted alternatives<strong>{{ implode(' · ', $theoryKey->accepted_answers) }}</strong></span></div>@endif
                    @endforeach
                @else
                    <ol class="admin-options" type="A">@foreach ($question->currentVersion->options as $option)<li><span>{{ $option->option_key }}</span>{{ $option->option_text }}</li>@endforeach</ol>
                @endif
                <div class="admin-review-meta"><span>Source<strong>{{ $question->currentVersion->source?->name ?? 'Missing' }}</strong></span><span>Rights<strong>{{ $question->currentVersion->source?->rights_status ? str_replace('_', ' ', ucfirst($question->currentVersion->source->rights_status)) : 'Unknown' }}</strong></span><span>Topics<strong>{{ $question->topics->pluck('name')->join(', ') ?: 'Not tagged' }}</strong></span></div>
            @endif
        </section>
        <section class="panel admin-review-card"><div class="panel-heading"><div><h2>Answer key</h2><p>Visible to authorized content staff only.</p></div></div>
            @forelse ($question->currentVersion?->answerKeys ?? [] as $answerKey)
                <div class="admin-answer-key"><strong>{{ $answerKey->answer_type === 'option' ? strtoupper($answerKey->answer_payload['option'] ?? 'Unspecified') : 'Theory response' }}</strong><span class="content-status content-status-{{ $answerKey->verification_status }}">{{ str_replace('_', ' ', ucfirst($answerKey->verification_status)) }}</span></div>
                @if ($answerKey->verification_status !== 'verified' && $question->status === 'in_review')
                    @can('content.questions.review')<form method="POST" action="{{ route('admin.content.questions.answers.verify', [$question, $answerKey]) }}" class="admin-inline-form">@csrf<button class="admin-outline-button" type="submit">Verify answer</button></form>@endcan
                @endif
            @empty
                <p class="admin-empty">No answer key is attached to this version.</p>
            @endforelse
            @if ($question->currentVersion?->source)
                <div class="admin-rights-check"><strong>Allowed uses</strong><span>{{ implode(', ', $question->currentVersion->source->permitted_uses ?? []) ?: 'None recorded' }}</span><a href="{{ route('admin.content.sources.index') }}">Review source rights </a></div>
            @endif
        </section>
    </div>

    <section class="panel admin-review-actions"><div><h2>Workflow</h2><p>Draft, editorial review, verified answer and rights, published.</p></div><div class="admin-heading-actions">
        @if (in_array($question->status, ['published', 'blocked', 'retired'], true))
            @can('content.questions.manage')<a class="admin-outline-button" href="{{ route('admin.content.questions.revise', $question) }}">Create correction revision</a>@endcan
        @endif
        @if ($question->status === 'draft')
            @can('content.questions.manage')<form method="POST" action="{{ route('admin.content.questions.submit-review', $question) }}">@csrf<button class="primary-button" type="submit">Submit for review</button></form>@endcan
        @elseif ($question->status === 'in_review')
            @can('content.questions.review')<form method="POST" action="{{ route('admin.content.questions.publish', $question) }}">@csrf<button class="primary-button" type="submit">Publish question</button></form>@endcan
        @endif
    </div></section>

    @if ($question->status === 'in_review' && $question->currentVersion?->previous_question_status)
        @can('content.questions.review')
            <section class="panel admin-review-card">
                <div class="panel-heading"><div><h2>Reject this correction</h2><p>The previous version will be restored. If it no longer passes rights and answer checks, or still has open reports, it will remain blocked.</p></div></div>
                <form method="POST" action="{{ route('admin.content.questions.reject-revision', $question) }}" class="admin-inline-form">
                    @csrf
                    <div class="admin-field admin-field-wide"><label for="rejection_reason">Reason for rejection</label><textarea id="rejection_reason" name="rejection_reason" rows="3" maxlength="2000" required>{{ old('rejection_reason') }}</textarea>@error('rejection_reason')<small class="field-error">{{ $message }}</small>@enderror</div>
                    <button class="admin-outline-button" type="submit">Reject and restore prior version</button>
                </form>
            </section>
        @endcan
    @endif

    @if (in_array($question->status, ['published', 'blocked'], true))
        @can('content.questions.review')
            <section class="panel admin-review-card">
                <div class="panel-heading"><div><h2>Retire this question</h2><p>It will be removed from new practice sets. Existing sessions keep their version history.</p></div></div>
                <form method="POST" action="{{ route('admin.content.questions.retire', $question) }}" class="admin-inline-form">
                    @csrf
                    <div class="admin-field admin-field-wide">
                        <label for="retirement_reason">Reason for retirement</label>
                        <textarea id="retirement_reason" name="reason" rows="3" maxlength="2000" required>{{ old('reason') }}</textarea>
                        @error('retirement')
                            <small class="field-error">{{ $message }}</small>
                        @enderror
                        @error('reason')
                            <small class="field-error">{{ $message }}</small>
                        @enderror
                    </div>
                    <button class="admin-outline-button" type="submit">Retire question</button>
                </form>
            </section>
        @endcan
    @endif

    <section class="panel admin-review-card admin-explanation-review"><div class="panel-heading"><div><h2>Explanations</h2><p>Only independently reviewed explanations appear to students after submission.</p></div></div>
        @forelse($question->currentVersion?->explanations ?? [] as $explanation)
            <article class="admin-explanation-item"><div class="admin-explanation-content">{{ $explanation->body }}</div><div class="admin-review-meta"><span>Type<strong>{{ str_replace('_', ' ', ucfirst($explanation->explanation_type)) }}</strong></span><span>Status<strong>{{ str_replace('_', ' ', ucfirst($explanation->verification_status)) }}</strong></span><span>Author<strong>{{ $explanation->author?->name ?? 'Unknown' }}</strong></span>@if($explanation->reviewer)<span>Reviewed by<strong>{{ $explanation->reviewer->name }}</strong></span>@endif</div>
                @if($explanation->verification_status !== 'verified' && $question->status === 'in_review' && (int) $explanation->created_by !== (int) auth()->id())
                    @can('content.questions.review')<form method="POST" action="{{ route('admin.content.questions.explanations.verify', [$question, $explanation]) }}" class="admin-inline-form">@csrf<button class="admin-outline-button" type="submit">Verify explanation</button></form>@endcan
                @endif
            </article>
        @empty
            <p class="admin-empty">No explanation was added to this question version.</p>
        @endforelse
    </section>

    @if ($question->versions->count() > 1)
        <section class="panel admin-history"><div class="panel-heading"><div><h2>Version history</h2><p>Earlier practice sessions retain their original question version.</p></div></div>
            @foreach ($question->versions->sortByDesc('version_number') as $version)
                <article class="admin-history-row"><strong>Version {{ $version->version_number }}{{ $version->id === $question->current_version_id ? ' · Current' : '' }}</strong><span>{{ $version->change_summary ?: 'Initial version' }} · {{ $version->created_at?->format('M j, Y H:i') }} · {{ $version->createdBy?->name ?? 'Unknown editor' }}</span></article>
            @endforeach
        </section>
    @endif

    @if ($question->reviews->isNotEmpty())
        <section class="panel admin-history"><div class="panel-heading"><div><h2>Review history</h2><p>Recorded content decisions.</p></div></div>@foreach ($question->reviews->sortByDesc('reviewed_at') as $review)<div class="admin-history-row"><strong>{{ ucfirst($review->review_type) }} · {{ str_replace('_', ' ', ucfirst($review->decision)) }}</strong><span>{{ $review->reviewer->name }} · {{ $review->reviewed_at->format('M j, Y H:i') }}</span></div>@endforeach</section>
    @endif
@endsection
