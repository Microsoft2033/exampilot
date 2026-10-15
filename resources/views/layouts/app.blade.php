<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="theme-color" content="#102a43">
    <title>@yield('title', 'ExamPilot') · ExamPilot</title>
    <meta name="description" content="Explore ExamPilot's examination catalogue and prepare with confidence.">
    <link rel="icon" type="image/png" href="{{ asset('images/exampilot-mark.png') }}">
    @vite(['resources/css/app.css', 'resources/js/app.js'])
</head>
<body>
    <header class="topbar">
        <nav class="shell nav" aria-label="Main navigation">
            <a class="brand" href="{{ route('home') }}"><span class="brand-mark" aria-hidden="true">E</span><span>ExamPilot</span></a>
            <div class="nav-links"><a href="{{ route('exams.index') }}">Examinations</a><a href="{{ route('home') }}#how-it-works">How it works</a></div>
            <a class="nav-action" href="{{ route('exams.index') }}">Explore exams</a>
        </nav>
    </header>
    <main>@yield('content')</main>
    <footer class="footer"><div class="shell footer-inner"><span>© {{ date('Y') }} ExamPilot · Prepare smarter. Understand more.</span><span>Independent study support. No examination body endorsement is implied.</span></div></footer>
    @include('components.feedback-popup')
</body>
</html>
