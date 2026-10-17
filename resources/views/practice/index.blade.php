@extends('layouts.workspace')

@section('title', 'Past questions practice')

@section('content')
    <div class="page-heading admin-heading"><div><span class="eyebrow">Past questions</span><h1>Choose a practice set</h1><p>Practice with questions that have been reviewed and cleared for use.</p></div><a class="admin-outline-button" href="{{ route('practice.history') }}">Practice history</a></div>
    <form class="panel admin-form practice-picker" method="GET" action="{{ route('practice.index') }}">
        <label>Examination and subject<select name="exam_subject_id" required><option value="">Choose an examination subject</option>@foreach($examSubjects as $item)<option value="{{ $item->id }}" @selected($selectedSubjectId == $item->id)>{{ $item->exam->examBody->code }} {{ $item->exam->code }} · {{ $item->subject->name }}</option>@endforeach</select></label>
        <div class="admin-form-row"><label>Year<select name="exam_year_id"><option value="">All available years</option>@foreach($years as $year)<option value="{{ $year->id }}" @selected($selectedYearId == $year->id)>{{ $year->label ?: $year->year }}</option>@endforeach</select></label><label>Questions<select name="question_count">@foreach([5,10,20,40] as $count)<option value="{{ $count }}" @selected((int) request('question_count', 10) === $count)>{{ $count }}</option>@endforeach</select></label></div>
        <button class="admin-outline-button" type="submit">Find questions</button>
        @if($availableCount !== null)<div class="practice-availability"><strong>{{ $availableCount }}</strong><span>questions currently available for this selection</span></div>@endif
    </form>
    @if($selectedSubjectId && $availableCount > 0)
        <form class="practice-start-form" method="POST" action="{{ route('practice.sessions.start') }}">@csrf
            <input type="hidden" name="exam_subject_id" value="{{ $selectedSubjectId }}"><input type="hidden" name="exam_year_id" value="{{ $selectedYearId }}"><input type="hidden" name="question_count" value="{{ min((int) request('question_count', 10), 40) }}">
            <button class="primary-button" type="submit">Start practice</button>
        </form>
    @endif
    <p class="practice-rights-note">Only published questions with current display, practice, and verified answer-key rights are included.</p>
@endsection
