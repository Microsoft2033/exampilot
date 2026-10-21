@extends('layouts.admin')

@section('title', 'Theory response grading')

@section('content')
    <div class="page-heading admin-heading">
        <div><h1>Theory responses</h1><p>Review submitted written answers and record marks with feedback.</p></div>
        <a class="admin-outline-button" href="{{ route('admin.content.questions.index') }}">Question bank</a>
    </div>

    @if(session('success'))<div class="auth-notice" role="status">{{ session('success') }}</div>@endif
    @if($errors->has('response'))<div class="auth-error" role="alert">{{ $errors->first('response') }}</div>@endif

    @forelse($responses as $response)
        @php($item = $response->sessionQuestion)
        @php($key = $item->version->answerKeys->first(fn ($answerKey) => $answerKey->verification_status === 'verified'))
        <article class="panel admin-review-card" style="margin-bottom:1rem">
            <div class="panel-heading"><div><h2>{{ $item->session->examSubject->exam->examBody->code }} {{ $item->session->examSubject->exam->code }} · {{ $item->session->examSubject->subject->name }}</h2><p>{{ $item->session->user->name }} · Submitted {{ $response->answered_at?->format('M j, Y H:i') }}</p></div><span>{{ $item->marks_available }} marks</span></div>
            <div class="admin-question-stem">{{ $item->version->stem }}</div>
            <h3>Student answer</h3><div class="practice-explanation">{{ $response->response_payload['text'] ?? '' }}</div>
            @if($key)
                <details class="practice-report-details"><summary>Show verified sample answer and marking notes</summary><div class="practice-explanation"><strong>Sample answer</strong><div>{{ $key->answer_payload['sample_answer'] ?? '' }}</div>@if($key->marking_notes)<strong>Marking notes</strong><div>{{ $key->marking_notes }}</div>@endif</div></details>
            @endif
            <form class="admin-bulk-form" method="POST" action="{{ route('admin.content.theory-responses.grade', $response) }}">
                @csrf
                <label>Marks awarded (maximum {{ $item->marks_available }})<input name="marks_awarded" type="number" min="0" max="{{ $item->marks_available }}" step="0.01" required></label>
                @error('marks_awarded')<span class="form-error">{{ $message }}</span>@enderror
                <label>Feedback for the student<textarea name="feedback" rows="3" maxlength="5000" placeholder="Explain what was correct and what to improve"></textarea></label>
                <button class="primary-button" type="submit">Save grade</button>
            </form>
        </article>
    @empty
        <section class="panel admin-panel"><div class="admin-empty"><strong>No theory responses are waiting</strong><span>Submitted written answers will appear here when students complete theory practice.</span></div></section>
    @endforelse

    <div class="admin-pagination">{{ $responses->links() }}</div>
@endsection
