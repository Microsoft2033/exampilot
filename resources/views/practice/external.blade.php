@extends('layouts.workspace')

@section('title', 'Search partner questions')

@section('content')
    <div class="page-heading admin-heading">
        <div><h1>Search partner questions</h1><p>Search connected question providers while ExamPilot’s reviewed question bank grows.</p></div>
        <a class="admin-outline-button" href="{{ route('practice.index') }}">ExamPilot question bank</a>
    </div>

    <form class="panel admin-form practice-picker" method="GET" action="{{ route('practice.external') }}">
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
            <div class="external-search-submit"><span>Choose at least one filter to search.</span><button class="primary-button" type="submit">Search providers</button></div>
        </div>
        @if($errors->any())<div class="form-error" role="alert">{{ $errors->first() }}</div>@endif
        @if(session('status'))<div class="practice-availability" role="status">{{ session('status') }}</div>@endif
    </form>

    <section class="panel admin-panel external-source-panel">
        <div class="panel-heading"><div><h2>Connected sources</h2><p>Only sources with configured access and approved usage rights are queried.</p></div></div>
        <div class="external-source-list">
            @foreach($configuredSources as $source)
                <div class="external-source-row"><span class="external-source-dot {{ $source['available'] ? 'is-ready' : '' }}" aria-hidden="true"></span><strong>{{ $source['name'] }}</strong><span>{{ $source['available'] ? 'Available for search' : 'Not enabled or configured' }}</span></div>
            @endforeach
        </div>
    </section>

    @if($hasSearch)
        <section class="panel admin-panel practice-search-results external-results">
            <div class="panel-heading"><div><h2>Provider results</h2><p>Answer keys stay hidden until you submit a practice set. The returned answer keys are used for scoring.</p></div></div>

            @if($activeSourceCount === 0)
                <div class="admin-empty"><strong>No question providers are active</strong><span>An administrator must configure API credentials and confirm usage rights before provider searches can run.</span></div>
            @endif

            @foreach($providerErrors as $key => $message)
                <div class="external-provider-notice" role="status"><strong>{{ collect($configuredSources)->firstWhere('key', $key)['name'] ?? ucfirst($key) }}</strong><span>{{ $message }}</span></div>
            @endforeach

            @forelse($providerMeta as $key => $meta)
                <div class="external-provider-results">
                    <div class="external-provider-heading"><div><h3>{{ $meta['name'] }}</h3><span>{{ $meta['count'] }} question{{ $meta['count'] === 1 ? '' : 's' }} returned</span></div>@if($meta['attribution'])<small>{{ $meta['attribution'] }}</small>@endif</div>
                    @if($meta['gradable_count'] > 0)
                        <form class="external-start-form" method="POST" action="{{ route('practice.external.attempts.start') }}">@csrf<input type="hidden" name="search_id" value="{{ $searchId }}"><input type="hidden" name="provider" value="{{ $key }}"><span>{{ $meta['gradable_count'] }} question{{ $meta['gradable_count'] === 1 ? '' : 's' }} with answer keys</span><button class="primary-button" type="submit">Practice these questions</button></form>
                    @else
                        <p class="external-pagination-note">This source returned no questions with an answer key for scoring.</p>
                    @endif
                    @forelse($questionsByProvider[$key] as $index => $question)
                        <article class="practice-search-result external-question-card">
                            <div class="practice-search-meta">
                                @if($question['exam_type'])<span>{{ strtoupper(str_replace('_', ' ', $question['exam_type'])) }}</span>@endif
                                @if($question['subject'])<span>{{ $question['subject'] }}</span>@endif
                                @if($question['year'])<span>{{ $question['year'] }}</span>@endif
                                @if($question['institution'])<span>{{ $question['institution'] }}</span>@endif
                                <span>Partner question</span>
                            </div>
                            @if($question['passage'])<div class="external-question-passage">{!! nl2br(e(strip_tags($question['passage']))) !!}</div>@endif
                            <p>{{ $index + 1 }}. {!! nl2br(e(strip_tags($question['stem']))) !!}</p>
                            @if($question['image_url'])<img class="external-question-image" src="{{ $question['image_url'] }}" alt="Question illustration" loading="lazy">@endif
                            @if($question['options'])<ol class="external-question-options" type="A">@foreach($question['options'] as $option)<li>{!! nl2br(e(strip_tags($option))) !!}</li>@endforeach</ol>@endif
                        </article>
                    @empty
                        <div class="admin-empty"><strong>No questions matched from this source</strong><span>Try a broader examination, subject, or year filter.</span></div>
                    @endforelse
                    @if($meta['has_more'])<p class="external-pagination-note">More questions are available from this source. Provider pagination will be added with the practice attempt flow.</p>@endif
                </div>
            @empty
            @endforelse

            @if($hasSearch && $activeSourceCount > 0 && empty($providerMeta) && empty($providerErrors))
                <div class="admin-empty"><strong>No questions found</strong><span>Try a broader examination, subject, or year filter.</span></div>
            @endif
        </section>
    @endif
    <p class="practice-rights-note">Partner questions are used for this practice set and are not added to ExamPilot’s question bank.</p>
@endsection
