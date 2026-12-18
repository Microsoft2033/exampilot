@extends('layouts.workspace')

@section('title', 'Syllabus')

@section('content')
<div class="page-heading admin-heading">
<div><h1>Syllabus</h1><p>Browse the official topic outline for your examination and subject.</p></div>
</div>

<form class="panel admin-form practice-picker" method="GET" action="{{ route('syllabus.index') }}">
<div class="admin-form-row">
<label>Examination<select name="exam_type"><option value="">Any examination</option>
@foreach(['jamb' => 'JAMB / UTME', 'waec' => 'WAEC / WASSCE', 'neco' => 'NECO', 'post_utme' => 'Post-UTME', 'university' => 'University'] as $value => $label)
<option value="{{ $value }}" @selected($examType === $value)>{{ $label }}</option>
@endforeach
</select></label>
<label>Subject<input name="subject" maxlength="80" value="{{ $subject }}" placeholder="e.g. Mathematics" required></label>
</div>
<div class="external-search-submit"><span>Choose at least one filter.</span><button class="primary-button" type="submit">Load syllabus</button></div>
@if($errors->any())<div class="form-error" role="alert">{{ $errors->first() }}</div>@endif
@if(session('status'))<div class="practice-availability" role="status">{{ session('status') }}</div>@endif
</form>

@if($hasFilters)
<section class="panel admin-panel practice-search-results">
<div class="panel-heading"><div><h2>Topic outline</h2><p>{{ count($topics) }} {{ \Illuminate\Support\Str::plural('topic', count($topics)) }} listed. Outlines refresh from the syllabus source.</p></div></div>

@if($activeSourceCount === 0)
<div class="admin-empty"><strong>Syllabus is temporarily unavailable</strong><span>The syllabus source is not currently configured. Try again later.</span></div>
@else
@if($hasSearchIssues)
<div class="external-provider-notice" role="status">Some syllabus content could not be loaded. The outline below may be incomplete.</div>
@endif

@forelse($topics as $topic)
<article class="practice-search-result">
<div class="practice-search-meta">
@if($topic['exam_type'])<span>{{ strtoupper(str_replace('_', ' ', $topic['exam_type'])) }}</span>@endif
@if($topic['subject'])<span>{{ $topic['subject'] }}</span>@endif
</div>
<p><strong>{{ $topic['title'] }}</strong></p>
@if($topic['description'])<p>{{ $topic['description'] }}</p>@endif
@if(count($topic['objectives']) > 0)
<ul class="syllabus-objectives">
@foreach($topic['objectives'] as $objective)<li>{{ $objective }}</li>@endforeach
</ul>
@endif
@if(count($topic['subtopics']) > 0)
<div class="syllabus-subtopics">
@foreach($topic['subtopics'] as $subtopic)
<div class="syllabus-subtopic"><strong>{{ $subtopic['title'] }}</strong>
@if($subtopic['description'])<p>{{ $subtopic['description'] }}</p>@endif
@if(count($subtopic['objectives']) > 0)
<ul>@foreach($subtopic['objectives'] as $objective)<li>{{ $objective }}</li>@endforeach</ul>
@endif
</div>
@endforeach
</div>
@endif
<div class="external-start-form">
<a class="primary-button" href="{{ route('practice.index', array_filter(['exam_type' => $topic['exam_type'], 'subject' => $topic['subject']])) }}">Practise this subject</a>
</div>
</article>
@empty
<div class="admin-empty"><strong>No syllabus topics found</strong><span>Try a broader examination or subject.</span></div>
@endforelse
@endif
</section>
@if($attribution)<p class="practice-rights-note">{{ $attribution }}</p>@endif
@endif
@endsection
