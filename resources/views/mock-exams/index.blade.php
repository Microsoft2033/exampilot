@extends('layouts.workspace')

@section('title', 'Mock exams')

@section('content')
    <div class="page-heading admin-heading"><div><h1>Mock exams</h1><p>Build a timed paper for your examination and subject.</p></div></div>
    <section class="panel admin-form practice-picker">
        <div class="panel-heading"><div><h2>Set up a paper</h2><p>Questions are fetched when you start. Your answers save as you go, and the timer starts immediately.</p></div></div>
        @if(! $canStartMockExam)
            <div class="admin-empty"><strong>A plan is required to start a timed mock exam</strong><span>Choose an available plan that includes mock exams. You can continue practising individual questions for free.</span><a class="primary-button" href="{{ route('billing.entitlements') }}">View plans</a></div>
        @elseif($activeSourceCount === 0)
            <div class="admin-empty"><strong>Timed mock exams are temporarily unavailable</strong><span>Question providers are not currently configured.</span></div>
        @else
            <form method="POST" action="{{ route('mock-exams.attempts.start') }}" class="admin-form">
                @csrf
                <div class="admin-form-row" data-subject-picker>
                    <label>Examination<select name="exam_type" data-subject-exam required><option value="">Choose an examination</option>@foreach(['jamb' => 'JAMB / UTME', 'waec' => 'WAEC / WASSCE', 'neco' => 'NECO', 'post_utme' => 'Post-UTME', 'state' => 'State examination'] as $value => $label)<option value="{{ $value }}" @selected($selectedExamType === $value)>{{ $label }}</option>@endforeach</select></label>
                    <div class="subject-picker">
                        <!-- <label>Search subjects<input type="search" data-subject-search placeholder="Type to find a subject" value="{{ $selectedSubject ? collect($subjects)->firstWhere('name', $selectedSubject)['display_name'] ?? '' : '' }}" autocomplete="off"></label> -->
                        <label>Subject<select name="subject" data-subject-select required><option value="">Choose a subject</option>@foreach($subjects as $subjectOption)<option value="{{ $subjectOption['name'] }}" data-exam-types="{{ implode(',', $subjectOption['exam_types']) }}" data-search="{{ implode(' ', array_merge([$subjectOption['display_name'], $subjectOption['name']], $subjectOption['aliases'])) }}" @selected($selectedSubject === $subjectOption['name'])>{{ $subjectOption['display_name'] }}</option>@endforeach</select></label>
                        <small class="subject-search-empty" data-subject-empty hidden>No subjects match this search.</small>
                    </div>
                </div>
                <div class="admin-form-row">
                    <label>Year <span>(optional)</span><input type="number" name="year" min="1900" max="2100" value="{{ old('year') }}" placeholder="Any year"></label>
                    <label>Number of questions<select name="question_count" required>@foreach([10,20,40] as $count)<option value="{{ $count }}" @selected(old('question_count', 10) == $count)>{{ $count }} questions</option>@endforeach</select></label>
                </div>
                <label>Time limit<select name="duration_minutes" required>@foreach([30,60,90,120] as $minutes)<option value="{{ $minutes }}" @selected(old('duration_minutes', 30) == $minutes)>{{ $minutes }} minutes</option>@endforeach</select></label>
                @if($errors->any())<div class="form-error" role="alert">{{ $errors->first() }}</div>@endif
                @if(session('status'))<div class="practice-availability" role="status">{{ session('status') }}</div>@endif
                <button class="primary-button" type="submit">Fetch questions and start exam</button>
            </form>
        @endif
    </section>
    @if($canStartMockExam && $blueprints->isNotEmpty())
    <section class="panel">
        <div class="panel-heading"><div><h2>Saved papers</h2><p>Staff-designed papers from the reviewed question bank. Results are saved permanently.</p></div><div><a href="{{ route('local-mock-exams.history') }}">Past papers</a></div></div>
        <div class="table-wrap"><table class="admin-table">
            <thead><tr><th>Paper</th><th>Sections</th><th>Questions</th><th>Duration</th><th></th></tr></thead>
            <tbody>
            @foreach($blueprints as $blueprint)
                <tr>
                    <td><strong>{{ $blueprint->name }}</strong><br><small>{{ strtoupper($blueprint->exam_type) }}</small></td>
                    <td>{{ $blueprint->sections->map(fn ($s) => $s->examSubject?->subject?->name)->filter()->join(', ') }}</td>
                    <td>{{ $blueprint->sections->sum('question_count') }}</td>
                    <td>{{ $blueprint->duration_minutes }} min</td>
                    <td><form method="POST" action="{{ route('local-mock-exams.start', $blueprint) }}">@csrf<button class="primary-button" type="submit">Start</button></form></td>
                </tr>
            @endforeach
            </tbody>
        </table></div>
    </section>
    @endif
    <p class="practice-rights-note">Mock exam answers and results are temporary. They remain available for review for a limited time after submission.</p>
@endsection
