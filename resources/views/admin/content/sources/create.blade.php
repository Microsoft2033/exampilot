@extends('layouts.workspace')

@section('title', 'Add content source')

@section('content')
    <div class="page-heading admin-heading"><div><span class="eyebrow">Content workspace</span><h1>Add a source</h1><p>New sources start with no approved uses until a reviewer records rights evidence.</p></div><a class="admin-outline-button" href="{{ route('admin.content.sources.index') }}">Back to sources</a></div>
    <form class="panel admin-form" method="POST" action="{{ route('admin.content.sources.store') }}">@csrf
        <label>Source name<input name="name" required maxlength="200" value="{{ old('name') }}" placeholder="e.g. Original ExamPilot practice question"></label>
        <div class="admin-form-row"><label>Source type<select name="source_type" required>@foreach(['official','licensed','user_submitted','original','public_reference','other'] as $type)<option value="{{ $type }}" @selected(old('source_type') === $type)>{{ str_replace('_', ' ', ucfirst($type)) }}</option>@endforeach</select></label><label>Rights holder<input name="rights_holder" maxlength="200" value="{{ old('rights_holder') }}"></label></div>
        <label>Source URL<input type="url" name="source_url" maxlength="1000" value="{{ old('source_url') }}" placeholder="https://"></label>
        <label>Licence or evidence reference<input name="license_reference" maxlength="255" value="{{ old('license_reference') }}" placeholder="Optional until rights review"></label>
        <label>Notes<textarea name="notes" rows="4" maxlength="5000">{{ old('notes') }}</textarea></label>
        <div class="admin-form-actions"><button class="primary-button" type="submit">Add source for review</button></div>
    </form>
@endsection
