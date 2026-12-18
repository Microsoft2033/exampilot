<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="theme-color" content="#102a43">
    <title>@yield('title', 'ExamPilot') · ExamPilot</title>
    <meta name="description" content="Explore ExamPilot's examination catalogue and prepare with confidence.">
    <link rel="manifest" href="{{ asset('manifest.webmanifest') }}">
    <link rel="icon" type="image/png" href="{{ asset('images/exampilot-mark.png') }}">
    @vite(['resources/css/app.css', 'resources/js/app.js'])
</head>
<body data-pwa-user-id="{{ auth()->check() ? auth()->id() : '' }}">
    <script src="{{ asset('offline-store.js') }}"></script>
    <header class="topbar">
        <nav class="shell nav" aria-label="Main navigation">
            <a class="brand" href="{{ route('home') }}"><span class="brand-mark" aria-hidden="true">E</span><span>ExamPilot</span></a>
            <div class="nav-links"><a href="{{ route('exams.index') }}">Examinations</a><a href="{{ route('home') }}#how-it-works">How it works</a></div>
            <div class="nav-actions"><a class="nav-action" href="{{ route('exams.index') }}">Explore exams</a>@include('components.pwa-install-button')</div>
        </nav>
    </header>
    <p class="pwa-offline-notice" data-pwa-offline-notice role="status" aria-live="polite" hidden>You're offline. Some pages need a connection.</p>
    @include('components.pwa-install-dialog')
    <main>@yield('content')</main>
    <footer class="footer"><div class="shell footer-inner"><span>© {{ date('Y') }} ExamPilot · Prepare smarter. Understand more.</span><span>Independent study support. No examination body endorsement is implied.</span></div></footer>
    @include('components.feedback-popup')
    <script src="{{ asset('pwa-install.js') }}"></script>
</body>
</html>
