@php
    $feedbackErrors = $errors->all();
    $credentialFailure = in_array('These credentials do not match our records.', $feedbackErrors, true);
    if ($credentialFailure) {
        $feedbackErrors = ['We couldn’t sign you in. Double-check your email and password, or reset your password.'];
    }
    $feedbackSuccess = session()->has('success') || session()->has('status') || session()->has('message');
    $feedbackText = session('success') ?? session('status') ?? session('message');
    $showFeedback = $feedbackSuccess || count($feedbackErrors) > 0;
@endphp

@if ($showFeedback)
    <dialog class="feedback-dialog" open data-feedback-dialog aria-labelledby="feedback-title" aria-describedby="feedback-description" role="{{ $feedbackSuccess ? 'dialog' : 'alertdialog' }}">
        <section class="feedback-card {{ $feedbackSuccess ? 'feedback-success' : 'feedback-error' }}">
            <form class="feedback-dismiss" method="dialog"><button class="feedback-close" type="submit" aria-label="Close message">×</button></form>
            <div class="feedback-brand" aria-label="ExamPilot">
                <img class="feedback-mark" src="{{ asset('images/exampilot-mark.png') }}" alt="">
                <img class="feedback-wordmark" src="{{ asset('images/exampilot-wordmark.png') }}" alt="ExamPilot">
            </div>
            <span class="feedback-symbol" aria-hidden="true">{{ $feedbackSuccess ? '✓' : '!' }}</span>
            <h2 id="feedback-title">{{ $feedbackSuccess ? 'You’re all set' : 'Let’s get this sorted' }}</h2>
            <p id="feedback-description">
                @if ($feedbackSuccess)
                    {{ $feedbackText }}
                @else
                    We couldn’t complete that yet. Check the details below and try again.
                @endif
            </p>
            @if (! $feedbackSuccess && count($feedbackErrors) > 0)
                <ul class="feedback-error-list">
                    @foreach ($feedbackErrors as $feedbackError)
                        <li>{{ $feedbackError }}</li>
                    @endforeach
                </ul>
            @endif
            <form class="feedback-dismiss" method="dialog"><button class="feedback-confirm" type="submit">{{ $feedbackSuccess ? 'Continue' : 'Got it' }}</button></form>
        </section>
    </dialog>
@endif
