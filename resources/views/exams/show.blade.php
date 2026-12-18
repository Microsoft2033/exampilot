@extends('layouts.app')

@section('title', $examBody->code.' '.$exam->code)

@section('content')
    <section class="catalogue-hero">
        <div class="shell">
            <a class="breadcrumb" href="{{ route('exams.index') }}">Examinations <span aria-hidden="true">/</span> {{ $examBody->code }} <span aria-hidden="true">/</span> {{ $exam->code }}</a>

            <h1>{{ $exam->name }}</h1>
            <p>Choose a subject available from this examination's question provider to practise questions or start a timed mock.</p>
            <p class="independent-note">ExamPilot is an independent study platform and is not affiliated with or endorsed by {{ $examBody->name }}.</p>
        </div>
    </section>

    <section class="catalogue-section">
        <div class="shell">
            <div class="section-heading section-heading-left"><h2>Available subjects</h2><p>Choose a subject to continue.</p></div>
            @if ($practiceExamType === null)
                <div class="empty-state"><h2>No question provider is connected</h2><p>Subjects for this examination are not currently available from ALOC or SdashAPI.</p></div>
            @elseif ($providerSubjects === [])
                <div class="empty-state"><h2>No subjects available</h2><p>The connected provider did not return subjects for this examination.</p></div>
            @else
                <div class="subject-grid">
                    @foreach ($providerSubjects as $subject)
                        <article class="subject-card">
                            <div class="subject-card-heading">
                                <span class="subject-mark" aria-hidden="true">{{ strtoupper(substr($subject['display_name'], 0, 1)) }}</span>
                                <div><h3>{{ $subject['display_name'] }}</h3><p>Available from {{ $practiceExamType === 'jamb' ? 'ALOC' : 'SdashAPI' }}.</p></div>
                            </div>
                            <a class="subject-status" href="{{ route('practice.index', ['exam_type' => $practiceExamType, 'subject' => $subject['name']]) }}">Practise questions</a>
                            <a class="primary-button" href="{{ route('mock-exams.index', ['exam_type' => $practiceExamType, 'subject' => $subject['name']]) }}">Set up a timed mock</a>
                        </article>
                    @endforeach
                </div>
            @endif
        </div>
    </section>
@endsection
