@extends('layouts.admin')

@section('title', 'Question CSV tools')

@section('content')
    <div class="page-heading admin-heading">
        <div><h1>Question CSV tools</h1><p>Import question drafts from a checked CSV file or export rights-cleared published content.</p></div>
        <a class="admin-outline-button" href="{{ route('admin.content.questions.index') }}">Back to question bank</a>
    </div>

    @if (session('success'))<div class="auth-notice" role="status">{{ session('success') }}</div>@endif
    @if ($errors->has('file'))<div class="auth-error" role="alert">{{ $errors->first('file') }}</div>@endif

    <div class="admin-bulk-grid">
        @can('content.questions.manage')
            <section class="panel admin-panel">
                <div class="panel-heading"><div><h2>Import question drafts</h2><p>Upload a CSV to preview row validation. Import creates drafts only; it does not publish questions.</p></div></div>
                <p><a class="admin-row-link" href="{{ route('admin.content.questions.bulk.template') }}">Download the CSV template</a></p>
                <form class="admin-bulk-form" method="POST" action="{{ route('admin.content.questions.bulk.preview') }}" enctype="multipart/form-data">
                    @csrf
                    <label for="bulk-csv">Question CSV file <span>CSV, up to 2 MB and 100 non-empty rows</span></label>
                    <input id="bulk-csv" type="file" name="file" accept=".csv,text/csv" required>
                    <button class="primary-button" type="submit">Validate and preview</button>
                </form>
                <p class="admin-bulk-note">Each row needs an active exam subject ID, a content source ID, and a stem. Leave <code>question_type</code> blank or set it to <code>single_choice</code> for objective questions. For theory, set it to <code>theory</code> and provide <code>sample_answer</code> plus <code>marking_notes</code>. Accepted answer variants and topic IDs can be separated with <code>|</code>. Imported answers remain unverified drafts.</p>
            </section>
        @endcan

        @can('content.questions.review')
            <section class="panel admin-panel">
                <div class="panel-heading"><div><h2>Export approved questions</h2><p>Exports up to 500 published questions with verified answer keys. Content is included only when its current source permits redistribution and answer-key use.</p></div></div>
                <form class="admin-bulk-form" method="POST" action="{{ route('admin.content.questions.bulk.export') }}">
                    @csrf
                    <label for="bulk-export-reason">Reason for export</label>
                    <textarea id="bulk-export-reason" name="reason" rows="3" minlength="10" maxlength="500" required>{{ old('reason') }}</textarea>
                    @error('reason')<span class="form-error">{{ $message }}</span>@enderror
                    <p class="admin-bulk-note">Exporting requires a current authenticator code. If your sign-in was more than 10 minutes ago, you’ll be asked to verify and then return here.</p>
                    <button class="admin-outline-button" type="submit">Export eligible CSV</button>
                </form>
                <p class="admin-bulk-note">The export is audited and omits explanations. It excludes sources with expired or future-dated rights.</p>
            </section>
        @endcan
    </div>

    @isset($preview)
        <section class="panel admin-panel admin-bulk-preview" aria-labelledby="bulk-preview-heading">
                <div class="panel-heading"><div><h2 id="bulk-preview-heading">Import preview</h2><p>{{ count($preview['valid_rows']) }} objective or theory row(s) ready to create as drafts; {{ count($preview['errors']) }} row(s) need correction and will be skipped.</p></div></div>
            @if ($preview['valid_rows'] !== [])
                <form class="admin-bulk-form" method="POST" action="{{ route('admin.content.questions.bulk.commit') }}">
                    @csrf
                    <input type="hidden" name="token" value="{{ $preview['token'] }}">
                    <label for="bulk-import-reason">Import reason</label>
                    <textarea id="bulk-import-reason" name="reason" rows="2" minlength="10" maxlength="500" required>{{ old('reason') }}</textarea>
                    @error('reason')<span class="form-error">{{ $message }}</span>@enderror
                    <button class="primary-button" type="submit">Create {{ count($preview['valid_rows']) }} draft(s)</button>
                    <small>The preview expires after 10 minutes and can be used once.</small>
                </form>
            @endif

            @if ($preview['valid_rows'] !== [])
                <h3>Rows that will be imported</h3>
                <div class="admin-table-scroll"><table class="admin-table"><thead><tr><th>CSV row</th><th>Exam subject</th><th>Type</th><th>Question preview</th></tr></thead><tbody>
                    @foreach ($preview['valid_rows'] as $row)
                        <tr><td>{{ $row['row'] }}</td><td>#{{ $row['exam_subject_id'] }}</td><td>{{ str_replace('_', ' ', ucfirst($row['question_type'])) }}</td><td>{{ \Illuminate\Support\Str::limit($row['stem'], 120) }}</td></tr>
                    @endforeach
                </tbody></table></div>
            @endif

            @if ($preview['errors'] !== [])
                <h3>Rows with errors</h3>
                <div class="admin-table-scroll"><table class="admin-table"><thead><tr><th>CSV row</th><th>Problems</th></tr></thead><tbody>
                    @foreach ($preview['errors'] as $rowError)
                        <tr><td>{{ $rowError['row'] }}</td><td>{{ implode(' ', $rowError['errors']) }}</td></tr>
                    @endforeach
                </tbody></table></div>
            @endif
        </section>
    @endisset

    <section class="panel admin-panel admin-bulk-reference">
        <div class="panel-heading"><div><h2>Catalogue IDs</h2><p>Use these IDs in CSV columns. IDs are specific to this ExamPilot installation.</p></div></div>
        <div class="admin-table-scroll"><table class="admin-table"><thead><tr><th>Exam subject ID</th><th>Exam and subject</th></tr></thead><tbody>
            @forelse ($examSubjects as $examSubject)
                <tr><td>{{ $examSubject->id }}</td><td>{{ $examSubject->exam->examBody->code }} {{ $examSubject->exam->code }} · {{ $examSubject->subject->name }}</td></tr>
            @empty
                <tr><td colspan="2">No active exam subjects.</td></tr>
            @endforelse
        </tbody></table></div>
        <div class="admin-table-scroll"><table class="admin-table"><thead><tr><th>Source ID</th><th>Source</th><th>Rights status</th></tr></thead><tbody>
            @forelse ($sources as $source)
                <tr><td>{{ $source->id }}</td><td>{{ $source->name }}</td><td>{{ str_replace('_', ' ', ucfirst($source->rights_status)) }}</td></tr>
            @empty
                <tr><td colspan="3">No content sources.</td></tr>
            @endforelse
        </tbody></table></div>
        @if ($years->isNotEmpty())<p class="admin-bulk-note">Exam year IDs: @foreach ($years as $year){{ $year->id }} = {{ $year->year }}@if (! $loop->last), @endif @endforeach</p>@endif
    </section>
@endsection
