@extends('layouts.workspace')

@section('title', 'Question practice')

@section('content')
    <div class="page-heading admin-heading">
        <div><h1>Question practice</h1><p>Find questions for your examination, subject, and year.</p></div>
        <a class="admin-outline-button" href="{{ route('practice.history') }}">Practice history</a>
    </div>

    <form class="panel admin-form practice-picker" method="GET" action="{{ route('practice.index') }}">
        <div class="admin-form-row" data-subject-picker>
            <label>Examination<select name="exam_type" data-subject-exam><option value="">Any examination</option>
                @foreach(['jamb' => 'JAMB / UTME', 'waec' => 'WAEC / WASSCE', 'neco' => 'NECO', 'post_utme' => 'Post-UTME', 'state' => 'State examination'] as $value => $label)
                    <option value="{{ $value }}" @selected($examType === $value)>{{ $label }}</option>
                @endforeach
            </select></label>
            <div class="subject-picker">
                <!-- <label>Search subjects<input type="search" data-subject-search placeholder="Type to find a subject" autocomplete="off"></label> -->
                <label>Subject<select name="subject" data-subject-select><option value="">Any subject</option>
                    @foreach($subjects as $subjectOption)
                        <option value="{{ $subjectOption['name'] }}" data-exam-types="{{ implode(',', $subjectOption['exam_types']) }}" data-search="{{ implode(' ', array_merge([$subjectOption['display_name'], $subjectOption['name']], $subjectOption['aliases'])) }}" @selected($subject === $subjectOption['name'])>{{ $subjectOption['display_name'] }}</option>
                    @endforeach
                </select></label>
                <small class="subject-search-empty" data-subject-empty hidden>No subjects match this search.</small>
            </div>
        </div>
        <div class="admin-form-row">
            <label>Year<input type="number" name="year" min="1990" max="2030" value="{{ $year }}" placeholder="Any year"></label>
            <div class="external-search-submit"><span>Choose at least one filter.</span><button class="primary-button" type="submit">Find questions</button></div>
        </div>
        @if($errors->any())<div class="form-error" role="alert">{{ $errors->first() }}</div>@endif
        @if(session('status'))<div class="practice-availability" role="status">{{ session('status') }}</div>@endif
    </form>

    @if($hasSearch)
        <section class="panel admin-panel practice-search-results external-results">
            <div class="panel-heading"><div><h2>Matching questions <span class="external-question-count">{{ count($questions) }} returned</span></h2><p>Answer keys are kept hidden until you submit your practice set.</p></div></div>

            @if($activeSourceCount === 0)
                <div class="admin-empty"><strong>Question search is temporarily unavailable</strong><span>Try again later.</span></div>
            @elseif($hasSearchIssues)
                <div class="external-provider-notice" role="status">The search returned {{ count($questions) }} questions, but the provider could not finish loading every page. You can use the questions shown below; try again later for the complete set.</div>
            @endif

            @if($gradableCount > 0)
                <form class="external-practice-form" method="POST" action="{{ route('practice.attempts.start') }}">
                    @csrf<input type="hidden" name="search_id" value="{{ $searchId }}">
            @endif

            @forelse($questions as $index => $question)
                <article class="practice-search-result external-question-card">
                    <div class="practice-question-heading"><span>Question {{ (($pageNumber - 1) * 20) + $index + 1 }}</span></div>
                    <div class="practice-search-meta">
                        @if($question['exam_type'])<span>{{ strtoupper(str_replace('_', ' ', $question['exam_type'])) }}</span>@endif
                        @if($question['subject'])<span>{{ $question['subject'] }}</span>@endif
                        @if($question['year'])<span>{{ $question['year'] }}</span>@endif
                        @if($question['institution'])<span>{{ $question['institution'] }}</span>@endif
                    </div>
                    @if($question['passage'])<div class="external-question-passage">{{ \App\Support\QuestionTextFormatter::format($question['passage']) }}</div>@endif
                    <div class="external-question-stem">{{ \App\Support\QuestionTextFormatter::format($question['stem']) }}</div>
                    @if($question['image_url'])<img class="external-question-image" src="{{ $question['image_url'] }}" alt="Question illustration" loading="lazy">@endif
                    @if($question['options'])
                        @if($question['gradable'])
                            <div class="practice-options external-question-options">
                                @foreach($question['options'] as $key => $option)
                                    <label class="practice-option external-search-option">
                                        <input type="radio" name="answers[{{ $index }}]" value="{{ $key }}" @checked(old('answers.'.$index) === $key)>
                                        <span class="practice-option-key">{{ $key }}</span>
                                        <span>{{ \App\Support\QuestionTextFormatter::format($option) }}</span>
                                    </label>
                                @endforeach
                            </div>
                        @else
                            <div class="external-question-options">@foreach($question['options'] as $key => $option)<div class="external-question-option"><span class="practice-option-key">{{ $key }}</span><span>{{ \App\Support\QuestionTextFormatter::format($option) }}</span></div>@endforeach</div>
                        @endif
                    @endif
                    @unless($question['gradable'])<small class="external-unscored-note">No verified answer key is available, so this question won’t be included in scored practice.</small>@endunless
                    @if($question['attribution'] && ($question['attribution_url'] !== 'https://aloc.com.ng' || config('past_questions.providers.aloc.attribution_required', true)))
                        <small class="external-attribution">@if($question['attribution_url'])<a href="{{ $question['attribution_url'] }}" target="_blank" rel="noopener noreferrer">{{ $question['attribution'] }}</a>@else{{ $question['attribution'] }}@endif</small>
                    @endif
                </article>
            @empty
                <div class="admin-empty"><strong>No questions are available for this exam, subject, and year</strong><span>Coverage varies by exam, subject, and year. Try another combination.</span></div>
            @endforelse

            @if($gradableCount > 0)
                <div class="external-start-form">
                    <span>{{ $gradableCount }} questions available to practise. Your selections will carry into the practice set.</span>
                    <button class="primary-button" type="submit">Start practice</button>
                </div>
                </form>
            @endif

            @if($previousPageCursor !== null || $nextPageCursor !== null)
                <nav class="external-question-pagination" aria-label="Past question pages">
                    @if($previousPageCursor !== null)
                        <a class="admin-outline-button" href="{{ route('practice.index', array_filter(['exam_type' => $examType, 'subject' => $subject, 'year' => $year, 'page_cursor' => $previousPageCursor], static fn ($value) => $value !== null && $value !== '')) }}">Previous page</a>
                    @endif
                    <span>Page {{ $pageNumber }}</span>
                    @if($nextPageCursor !== null)
                        <a class="admin-outline-button" href="{{ route('practice.index', array_filter(['exam_type' => $examType, 'subject' => $subject, 'year' => $year, 'page_cursor' => $nextPageCursor], static fn ($value) => $value !== null && $value !== '')) }}">Next page</a>
                    @endif
                </nav>
            @endif
        </section>
    @endif
    <p class="practice-rights-note">Your practice set is temporary and is not added to permanent progress history.</p>
@endsection
