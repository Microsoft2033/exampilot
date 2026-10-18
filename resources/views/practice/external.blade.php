@extends('layouts.workspace')

@section('title', 'Question practice')

@section('content')
    <div class="page-heading admin-heading">
        <div><h1>Question practice</h1><p>Find questions for your examination, subject, and year.</p></div>
        <a class="admin-outline-button" href="{{ route('practice.history') }}">Practice history</a>
    </div>

    <form class="panel admin-form practice-picker" method="GET" action="{{ route('practice.index') }}">
        <div class="admin-form-row">
            <label>Examination<select name="exam_type"><option value="">Any examination</option>
                @foreach(['jamb' => 'JAMB / UTME', 'waec' => 'WAEC / WASSCE', 'neco' => 'NECO', 'post_utme' => 'Post-UTME', 'university' => 'University'] as $value => $label)
                    <option value="{{ $value }}" @selected($examType === $value)>{{ $label }}</option>
                @endforeach
            </select></label>
            <label>Subject<input name="subject" maxlength="80" value="{{ $subject }}" placeholder="e.g. Mathematics"></label>
        </div>
        <div class="admin-form-row">
            <label>Year<input type="number" name="year" min="1900" max="2100" value="{{ $year }}" placeholder="Any year"></label>
            <div class="external-search-submit"><span>Choose at least one filter.</span><button class="primary-button" type="submit">Find questions</button></div>
        </div>
        @if($errors->any())<div class="form-error" role="alert">{{ $errors->first() }}</div>@endif
        @if(session('status'))<div class="practice-availability" role="status">{{ session('status') }}</div>@endif
    </form>

    @if($hasSearch)
        <section class="panel admin-panel practice-search-results external-results">
            <div class="panel-heading"><div><h2>Matching questions</h2><p>Answer keys are kept hidden until you submit your practice set.</p></div></div>

            @if($activeSourceCount === 0)
                <div class="admin-empty"><strong>Question search is temporarily unavailable</strong><span>Try again later.</span></div>
            @elseif($hasSearchIssues)
                <div class="external-provider-notice" role="status">Some matching questions could not be loaded. You can still use the questions shown below.</div>
            @endif

            @forelse($questions as $index => $question)
                <article class="practice-search-result external-question-card">
                    <div class="practice-search-meta">
                        @if($question['exam_type'])<span>{{ strtoupper(str_replace('_', ' ', $question['exam_type'])) }}</span>@endif
                        @if($question['subject'])<span>{{ $question['subject'] }}</span>@endif
                        @if($question['year'])<span>{{ $question['year'] }}</span>@endif
                        @if($question['institution'])<span>{{ $question['institution'] }}</span>@endif
                    </div>
                    @if($question['passage'])<div class="external-question-passage">{!! nl2br(e(strip_tags($question['passage']))) !!}</div>@endif
                    <p>{!! nl2br(e(strip_tags($question['stem']))) !!}</p>
                    @if($question['image_url'])<img class="external-question-image" src="{{ $question['image_url'] }}" alt="Question illustration" loading="lazy">@endif
                    @if($question['options'])<ol class="external-question-options" type="A">@foreach($question['options'] as $option)<li>{!! nl2br(e(strip_tags($option))) !!}</li>@endforeach</ol>@endif
                    @if($question['attribution'])
                        <small class="external-attribution">@if($question['attribution_url'])<a href="{{ $question['attribution_url'] }}" target="_blank" rel="noopener noreferrer">{{ $question['attribution'] }}</a>@else{{ $question['attribution'] }}@endif</small>
                    @endif
                </article>
            @empty
                <div class="admin-empty"><strong>No questions found</strong><span>Try a broader examination, subject, or year.</span></div>
            @endforelse

            @if($gradableCount > 0)
                <form class="external-start-form" method="POST" action="{{ route('practice.attempts.start') }}">
                    @csrf<input type="hidden" name="search_id" value="{{ $searchId }}">
                    <span>{{ $gradableCount }} questions available to practise</span>
                    <button class="primary-button" type="submit">Start practice</button>
                </form>
            @endif
        </section>
    @endif
    <p class="practice-rights-note">Your practice set is temporary and is not added to permanent progress history.</p>
@endsection
