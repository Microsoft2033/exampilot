@extends('layouts.admin')

@section('title', 'Mock exam blueprints')

@section('content')
    <div class="page-heading admin-heading"><div><h1>Mock exam blueprints</h1><p>Saved multi-section paper configurations students can launch.</p></div><div><a class="primary-button" href="{{ route('admin.mock-exams.create') }}">New blueprint</a></div></div>
    @if(session('success'))<div class="practice-availability" role="status">{{ session('success') }}</div>@endif
    @if($errors->any())<div class="form-error" role="alert">{{ $errors->first() }}</div>@endif
    @if($blueprints->isEmpty())
        <section class="panel admin-empty"><strong>No blueprints yet</strong><span>Create a draft with one or more subject sections.</span></section>
    @else
        <section class="panel"><div class="table-wrap"><table class="admin-table">
            <thead><tr><th>Name</th><th>Exam</th><th>Sections</th><th>Questions</th><th>Duration</th><th>Status</th><th></th></tr></thead>
            <tbody>
            @foreach($blueprints as $blueprint)
                <tr>
                    <td>{{ $blueprint->name }}</td>
                    <td>{{ strtoupper($blueprint->exam_type) }}</td>
                    <td>{{ $blueprint->sections->count() }}</td>
                    <td>{{ $blueprint->totalQuestions() }}</td>
                    <td>{{ $blueprint->duration_minutes }} min</td>
                    <td>{{ ucfirst($blueprint->status) }}</td>
                    <td><a href="{{ route('admin.mock-exams.show', $blueprint) }}">Open</a></td>
                </tr>
            @endforeach
            </tbody>
        </table></div></section>
        {{ $blueprints->links() }}
    @endif
@endsection