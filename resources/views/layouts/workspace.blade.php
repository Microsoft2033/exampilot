<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="theme-color" content="#082f68">
    <title>@yield('title', 'Student space') · ExamPilot</title>
    <meta name="description" content="Explore ExamPilot's examination catalogue and prepare with confidence.">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <link rel="manifest" href="{{ asset('manifest.webmanifest') }}">
    <link rel="icon" type="image/png" href="{{ asset('images/exampilot-mark.png') }}">
    @yield('head')
    @vite(['resources/css/app.css', 'resources/js/app.js'])
</head>
<body class="workspace-body" data-pwa-user-id="{{ auth()->user()->id }}">
    <script src="{{ asset('offline-store.js') }}"></script>
    <div class="workspace-shell">
        <aside class="sidebar" aria-label="Student navigation">
            <a class="workspace-brand" href="{{ route('dashboard') }}"><img class="brand-mark-image" src="{{ asset('images/exampilot-mark.png') }}" alt=""><img class="brand-wordmark-image" src="{{ asset('images/exampilot-wordmark.png') }}" alt="ExamPilot"></a>
            <nav class="side-nav">
                <a class="side-link {{ request()->routeIs('dashboard') ? 'is-active' : '' }}" href="{{ route('dashboard') }}"><span aria-hidden="true">⌂</span>Dashboard</a>
                <a class="side-link {{ request()->routeIs('practice.*') || request()->routeIs('exams.*') ? 'is-active' : '' }}" href="{{ route('practice.index') }}"><span aria-hidden="true">▣</span>Past Questions</a>
                <a class="side-link {{ request()->routeIs('syllabus.*') ? 'is-active' : '' }}" href="{{ route('syllabus.index') }}"><span aria-hidden="true">☰</span>Syllabus</a>
                <a class="side-link {{ request()->routeIs('study-planner.*') ? 'is-active' : '' }}" href="{{ route('study-planner.index') }}"><span aria-hidden="true">✦</span>Subject Planner</a>
                <a class="side-link {{ request()->routeIs('study-guides.*') ? 'is-active' : '' }}" href="{{ route('study-guides.index') }}"><span aria-hidden="true">✎</span>Study Guides</a>
                <a class="side-link {{ request()->routeIs('quizzes.*') ? 'is-active' : '' }}" href="{{ route('quizzes.index') }}"><span aria-hidden="true">?</span>Quiz</a>
                <a class="side-link {{ request()->routeIs('mock-exams.*') ? 'is-active' : '' }}" href="{{ route('mock-exams.index') }}"><span aria-hidden="true">▤</span>Mock Exams</a>
                <a class="side-link {{ request()->routeIs('local-mock-exams.*') ? 'is-active' : '' }}" href="{{ route('local-mock-exams.history') }}"><span aria-hidden="true">🗎</span>Saved Papers</a>
                <a class="side-link {{ request()->route('section') === 'ai-tutor' ? 'is-active' : '' }}" href="{{ route('workspace.section', 'ai-tutor') }}"><span aria-hidden="true">✧</span>AI Tutor</a>
                <a class="side-link {{ request()->route('section') === 'progress' ? 'is-active' : '' }}" href="{{ route('workspace.section', 'progress') }}">Overview &amp; readiness</a>
                <a class="side-link {{ request()->routeIs('billing.*') ? 'is-active' : '' }}" href="{{ route('billing.entitlements') }}"><span aria-hidden="true">◇</span>Subscriptions</a>
            </nav>
            <a class="sidebar-profile" href="{{ route('profile.edit') }}"><span class="profile-avatar">{{ mb_strtoupper(mb_substr(auth()->user()->name, 0, 1)) }}</span><span><strong>{{ auth()->user()->name }}</strong><small>Student account</small></span></a>
        </aside>
        <div class="workspace-main">
            <header class="workspace-topbar">
                <a class="mobile-brand" href="{{ route('dashboard') }}"><img class="brand-mark-image" src="{{ asset('images/exampilot-mark.png') }}" alt=""><img class="brand-wordmark-image" src="{{ asset('images/exampilot-wordmark.png') }}" alt="ExamPilot"></a>
                <div class="topbar-note">Your learning space</div>
                <div class="topbar-actions">@include('components.pwa-install-button')<a class="topbar-home" href="{{ route('home') }}">About ExamPilot</a><form method="POST" action="{{ route('logout') }}" data-pwa-clear-offline>@csrf<button class="logout-button" type="submit">Sign out</button></form></div>
                <details class="mobile-menu">
                    <summary aria-label="Open navigation menu"><span aria-hidden="true">☰</span><span class="sr-only">Menu</span></summary>
                    <nav aria-label="More navigation links">
                        <a href="{{ route('workspace.section', 'ai-tutor') }}">AI Tutor</a>
                        <a href="{{ route('study-planner.index') }}">Subject Planner</a>
                        <a href="{{ route('study-guides.index') }}">Study Guides</a>
                        <a href="{{ route('syllabus.index') }}">Syllabus</a>
                        <a href="{{ route('quizzes.index') }}">Quiz</a>
                        <a href="{{ route('local-mock-exams.history') }}">Saved Papers</a>
                        <a href="{{ route('workspace.section', 'progress') }}">Overview &amp; readiness</a>
                        <a href="{{ route('billing.entitlements') }}">Subscriptions</a>
                        <a href="{{ route('profile.edit') }}">Profile</a>
                        <a href="{{ route('home') }}">About ExamPilot</a>
                        <form method="POST" action="{{ route('logout') }}" data-pwa-clear-offline>@csrf<button type="submit">Sign out</button></form>
                    </nav>
                </details>
            </header>
            <main class="workspace-content">@yield('content')</main>
            <p class="pwa-offline-notice" data-pwa-offline-notice role="status" aria-live="polite" hidden>You're offline. Some pages need a connection.</p>
        </div>
    </div>
    @include('components.pwa-install-dialog')
    <nav class="mobile-nav" aria-label="Mobile navigation">
        <a class="{{ request()->routeIs('dashboard') ? 'is-active' : '' }}" href="{{ route('dashboard') }}"><span aria-hidden="true">⌂</span>Home</a>
        <a class="{{ request()->routeIs('practice.*', 'exams.*') ? 'is-active' : '' }}" href="{{ route('practice.index') }}"><span aria-hidden="true">▣</span>Practice</a>
        <a class="{{ request()->routeIs('mock-exams.*') ? 'is-active' : '' }}" href="{{ route('mock-exams.index') }}"><span aria-hidden="true">◷</span>Mock exams</a>
        <a class="{{ request()->route('section') === 'progress' ? 'is-active' : '' }}" href="{{ route('workspace.section', 'progress') }}"><span aria-hidden="true">▥</span>Overview</a>
        <a class="{{ request()->routeIs('quizzes.*') ? 'is-active' : '' }}" href="{{ route('quizzes.index') }}"><span aria-hidden="true">?</span>Quizzes</a>
    </nav>
    <aside class="quiz-notification-inbox" data-quiz-inbox data-invitations-url="{{ route('quizzes.invitations') }}" data-presence-url="{{ route('quizzes.presence') }}" data-response-url="{{ url('/quizzes/__QUIZ__/respond') }}" aria-live="polite" aria-label="Quiz challenge invitations" hidden>
        <div class="quiz-inbox-heading"><strong>Quiz challenges</strong><button type="button" data-enable-quiz-notifications>Enable desktop alerts</button></div>
        <div data-quiz-invitations></div>
    </aside>
    @include('components.feedback-popup')
    <script src="{{ asset('pwa-install.js') }}"></script>
</body>
</html>
