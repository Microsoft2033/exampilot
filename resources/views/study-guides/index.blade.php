@extends('layouts.workspace')

@section('title', 'AI Study Guides')

@section('content')
    <div class="page-heading"><div><h1>AI Study Guides</h1><p>Build revision notes around your exam and the subjects you are studying.</p></div></div>
    <section class="panel study-guide-panel">
        <div class="ai-tutor-panel-heading"><span class="ai-tutor-mark" aria-hidden="true">✎</span><div><h2>Create subject guides</h2><p>Get a summary, key points and suggested areas to review for each subject.</p></div></div>
        @if ($errors->has('ai')) <div class="ai-tutor-error" role="alert">{{ $errors->first('ai') }}</div> @endif
        <form class="study-guide-form" method="POST" action="{{ route('study-guides.generate') }}">
            @csrf
            <input type="hidden" name="idempotency_key" value="{{ $idempotencyKey }}">
            <label for="guide-exam">Examination</label>
            <select id="guide-exam" name="exam_id" required>
                <option value="">Choose an examination</option>
                @foreach ($exams as $exam)
                    <option value="{{ $exam->id }}" @selected((string) old('exam_id', $selectedExamId) === (string) $exam->id)>{{ $exam->examBody->code }} · {{ $exam->name }}</option>
                @endforeach
            </select>
            @error('exam_id') <span class="form-error">{{ $message }}</span> @enderror
            <fieldset class="study-guide-subjects">
                <legend>Subjects <span>(choose up to four)</span></legend>
                <div class="study-guide-choice-grid">
                    @foreach ($subjectChoices as $subject)
                        <label class="study-guide-choice"><input type="checkbox" name="subjects[]" value="{{ $subject }}" @checked(in_array($subject, old('subjects', $selectedSubjects), true))><span>{{ $subject }}</span></label>
                    @endforeach
                </div>
                @error('subjects') <span class="form-error">{{ $message }}</span> @enderror
                @error('subjects.*') <span class="form-error">{{ $message }}</span> @enderror
            </fieldset>
            <label for="additional-subjects">Other subjects <span>(optional, comma separated)</span></label>
            <input id="additional-subjects" name="additional_subjects" type="text" value="{{ old('additional_subjects') }}" placeholder="For example: Food and Nutrition">
            @error('additional_subjects') <span class="form-error">{{ $message }}</span> @enderror
            <div class="study-guide-submit"><span>Uses {{ $creditCost }} AI {{ \Illuminate\Support\Str::plural('credit', $creditCost) }} per request. Up to four subject guides.</span><button class="primary-button" type="submit" @disabled(! $aiEnabled)>Generate study guides</button></div>
            @unless ($aiEnabled) <p class="ai-tutor-notice">AI study guides are currently unavailable.</p> @endunless
        </form>
    </section>

    @if ($guides)
        <section class="study-guide-results" aria-labelledby="guide-results-title">
            <div class="study-guide-results-heading"><div><span class="ai-generated-badge">AI generated study guidance</span><h2 id="guide-results-title">{{ $exams->firstWhere('id', $selectedExamId)?->examBody->code }} study guides</h2></div><p>Use these notes alongside your current syllabus and class materials.</p></div>
            @foreach ($guides as $guide)
                <article class="panel study-guide-card">
                    <h3>{{ $guide['subject'] }}</h3>
                    <h4>Summary</h4><p>{{ $guide['summary'] }}</p>
                    <div class="study-guide-columns">
                        <div><h4>Key points</h4><ul>@foreach ($guide['key_points'] as $point)<li>{{ $point }}</li>@endforeach</ul></div>
                        <div><h4>Areas to focus on</h4><ul>@foreach ($guide['areas_of_concentration'] as $area)<li>{{ $area }}</li>@endforeach</ul></div>
                    </div>
                </article>
            @endforeach
            <p class="study-guide-disclaimer">Areas to focus on are general revision suggestions, not predictions of exam questions or an official syllabus. Check the latest syllabus from your examination body.</p>
        </section>
    @endif
@endsection
