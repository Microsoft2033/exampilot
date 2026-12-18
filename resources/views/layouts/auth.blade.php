<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="theme-color" content="#082f68">
    <title>@yield('title', 'Account') · ExamPilot</title>
    <link rel="manifest" href="{{ asset('manifest.webmanifest') }}">
    <link rel="icon" type="image/png" href="{{ asset('images/exampilot-mark.png') }}">
    @vite(['resources/css/app.css', 'resources/js/app.js'])
</head>
<body class="auth-body" data-pwa-user-id="{{ auth()->check() ? auth()->id() : '' }}">
    <script src="{{ asset('offline-store.js') }}"></script>
    <main class="auth-shell">
        <section class="auth-story">
            <a class="auth-brand" href="{{ route('home') }}"><img class="brand-mark-image" src="{{ asset('images/exampilot-mark.png') }}" alt=""><img class="brand-wordmark-image" src="{{ asset('images/exampilot-wordmark.png') }}" alt="ExamPilot"></a>
            <div class="auth-install-row">@include('components.pwa-install-button')</div>
            <div class="auth-story-copy"><span class="auth-kicker">Your next chapter starts here</span><h1>Study smarter.<br><span>Score higher.</span></h1><p>Build your confidence one subject, one question, and one study session at a time.</p><div class="auth-benefits"><span>✓ &nbsp;Exam preparation</span><span>✓ &nbsp;Focused practice</span><span>✓ &nbsp;Track your progress</span></div></div>
            <div class="auth-illustration" aria-hidden="true"><span class="auth-orbit orbit-one"></span><span class="auth-orbit orbit-two"></span><span class="auth-pencil">✎</span><span class="auth-book-stack"><i></i><i></i><i></i></span><span class="auth-cap">◆</span></div>
            <p class="auth-story-footer">Independent learning support for Nigerian students.</p>
        </section>
        <section class="auth-form-side">
            <div class="auth-form-wrap">@yield('content')</div>
            <a class="auth-back" href="{{ route('home') }}"> Back to ExamPilot</a>
        </section>
    </main>
    @include('components.feedback-popup')
    @include('components.pwa-install-dialog')
    <script src="{{ asset('pwa-install.js') }}"></script>
</body>
</html>
