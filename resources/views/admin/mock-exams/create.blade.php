@extends('layouts.admin')

@section('title', 'New mock exam blueprint')

@section('content')
    <div class="page-heading admin-heading"><div><h1>New blueprint</h1><p>Define the paper name, duration, and one section per subject.</p></div></div>
    <section class="panel admin-form">
        <form method="POST" action="{{ route('admin.mock-exams.store') }}">
            @csrf
            <div class="admin-form-row">
                <label>Name<input name="name" maxlength="191" value="{{ old('name') }}" required></label>
                <label>Examination<select name="exam_type" required><option value="">Choose</option>@foreach(['jamb' => 'JAMB / UTME', 'waec' => 'WAEC / WASSCE', 'neco' => 'NECO', 'post_utme' => 'Post-UTME', 'university' => 'University'] as $value => $label)<option value="{{ $value }}" @selected(old('exam_type') === $value)>{{ $label }}</option>@endforeach</select></label>
            </div>
            <div class="admin-form-row">
                <label>Duration (minutes)<input type="number" name="duration_minutes" min="5" max="480" value="{{ old('duration_minutes', 60) }}" required></label>
            </div>
            <label>Description<textarea name="description" maxlength="2000">{{ old('description') }}</textarea></label>
            <h2>Sections</h2>
            @for($i = 0; $i < 3; $i++)
                <div class="admin-form-row">
                    <label>Subject<select name="sections[{{ $i }}][exam_subject_id]"><option value="">—</option>@foreach($subjects as $examSubject)<option value="{{ $examSubject->id }}">{{ $examSubject->exam?->examBody?->code }} · {{ $examSubject->subject?->name }}</option>@endforeach</select></label>
                    <label>Questions<input type="number" name="sections[{{ $i }}][question_count]" min="1" max="200" value="{{ old("sections.$i.question_count", 10) }}"></label>
                </div>
            @endfor
            <p class="practice-rights-note">Leave a section blank to skip it. Only rights-cleared published questions are used at launch.</p>
            @if($errors->any())<div class="form-error" role="alert">{{ $errors->first() }}</div>@endif
            <button class="primary-button" type="submit">Save draft</button>
        </form>
    </section>
@endsection