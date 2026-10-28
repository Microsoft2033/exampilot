@extends('layouts.workspace')

@section('title', 'Saved papers')

@section('content')
    <div class="page-heading admin-heading"><div><h1>Saved papers</h1><p>Your completed mock exam papers from saved blueprints.</p></div><div><a class="primary-button" href="{{ route('mock-exams.index') }}">Start a paper</a></div></div>
    @if($attempts->isEmpty())
        <section class="panel admin-empty"><strong>No completed papers yet</strong><span>Start a paper from a published blueprint and your results will appear here.</span></section>
    @else
        <section class="panel"><div class="table-wrap"><table class="admin-table">
            <thead><tr><th>Paper</th><th>Subject</th><th>Score</th><th>Status</th><th>Completed</th><th></th></tr></thead>
            <tbody>
            @foreach($attempts as $attempt)
                <tr>
                    <td>{{ strtoupper($attempt->mode) }} · {{ $attempt->duration_seconds / 60 }} min</td>
                    <td>{{ $attempt->examSubject?->subject?->name ?? '—' }}</td>
                    <td>@if($attempt->percentage !== null)<strong>{{ $attempt->score }} / {{ $attempt->max_score }}</strong> ({{ $attempt->percentage }}%)@else—@endif</td>
                    <td>{{ ucfirst(str_replace('_', ' ', $attempt->status)) }}</td>
                    <td>{{ $attempt->submitted_at?->diffForHumans() ?? '—' }}</td>
                    <td><a href="{{ route('local-mock-exams.show', $attempt->public_id) }}">Review</a></td>
                </tr>
            @endforeach
            </tbody>
        </table></div></section>
        {{ $attempts->links() }}
    @endif
@endsection