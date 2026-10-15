@extends('layouts.workspace')

@section('title', 'Examination catalogue')

@section('content')
    <section class="catalogue-hero">
        <div class="shell">
            <a class="breadcrumb" href="{{ route('home') }}">Home <span aria-hidden="true">/</span> Examinations</a>
            <div class="eyebrow">Find your starting point</div>
            <h1>Examination catalogue</h1>
            <p>Choose an examination to see its available subjects. Question sets will appear after their content has been reviewed and cleared for use.</p>
        </div>
    </section>

    <section class="catalogue-section">
        <div class="shell catalogue-stack">
            @forelse ($examBodies as $examBody)
                <article class="catalogue-body">
                    <div class="catalogue-body-heading">
                        <div><span class="catalogue-code">{{ $examBody->code }}</span><h2>{{ $examBody->name }}</h2></div>
                        @if ($examBody->code === 'JAMB')
                            <span class="phase-label">First catalogue</span>
                        @endif
                    </div>

                    <div class="catalogue-exams">
                        @forelse ($examBody->exams as $exam)
                            <a class="catalogue-exam" href="{{ route('exams.show', ['examBody' => $examBody->code, 'examCode' => $exam->code]) }}">
                                <span><strong>{{ $exam->name }}</strong><small>{{ $exam->subjects_count }} {{ \Illuminate\Support\Str::plural('subject', $exam->subjects_count) }} listed</small></span>
                                <span class="arrow" aria-hidden="true">→</span>
                            </a>
                        @empty
                            <p class="muted-copy">Exam information is being prepared.</p>
                        @endforelse
                    </div>
                </article>
            @empty
                <div class="empty-state"><h2>The catalogue is being prepared</h2><p>Check back soon as ExamPilot adds its first reviewed examination information.</p></div>
            @endforelse
        </div>
    </section>
@endsection
