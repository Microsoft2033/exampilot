@extends('layouts.admin')

@section('title', 'Blueprint details')

@section('content')
    <div class="page-heading admin-heading"><div><h1>{{ $blueprint->name }}</h1><p>{{ strtoupper($blueprint->exam_type) }} · {{ $blueprint->duration_minutes }} minutes · {{ ucfirst($blueprint->status) }}</p></div></div>
    @if(session('success'))<div class="practice-availability" role="status">{{ session('success') }}</div>@endif
    @if($errors->any())<div class="form-error" role="alert">{{ $errors->first() }}</div>@endif
    @if($blueprint->description)<section class="panel"><p>{{ $blueprint->description }}</p></section>@endif
    <section class="panel"><div class="table-wrap"><table class="admin-table">
        <thead><tr><th>#</th><th>Subject</th><th>Year</th><th>Questions</th></tr></thead>
        <tbody>
        @foreach($blueprint->sections as $section)
            <tr><td>{{ $section->position }}</td><td>{{ $section->examSubject?->subject?->name ?? '—' }}</td><td>{{ $section->examYear?->label ?? 'Any' }}</td><td>{{ $section->question_count }}</td></tr>
        @endforeach
        </tbody>
    </table></div></section>
    <div class="admin-form-row">
        @if($blueprint->status !== 'published')
            <form method="POST" action="{{ route('admin.mock-exams.publish', $blueprint) }}">@csrf<button class="primary-button" type="submit">Publish</button></form>
        @else
            <form method="POST" action="{{ route('admin.mock-exams.pause', $blueprint) }}">@csrf<button class="secondary-button" type="submit">Pause</button></form>
        @endif
        <a class="secondary-button" href="{{ route('admin.mock-exams.index') }}">Back to blueprints</a>
    </div>
@endsection