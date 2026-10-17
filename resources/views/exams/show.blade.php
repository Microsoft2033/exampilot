@extends('layouts.workspace')

@section('title', $examBody->code.' '.$exam->code)

@section('content')
    <section class="catalogue-hero">
        <div class="shell">
            <a class="breadcrumb" href="{{ route('exams.index') }}">Examinations <span aria-hidden="true">/</span> {{ $examBody->code }} <span aria-hidden="true">/</span> {{ $exam->code }}</a>
            <div class="eyebrow">{{ $examBody->code }} preparation</div>
            <h1>{{ $exam->name }}</h1>
            <p>Start with a subject. We’ll add practice sets when there is reviewed content that is cleared for use.</p>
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
                            <span class="subject-mark" aria-hidden="true">{{ strtoupper(substr($subject->name, 0, 1)) }}</span>
                            <h3>{{ $subject->name }}</h3>
                            <p>{{ $subject->description }}</p>
                            <a class="subject-status" href="{{ route('practice.index', ['exam_subject_id' => $examSubject->id]) }}">Browse available practice</a>
                        </article>
                    @endforeach
                </div>
            @endif
            <div class="rights-note"><strong>Content review in progress</strong><span>Past-question material and answer keys will be shown only after accuracy, source, and usage rights have been checked.</span></div>
        </div>
    </section>
@endsection
