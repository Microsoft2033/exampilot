@extends('layouts.workspace')

@section('title', 'Create question correction')

@section('content')
    <div class="page-heading admin-heading">
        <div>
            <a class="breadcrumb" href="{{ route('admin.content.questions.show', $question) }}">Question review <span aria-hidden="true">/</span> Correction</a>
            <span class="eyebrow">Question {{ $question->public_id }}</span>
            <h1>Create a correction revision</h1>
            <p>Version {{ $question->currentVersion->version_number }} remains in history. This version must pass a fresh independent review before publication.</p>
        </div>
        <span class="content-status content-status-{{ $question->status }}">{{ str_replace('_', ' ', ucfirst($question->status)) }}</span>
    </div>

    <form class="panel admin-form-panel" method="POST" action="{{ route('admin.content.questions.revisions.store', $question) }}">
        @csrf
        @error('revision')<div class="field-error">{{ $message }}</div>@enderror
        <div class="admin-form-grid">
            <div class="admin-field admin-field-wide">
                <label for="change_summary">Why is this correction needed?</label>
                <textarea id="change_summary" name="change_summary" rows="2" maxlength="2000" required>{{ old('change_summary') }}</textarea>
                @error('change_summary')<small class="field-error">{{ $message }}</small>@enderror
            </div>
            <div class="admin-field admin-field-wide">
                <label for="source_id">Content source</label>
                <select id="source_id" name="source_id" required>
                    @foreach ($sources as $source)
                        <option value="{{ $source->id }}" @selected(old('source_id', $question->currentVersion->source_id) == $source->id)>{{ $source->name }} · {{ str_replace('_', ' ', $source->rights_status) }}</option>
                    @endforeach
                </select>
                @error('source_id')<small class="field-error">{{ $message }}</small>@enderror
            </div>
            <div class="admin-field admin-field-wide">
                <label for="stem">Corrected question text</label>
                <textarea id="stem" name="stem" rows="5" maxlength="20000" required>{{ old('stem', $question->currentVersion->stem) }}</textarea>
                @error('stem')<small class="field-error">{{ $message }}</small>@enderror
            </div>
            @foreach (['A', 'B', 'C', 'D', 'E', 'F', 'G', 'H'] as $optionKey)
                @php($currentOption = $question->currentVersion->options->firstWhere('option_key', $optionKey))
                <div class="admin-field">
                    <label for="option_{{ $optionKey }}">Option {{ $optionKey }}{{ $optionKey > 'D' ? ' (optional)' : '' }}</label>
                    <textarea id="option_{{ $optionKey }}" name="options[{{ $optionKey }}]" rows="2" maxlength="5000" @required($optionKey <= 'D')>{{ old('options.'.$optionKey, $currentOption?->option_text) }}</textarea>
                    @error('options.'.$optionKey)<small class="field-error">{{ $message }}</small>@enderror
                </div>
            @endforeach
            @php($currentAnswer = $question->currentVersion->answerKeys->first()?->answer_payload['option'] ?? '')
            <div class="admin-field">
                <label for="correct_option">Correct option</label>
                <select id="correct_option" name="correct_option" required>
                    @foreach (['A', 'B', 'C', 'D', 'E', 'F', 'G', 'H'] as $optionKey)
                        <option value="{{ $optionKey }}" @selected(old('correct_option', $currentAnswer) === $optionKey)>{{ $optionKey }}</option>
                    @endforeach
                </select>
                @error('correct_option')<small class="field-error">{{ $message }}</small>@enderror
            </div>
            <div class="admin-field admin-field-wide">
                <label for="explanation">Editorial explanation <span>(optional, requires review)</span></label>
                <textarea id="explanation" name="explanation" rows="4" maxlength="10000">{{ old('explanation', $question->currentVersion->explanations->first()?->body) }}</textarea>
                @error('explanation')<small class="field-error">{{ $message }}</small>@enderror
            </div>
        </div>
        <div class="admin-form-footer">
            <a class="admin-outline-button" href="{{ route('admin.content.questions.show', $question) }}">Cancel</a>
            <button class="primary-button" type="submit">Submit correction for review</button>
        </div>
    </form>
@endsection
