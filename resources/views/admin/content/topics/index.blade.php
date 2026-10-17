@extends('layouts.workspace')

@section('title', 'Topic catalogue')

@section('content')
    <div class="page-heading admin-heading"><div><span class="eyebrow">Content workspace</span><h1>Topic catalogue</h1><p>Organize question practice around syllabus topics within each subject.</p></div><a class="admin-outline-button" href="{{ route('admin.content.questions.index') }}">Question bank</a></div>
    @can('content.questions.manage')
        <form class="panel admin-form topic-create-form" method="POST" action="{{ route('admin.content.topics.store') }}">@csrf
            <h2>Add a subject topic</h2>
            <label>Subject<select name="subject_id" required><option value="">Choose a subject</option>@foreach($subjects as $subject)<option value="{{ $subject->id }}" @selected(old('subject_id') == $subject->id)>{{ $subject->name }}</option>@endforeach</select></label>
            <label>Topic name<input name="name" required maxlength="180" value="{{ old('name') }}" placeholder="e.g. Algebra"></label>
            <label>Description<textarea name="description" rows="2" maxlength="2000">{{ old('description') }}</textarea></label>
            <div class="admin-form-actions"><button class="primary-button" type="submit">Add topic</button></div>
        </form>
    @endcan
    <section class="panel admin-panel"><div class="admin-table-scroll"><table class="admin-table"><thead><tr><th>Topic</th><th>Subject</th><th>Parent topic</th><th>Status</th></tr></thead><tbody>@forelse($topics as $topic)<tr><td><strong>{{ $topic->name }}</strong><small>{{ $topic->description }}</small></td><td>{{ $topic->subject->name }}</td><td>{{ $topic->parent?->name ?? '—' }}</td><td>{{ ucfirst($topic->status) }}</td></tr>@empty<tr><td colspan="4"><div class="admin-empty"><strong>No topics yet</strong><span>Add topics to subjects to organize the practice catalogue.</span></div></td></tr>@endforelse</tbody></table></div><div class="admin-pagination">{{ $topics->links() }}</div></section>
@endsection
