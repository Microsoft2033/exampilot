@extends('layouts.admin')

@section('title', 'Create question draft')

@section('content')
    <div class="page-heading"><div><a class="breadcrumb" href="{{ route('admin.content.questions.index') }}">Content admin <span aria-hidden="true">/</span> Question bank</a><h1>Add a question</h1><p>New content stays private until a reviewer verifies the answer and source rights.</p></div><a class="admin-outline-button" href="{{ route('admin.content.topics.index') }}">Manage topics</a></div>

    <form class="panel admin-form-panel" method="POST" action="{{ route('admin.content.questions.store') }}">
        @csrf
        <div class="admin-form-grid">
            <div class="admin-field admin-field-wide"><label for="exam_subject_id">Examination and subject</label><select id="exam_subject_id" name="exam_subject_id" required><option value="">Choose an examination subject</option>@foreach ($examSubjects as $examSubject)<option value="{{ $examSubject->id }}" @selected(old('exam_subject_id') == $examSubject->id)>{{ $examSubject->exam->examBody->code }} {{ $examSubject->exam->code }} · {{ $examSubject->subject->name }}</option>@endforeach</select>@error('exam_subject_id')<small class="field-error">{{ $message }}</small>@enderror</div>
            <div class="admin-field"><label for="source_id">Content source</label><select id="source_id" name="source_id" required><option value="">Choose a source</option>@foreach ($sources as $source)<option value="{{ $source->id }}" @selected(old('source_id') == $source->id)>{{ $source->name }} · {{ str_replace('_', ' ', $source->rights_status) }}</option>@endforeach</select>@error('source_id')<small class="field-error">{{ $message }}</small>@enderror<p>Pending sources can be attached to drafts, but block publication.</p></div>
            <div class="admin-field"><label for="exam_year_id">Exam year <span>(optional)</span></label><select id="exam_year_id" name="exam_year_id"><option value="">Original or not year-specific</option>@foreach ($years as $year)<option value="{{ $year->id }}" @selected(old('exam_year_id') == $year->id)>{{ $year->label ?: $year->year }}</option>@endforeach</select>@error('exam_year_id')<small class="field-error">{{ $message }}</small>@enderror</div>
            <div class="admin-field"><label for="paper_code">Paper or session <span>(optional)</span></label><input id="paper_code" name="paper_code" value="{{ old('paper_code') }}" maxlength="80">@error('paper_code')<small class="field-error">{{ $message }}</small>@enderror</div>
            <div class="admin-field"><label for="question_number">Question number <span>(optional)</span></label><input id="question_number" name="question_number" value="{{ old('question_number') }}" maxlength="40">@error('question_number')<small class="field-error">{{ $message }}</small>@enderror</div>
            <div class="admin-field"><label for="difficulty">Difficulty <span>(optional)</span></label><select id="difficulty" name="difficulty"><option value="">Unrated</option>@foreach (['easy', 'medium', 'hard'] as $difficulty)<option value="{{ $difficulty }}" @selected(old('difficulty') === $difficulty)>{{ ucfirst($difficulty) }}</option>@endforeach</select>@error('difficulty')<small class="field-error">{{ $message }}</small>@enderror</div>
            <div class="admin-field">
                <label for="topic_ids">Syllabus topics <span>(optional, choose up to 10)</span></label>
                <select id="topic_ids" name="topic_ids[]" multiple size="5">
                    @foreach ($topics as $topic)
                        <option value="{{ $topic->id }}" @selected(in_array($topic->id, old('topic_ids', [])))>{{ $topic->subject->name }} · {{ $topic->name }}</option>
                    @endforeach
                </select>
                @error('topic_ids')
                    <small class="field-error">{{ $message }}</small>
                @enderror
                @error('topic_ids.*')
                    <small class="field-error">{{ $message }}</small>
                @enderror
            </div>
            <div class="admin-field"><label for="marks">Marks <span>(optional)</span></label><input id="marks" name="marks" type="number" min="0" step="0.5" value="{{ old('marks') }}">@error('marks')<small class="field-error">{{ $message }}</small>@enderror</div>
            <div class="admin-field admin-field-wide"><label for="stem">Question text</label><textarea id="stem" name="stem" rows="5" maxlength="20000" required>{{ old('stem') }}</textarea>@error('stem')<small class="field-error">{{ $message }}</small>@enderror</div>
            <div class="admin-field admin-field-wide"><label for="explanation">Editorial explanation <span>(optional, must be reviewed before students can see it)</span></label><textarea id="explanation" name="explanation" rows="4" maxlength="10000">{{ old('explanation') }}</textarea>@error('explanation')<small class="field-error">{{ $message }}</small>@enderror</div>
            @foreach (['A', 'B', 'C', 'D'] as $optionKey)
                <div class="admin-field"><label for="option_{{ $optionKey }}">Option {{ $optionKey }}</label><textarea id="option_{{ $optionKey }}" name="options[{{ $optionKey }}]" rows="2" maxlength="5000" required>{{ old('options.'.$optionKey) }}</textarea>@error('options.'.$optionKey)<small class="field-error">{{ $message }}</small>@enderror</div>
            @endforeach
            <div class="admin-field"><label for="correct_option">Answer key <span>(unverified until reviewed)</span></label><select id="correct_option" name="correct_option" required><option value="">Choose the correct option</option>@foreach (['A', 'B', 'C', 'D'] as $optionKey)<option value="{{ $optionKey }}" @selected(old('correct_option') === $optionKey)>{{ $optionKey }}</option>@endforeach</select>@error('correct_option')<small class="field-error">{{ $message }}</small>@enderror</div>
        </div>
        <div class="admin-form-footer"><a class="admin-outline-button" href="{{ route('admin.content.questions.index') }}">Cancel</a><button class="primary-button" type="submit">Save private draft</button></div>
    </form>
@endsection
