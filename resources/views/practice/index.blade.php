@extends('layouts.workspace')

@section('title', 'Past questions practice')

@section('content')
    <div class="page-heading admin-heading"><div><h1>Choose a practice set</h1><p>Practice with questions that have been reviewed and cleared for use.</p></div><div class="admin-heading-actions"><a class="admin-outline-button" href="{{ route('practice.external') }}">Search partner questions</a><a class="admin-outline-button" href="{{ route('practice.history') }}">Practice history</a></div></div>
    <form class="panel admin-form practice-picker" method="GET" action="{{ route('practice.index') }}">
        <label>Examination and subject<select name="exam_subject_id" required><option value="">Choose an examination subject</option>@foreach($examSubjects as $item)<option value="{{ $item->id }}" @selected($selectedSubjectId == $item->id)>{{ $item->exam->examBody->code }} {{ $item->exam->code }} · {{ $item->subject->name }}</option>@endforeach</select></label>
        <div class="admin-form-row"><label>Year<select name="exam_year_id"><option value="">All available years</option>@foreach($years as $year)<option value="{{ $year->id }}" @selected($selectedYearId == $year->id)>{{ $year->label ?: $year->year }}</option>@endforeach</select></label><label>Syllabus topic<select name="topic_id"><option value="">All topics</option>@foreach($topics as $topic)<option value="{{ $topic->id }}" @selected($selectedTopicId == $topic->id)>{{ $topic->name }}</option>@endforeach</select></label></div>
        <div class="admin-form-row"><label>Question type<select name="question_type"><option value="">All available types</option>@foreach($questionTypes as $type)<option value="{{ $type }}" @selected($selectedQuestionType === $type)>{{ str_replace('_', ' ', ucfirst($type)) }}</option>@endforeach</select></label><label>Questions per set<select name="question_count">@foreach([5,10,20,40] as $count)<option value="{{ $count }}" @selected((int) request('question_count', 10) === $count)>{{ $count }}</option>@endforeach</select></label></div>
        <label>Search question text<input type="search" name="q" maxlength="120" value="{{ $search }}" placeholder="Search a word or phrase"></label>
        <button class="admin-outline-button" type="submit">Find questions</button>
        @if($availableCount !== null)<div class="practice-availability"><strong>{{ $availableCount }}</strong><span>questions currently available for this selection</span></div>@endif
    </form>
    @if($selectedSubjectId && $availableCount > 0)
        <form class="practice-start-form" method="POST" action="{{ route('practice.sessions.start') }}">@csrf
            <input type="hidden" name="exam_subject_id" value="{{ $selectedSubjectId }}"><input type="hidden" name="exam_year_id" value="{{ $selectedYearId }}"><input type="hidden" name="topic_id" value="{{ $selectedTopicId }}"><input type="hidden" name="question_type" value="{{ $selectedQuestionType }}"><input type="hidden" name="q" value="{{ $search }}"><input type="hidden" name="question_count" value="{{ min((int) request('question_count', 10), 40) }}">
            <button class="primary-button" type="submit">Start practice</button>
        </form>
    @endif
    @if($results)
        <section class="panel admin-panel practice-search-results"><div class="panel-heading"><div><h2>Matching questions</h2><p>Answer keys remain hidden during search.</p></div></div>
            @forelse($results as $question)
                <article class="practice-search-result"><div class="practice-search-meta"><span>{{ $question->examYear?->label ?: ($question->examYear?->year ?? 'Any year') }}</span><span>{{ str_replace('_', ' ', ucfirst($question->question_type)) }}</span>@if($question->difficulty)<span>{{ ucfirst($question->difficulty) }}</span>@endif</div><p>{{ \Illuminate\Support\Str::limit(strip_tags($question->currentVersion?->stem ?? ''), 260) }}</p>@if($question->topics->isNotEmpty())<div class="practice-search-topics">@foreach($question->topics as $topic)<span>{{ $topic->name }}</span>@endforeach</div>@endif</article>
            @empty
                <div class="admin-empty"><strong>No matching questions</strong><span>Try changing the year, topic, type, or search phrase.</span></div>
            @endforelse
            <div class="admin-pagination">{{ $results->links() }}</div>
        </section>
    @endif
    <p class="practice-rights-note">Only published questions with current display, practice, and verified answer-key rights are included.</p>
@endsection
