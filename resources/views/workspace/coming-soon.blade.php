@extends('layouts.workspace')

@section('title', $title)

@section('content')
    <div class="page-heading"><div><span class="eyebrow">Student workspace</span><h1>{{ $title }}</h1><p>{{ $description }}</p></div></div>
    <section class="panel placeholder-panel"><span class="placeholder-icon">✦</span><div><h2>This part of ExamPilot is in progress</h2><p>For now, browse the examination catalogue to see the subjects currently listed.</p><a class="primary-button" href="{{ route('exams.index') }}">Browse examinations <span aria-hidden="true">→</span></a></div></section>
@endsection
