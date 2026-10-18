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
                <div class="admin-form-row">
                    <label>Examination<select name="exam_type" required><option value="">Choose an examination</option>@foreach(['jamb' => 'JAMB / UTME', 'waec' => 'WAEC / WASSCE', 'neco' => 'NECO', 'post_utme' => 'Post-UTME', 'university' => 'University'] as $value => $label)<option value="{{ $value }}" @selected(old('exam_type') === $value)>{{ $label }}</option>@endforeach</select></label>
                    <label>Subject<input name="subject" maxlength="80" value="{{ old('subject') }}" placeholder="e.g. Mathematics" required></label>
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
    <p class="practice-rights-note">Mock exam answers and results are temporary. They remain available for review for a limited time after submission.</p>
@endsection
