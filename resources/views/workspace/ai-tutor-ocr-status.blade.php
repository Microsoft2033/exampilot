@extends('layouts.workspace')

@section('title', 'Question image reading')

@if (in_array($task->status, ['queued', 'running'], true))
    @section('head')<meta http-equiv="refresh" content="4">@endsection
@endif

@section('content')
    <section class="panel ai-image-ocr-preview">
        @if ($task->status === 'queued' || $task->status === 'running')
            <div class="ai-tutor-panel-heading"><span class="ai-tutor-mark" aria-hidden="true">OCR</span><div><h1>Reading your question image</h1><p role="status">Your image is being processed privately. This page will update automatically.</p></div></div>
        @elseif ($task->status === 'succeeded')
            <div class="ai-tutor-panel-heading"><span class="ai-tutor-mark" aria-hidden="true">OCR</span><div><h1>Review the recognized question</h1><p>Image reading can misread text, symbols, and diagrams. Correct the text before sending it to the tutor.</p></div></div>
            <form method="POST" action="{{ route('ai-tutor.question') }}" class="ai-tutor-form">
                @csrf
                <input type="hidden" name="idempotency_key" value="{{ $idempotencyKey }}">
                <label for="question-preview">Recognized question</label>
                <textarea id="question-preview" name="question" rows="8" maxlength="7000" required>{{ $task->recognized_text }}</textarea>
                <div class="ai-tutor-submit-row"><span>{{ $creditCost }} credit per solution Â· {{ number_format($creditBalance) }} available</span><button class="primary-button" type="submit" @disabled(!(bool) config('ai.enabled', false))>Solve this question</button></div>
            </form>
            <p class="admin-bulk-note">The uploaded image was deleted after processing. This recognized text expires after 30 minutes.</p>
        @elseif ($task->status === 'failed')
            <div class="ai-tutor-panel-heading"><span class="ai-tutor-mark" aria-hidden="true">OCR</span><div><h1>Image reading did not finish</h1><p role="alert">{{ $task->error_message ?: 'We could not read this image. Try a clearer photo or type the question instead.' }}</p></div></div>
            <a class="primary-button" href="{{ route('ai-tutor.index') }}">Return to AI Tutor</a>
        @else
            <div class="ai-tutor-panel-heading"><span class="ai-tutor-mark" aria-hidden="true">OCR</span><div><h1>This image-reading result expired</h1><p>Upload the image again to get a new preview.</p></div></div>
            <a class="primary-button" href="{{ route('ai-tutor.index') }}">Return to AI Tutor</a>
        @endif
    </section>
@endsection
