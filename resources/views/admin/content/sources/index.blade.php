@extends('layouts.workspace')

@section('title', 'Content sources')

@section('content')
    <div class="page-heading admin-heading">
        <div><span class="eyebrow">Content workspace</span><h1>Source rights</h1><p>Record where questions come from and which uses are authorized.</p></div>
        @can('content.sources.manage')<a class="primary-button" href="{{ route('admin.content.sources.create') }}">Add source <span aria-hidden="true">+</span></a>@endcan
    </div>
    <section class="admin-source-grid">
        @forelse ($sources as $source)
            <article class="panel admin-source-card">
                <div class="admin-source-heading"><div><h2>{{ $source->name }}</h2><p>{{ str_replace('_', ' ', ucfirst($source->source_type)) }} @if($source->rights_holder) · {{ $source->rights_holder }} @endif</p></div><span class="content-status content-status-{{ $source->rights_status }}">{{ str_replace('_', ' ', ucfirst($source->rights_status)) }}</span></div>
                @if($source->source_url)<a class="admin-source-url" href="{{ $source->source_url }}" target="_blank" rel="noopener">View source ↗</a>@endif
                <div class="admin-rights-list"><strong>Permitted uses</strong><span>{{ $source->permitted_uses ? implode(', ', array_map(fn ($use) => str_replace('_', ' ', $use), $source->permitted_uses)) : 'No uses approved' }}</span></div>
                @if($source->license_reference)<div class="admin-rights-list"><strong>Evidence</strong><span>{{ $source->license_reference }}</span></div>@endif
                @can('content.sources.review')
                    <details class="admin-review-details"><summary>Review rights</summary>
                        <form method="POST" action="{{ route('admin.content.sources.review', $source) }}" class="admin-source-review">@csrf
                            <label>Rights status<select name="rights_status" required>@foreach(['licensed','permission_granted','public_domain_confirmed','restricted','unknown'] as $rightStatus)<option value="{{ $rightStatus }}" @selected($source->rights_status === $rightStatus)>{{ str_replace('_', ' ', ucfirst($rightStatus)) }}</option>@endforeach</select></label>
                            <label>Evidence reference<input name="license_reference" maxlength="255" value="{{ old('license_reference', $source->license_reference) }}" placeholder="Licence, permission, or public domain record"></label>
                            <label>Rights holder<input name="rights_holder" maxlength="200" value="{{ old('rights_holder', $source->rights_holder) }}"></label>
                            <fieldset><legend>Approved uses</legend><div class="admin-uses-grid">@foreach(['display'=>'Display','practice'=>'Practice','answer_key'=>'Answer key','explanation'=>'Explanation','offline'=>'Offline','redistribute'=>'Redistribute','ai_process'=>'AI processing'] as $use=>$label)<label><input type="checkbox" name="permitted_uses[]" value="{{ $use }}" @checked(in_array($use, old('permitted_uses', $source->permitted_uses ?? []), true))>{{ $label }}</label>@endforeach</div></fieldset>
                            <label>Review notes<textarea name="notes" rows="2" maxlength="5000">{{ old('notes', $source->notes) }}</textarea></label>
                            <button class="primary-button" type="submit">Save rights review</button>
                        </form>
                    </details>
                @endcan
            </article>
        @empty
            <div class="panel admin-empty"><strong>No sources recorded</strong><span>Add a content source before drafting questions.</span></div>
        @endforelse
    </section>
    <div class="admin-pagination">{{ $sources->links() }}</div>
@endsection
