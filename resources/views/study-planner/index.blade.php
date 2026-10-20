@extends('layouts.workspace')

@section('title', 'Course subject planner')

@section('content')
    <div class="page-heading">
        <div><h1>Plan subjects for your course</h1><p>Choose an exam and course to get a proposed starting list for your study plan.</p></div>
    </div>

    @if ($errors->has('ai'))<div class="ai-tutor-error" role="alert">{{ $errors->first('ai') }}</div>@endif
    @if (!$aiEnabled)<div class="ai-tutor-notice" role="status">AI subject suggestions are currently unavailable. Your information will not be sent.</div>@endif

    <section class="panel study-planner-panel">
        <form method="POST" action="{{ route('study-planner.recommend') }}" class="ai-tutor-form">
            @csrf
            <input type="hidden" name="idempotency_key" value="{{ $idempotencyKey }}">
            <label for="exam-id">Examination</label>
            <select id="exam-id" name="exam_id" required @disabled(!$aiEnabled)>
                <option value="">Choose an examination</option>
                @foreach ($exams as $exam)
                    <option value="{{ $exam->id }}" @selected(old('exam_id', $selectedExamId) == $exam->id)>{{ $exam->examBody->code }} · {{ $exam->name }}</option>
                @endforeach
            </select>
            @error('exam_id')<span class="field-error">{{ $message }}</span>@enderror

            <label for="course-name">Course you want to study</label>
            <input id="course-name" name="course" type="text" maxlength="120" value="{{ old('course', $course) }}" placeholder="For example: Nursing, Computer Science, or Law" required @disabled(!$aiEnabled)>
            @error('course')<span class="field-error">{{ $message }}</span>@enderror

            <div class="study-planner-submit"><span>{{ $creditCost }} credit per suggestion</span><button type="submit" class="primary-button" @disabled(!$aiEnabled)>Suggest my subjects</button></div>
        </form>
    </section>

    @isset($recommendation)
        <section class="panel study-planner-results" aria-labelledby="study-plan-heading">
            <div class="panel-heading">
                <div><h2 id="study-plan-heading">Proposed subjects for {{ $recommendation['course'] }}</h2><p>{{ $selectedExam->examBody->code }} · {{ $selectedExam->name }}</p></div>
                <span class="ai-generated-badge">Study guide</span>
            </div>
            <p class="study-planner-intro">{{ $recommendation['study_note'] }}</p>
            <ul class="study-subject-list">
                @foreach ($recommendation['subjects'] as $subject)
                    <li>
                        <div class="study-subject-copy"><strong>{{ $subject['name'] }}</strong><span>{{ $subject['reason'] }}</span></div>
                        <div class="study-subject-tags"><span class="study-priority-tag {{ $subject['priority'] === 'main focus' ? 'is-main-focus' : '' }}">{{ ucfirst($subject['priority']) }}</span><span class="study-subject-status {{ $subject['available'] ? 'is-available' : 'is-unlisted' }}">{{ $subject['available'] ? 'Practice available' : 'Practice questions not listed yet' }}</span></div>
                    </li>
                @endforeach
            </ul>
            <div class="ai-tutor-notice" role="note">These are AI-generated study suggestions, not an official syllabus or admission requirement. Check your exam syllabus and ask your teacher which subjects to prioritize.</div>
        </section>
    @endisset

    <p class="study-planner-examples">Try any course or career path you’re considering. More specific course names usually help the AI tailor its suggestions.</p>
@endsection
