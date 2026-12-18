@extends('layouts.app')

@section('title', $examBody->code.' '.$exam->code)

@section('content')
    <section class="catalogue-hero">
        <div class="shell">
            <a class="breadcrumb" href="{{ route('exams.index') }}">Examinations <span aria-hidden="true">/</span> {{ $examBody->code }} <span aria-hidden="true">/</span> {{ $exam->code }}</a>

            <h1>{{ $exam->name }}</h1>
            <p>Choose a subject to search for available practice questions.</p>
            <p class="independent-note">ExamPilot is an independent study platform and is not affiliated with or endorsed by {{ $examBody->name }}.</p>
        </div>
    </section>

    <section class="catalogue-section">
        <div class="shell">
            <div class="section-heading section-heading-left"><h2>Subjects</h2><p>Choose what you want to prepare for.</p></div>
            @if ($examSubjects->isEmpty())
                <div class="empty-state"><h2>No subjects listed yet</h2><p>We’re preparing this catalogue. Please check back soon.</p></div>
            @else
                <div class="subject-grid">
                    @foreach ($examSubjects as $examSubject)
                        @php($subject = $examSubject->subject)
                        <article class="subject-card">
                            <div class="subject-card-heading">
                                <span class="subject-mark" aria-hidden="true">{{ strtoupper(substr($subject->name, 0, 1)) }}</span>
                                <div><h3>{{ $subject->name }}</h3><p>{{ $subject->description }}</p></div>
                            </div>
                            @php($practiceExamType = match (strtolower($examBody->code)) { 'jamb', 'utme' => 'jamb', 'waec', 'wassce' => 'waec', 'neco' => 'neco', default => null })
                            <a class="subject-status" href="{{ route('practice.index', array_filter(['exam_type' => $practiceExamType, 'subject' => $subject->name])) }}">Browse available practice</a>
                            <form method="POST" action="{{ route('practice.sessions.start') }}" class="catalogue-practice-form" aria-label="Start {{ $subject->name }} practice">
                                @csrf
                                <input type="hidden" name="exam_subject_id" value="{{ $examSubject->id }}">
                                <p class="catalogue-practice-title">Build a practice set</p>
                                <div class="catalogue-practice-fields">
                                    <label>Question type<select name="question_type"><option value="single_choice">Objective</option>@if(strtoupper($examBody->code) !== 'JAMB')<option value="theory">Theory</option>@endif</select></label>
                                    <label>Number of questions<select name="question_count">@foreach([5, 10, 20, 40] as $count)<option value="{{ $count }}">{{ $count }}</option>@endforeach</select></label>
                                </div>
                                <button class="primary-button" type="submit">Start practice</button>
                            </form>
                        </article>
                    @endforeach
                </div>
            @endif
            <!-- <div class="rights-note"><strong>Question availability depends on connected sources</strong><span>Available subjects and years may vary by examination.</span></div> -->
        </div>
    </section>
@endsection
