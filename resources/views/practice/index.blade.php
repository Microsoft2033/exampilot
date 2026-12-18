@extends('layouts.workspace')

@section('title', 'Question practice')

@section('content')
    <div class="page-heading admin-heading">
        <div><h1>Question practice</h1><p>Search and practise questions published in ExamPilot's local question bank.</p></div>
        <a class="admin-outline-button" href="{{ route('practice.history') }}">Practice history</a>
    </div>

    <form class="panel admin-form practice-picker" method="GET" action="{{ route('practice.index') }}">
        <div class="admin-form-row">
            <label>Examination<select name="exam_body"><option value="">Any examination</option>
                @foreach($examBodies as $examBody)
                    <option value="{{ $examBody->code }}" @selected(($filters['exam_body'] ?? '') === $examBody->code)>{{ $examBody->name }}</option>
                @endforeach
            </select></label>
            <label>Subject<input name="subject" maxlength="80" value="{{ $filters['subject'] ?? '' }}" placeholder="e.g. Mathematics"></label>
        </div>
        <div class="admin-form-row">
            <label>Year<select name="year"><option value="">Any year</option>
                @foreach($years as $examYear)
                    <option value="{{ $examYear->year }}" @selected((string) ($filters['year'] ?? '') === (string) $examYear->year)>{{ $examYear->year }}</option>
                @endforeach
            </select></label>
            <label>Question type<select name="question_type">
                <option value="single_choice" @selected($questionType === 'single_choice')>Objective</option>
                <option value="theory" @selected($questionType === 'theory')>Theory</option>
            </select></label>
        </div>
        <div class="admin-form-row">
            <label>Search text<input name="q" maxlength="120" value="{{ $filters['q'] ?? '' }}" placeholder="Search a topic or phrase"></label>
            <label>Questions per practice set<select name="question_count">
                @foreach([5, 10, 20, 40] as $count)
                    <option value="{{ $count }}" @selected($questionCount === $count)>{{ $count }} questions</option>
                @endforeach
            </select></label>
        </div>
        <div class="external-search-submit"><span>Only published questions with current practice and answer-key rights are shown.</span><button class="primary-button" type="submit">Find questions</button></div>
        @if($errors->any())<div class="form-error" role="alert">{{ $errors->first() }}</div>@endif
        @if(session('status'))<div class="practice-availability" role="status">{{ session('status') }}</div>@endif
    </form>

    @if($matches->isNotEmpty())
        <section class="panel admin-panel practice-search-results">
            <div class="panel-heading"><div><h2>Available practice sets</h2><p>Choose an exam and subject to start a set from the matching local questions.</p></div></div>
            @foreach($matches as $match)
                @php($examSubject = $match['exam_subject'])
                <article class="practice-search-result">
                    <div class="practice-search-meta"><span>{{ $examSubject->exam->examBody->name }} · {{ $examSubject->exam->name }}</span><span>{{ $examSubject->subject->name }}</span><span>{{ $match['count'] }} available</span></div>
                    <form method="POST" action="{{ route('practice.sessions.start') }}" class="external-start-form">
                        @csrf
                        <input type="hidden" name="exam_subject_id" value="{{ $examSubject->id }}">
                        @if(isset($filters['year']) && $filters['year'] !== '')
                            <input type="hidden" name="exam_year_id" value="{{ $years->firstWhere('year', (int) $filters['year'])?->id }}">
                        @endif
                        <input type="hidden" name="question_type" value="{{ $questionType }}">
                        <input type="hidden" name="question_count" value="{{ min($questionCount, $match['count']) }}">
                        @if(isset($filters['q']))<input type="hidden" name="q" value="{{ $filters['q'] }}">@endif
                        <span>{{ $match['count'] }} matching questions; this set will include up to {{ min($questionCount, $match['count']) }}.</span>
                        <button class="primary-button" type="submit">Start practice</button>
                    </form>
                </article>
            @endforeach
        </section>
    @elseif(request()->query())
        <div class="panel admin-empty"><strong>No matching local questions are available</strong><span>Try broader filters or check back after more questions have been published to the local bank.</span></div>
    @endif

    <section class="panel admin-panel practice-search-results">
        <div class="panel-heading"><div><h2>Questions in the local bank</h2><p>Showing {{ $questions->firstItem() ?? 0 }}–{{ $questions->lastItem() ?? 0 }} of {{ $questions->total() }} matching questions.</p></div></div>
        @forelse($questions as $question)
            <article class="practice-search-result">
                <div class="practice-search-meta">
                    <span>{{ $question->examSubject->exam->examBody->name }} · {{ $question->examSubject->exam->name }}</span>
                    <span>{{ $question->examSubject->subject->name }}</span>
                    @if($question->examYear)<span>{{ $question->examYear->year }}</span>@endif
                    <span>{{ $question->question_type === 'theory' ? 'Theory' : 'Objective' }}</span>
                </div>
                <p class="practice-question-copy">{{ strip_tags($question->currentVersion->stem) }}</p>
                @if($question->currentVersion->options->isNotEmpty())
                    <ol class="external-question-options" type="A">
                        @foreach($question->currentVersion->options->sortBy('sort_order') as $option)
                            <li class="practice-question-copy">{{ strip_tags($option->option_text) }}</li>
                        @endforeach
                    </ol>
                @endif
                <small class="external-attribution">{{ $question->currentVersion->source->name ?? 'ExamPilot question bank' }}</small>
            </article>
        @empty
            <div class="admin-empty"><strong>No matching local questions are available</strong><span>Try broader filters or check back after more questions have been published to the local bank.</span></div>
        @endforelse
        @if($questions->hasPages())<div class="admin-pagination">{{ $questions->links() }}</div>@endif
    </section>
    <!-- <p class="practice-rights-note">Search results come from ExamPilot's local question bank. External providers are not queried.</p> -->
@endsection
