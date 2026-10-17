@extends('layouts.workspace')

@section('title', 'Mock exams')

@section('content')
    <div class="page-heading admin-heading"><div><span class="eyebrow">Timed assessment</span><h1>Mock exams</h1><p>Take a timed practice paper made from ExamPilot questions that are cleared for practice.</p></div></div>
    <section class="panel admin-form practice-picker">
        <div class="panel-heading"><div><h2>Set up a paper</h2><p>Each paper uses one subject. Your deadline and question set are fixed when you start.</p></div></div>
        <form method="GET" action="{{ route('mock-exams.index') }}" class="admin-form">
            <label>Examination and subject<select name="exam_subject_id" required><option value="">Choose a subject</option>@foreach($subjects as $item)<option value="{{ $item->id }}" @selected($selected == $item->id)>{{ $item->exam->examBody->code }} {{ $item->exam->code }} · {{ $item->subject->name }}</option>@endforeach</select></label>
            <label>Year<select name="exam_year_id"><option value="">Any available year</option>@foreach($years as $year)<option value="{{ $year->id }}" @selected($yearId == $year->id)>{{ $year->label ?: $year->year }}</option>@endforeach</select></label>
            <button class="admin-outline-button" type="submit">Check availability</button>
        </form>
        @if($selected)
            <p class="practice-availability"><strong>{{ $availableCount }}</strong><span>verified questions available for this selection</span></p>
            @if($availableCount > 0)
                <form method="POST" action="{{ route('mock-exams.attempts.start') }}" class="admin-form">@csrf
                    <input type="hidden" name="exam_subject_id" value="{{ $selected }}"><input type="hidden" name="exam_year_id" value="{{ $yearId }}">
                    <div class="admin-form-row"><label>Number of questions<select name="question_count">@foreach([10,20,40] as $count)@if($availableCount >= $count)<option value="{{ $count }}">{{ $count }} questions</option>@endif @endforeach</select></label><label>Time limit<select name="duration_minutes">@foreach([30,60,90,120] as $minutes)<option value="{{ $minutes }}">{{ $minutes }} minutes</option>@endforeach</select></label></div>
                    <button class="primary-button" type="submit">Start timed mock exam</button>
                </form>
            @endif
        @endif
    </section>
    <section class="panel admin-panel" style="margin-top:1.5rem"><div class="panel-heading"><div><h2>Your attempts</h2><p>Open an active paper to continue before its deadline, or review a submitted result.</p></div></div>
        @forelse($attempts as $item)
            <a class="practice-search-result" href="{{ route('mock-exams.attempts.show', $item) }}"><div class="practice-search-meta"><span>{{ $item->examSubject->exam->examBody->code }} {{ $item->examSubject->exam->code }} · {{ $item->examSubject->subject->name }}</span><span>{{ str_replace('_', ' ', ucfirst($item->status)) }}</span></div><p>{{ $item->questions()->count() }} questions · {{ intdiv($item->duration_seconds, 60) }} minutes · {{ $item->created_at->format('M j, Y g:i A') }}@if($item->percentage !== null) · Score {{ $item->percentage }}%@endif</p></a>
        @empty <div class="admin-empty"><strong>No mock exams yet</strong><span>Choose an exam above to start your first timed paper.</span></div> @endforelse
        <div class="admin-pagination">{{ $attempts->links() }}</div>
    </section>
    <p class="practice-rights-note">Mock exams are for practice only. They are not official exam registration or results.</p>
@endsection
