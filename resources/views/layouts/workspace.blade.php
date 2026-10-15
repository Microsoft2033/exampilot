<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="theme-color" content="#082f68">
    <title>@yield('title', 'Student space') · ExamPilot</title>
    <meta name="description" content="Explore ExamPilot's examination catalogue and prepare with confidence.">
    <link rel="icon" type="image/svg+xml" href="{{ asset('favicon.svg') }}">
    @vite(['resources/css/app.css', 'resources/js/app.js'])
</head>
<body class="workspace-body">
    <div class="workspace-shell">
        <aside class="sidebar" aria-label="Student navigation">
            <a class="workspace-brand" href="{{ route('dashboard') }}"><span class="brand-symbol" aria-hidden="true">↗</span><span>ExamPilot</span></a>
            <nav class="side-nav">
                <a class="side-link {{ request()->routeIs('dashboard') ? 'is-active' : '' }}" href="{{ route('dashboard') }}"><span aria-hidden="true">⌂</span>Dashboard</a>
                <a class="side-link {{ request()->routeIs('exams.*') ? 'is-active' : '' }}" href="{{ route('exams.index') }}"><span aria-hidden="true">▣</span>Past Questions</a>
                <a class="side-link {{ request()->route('section') === 'mock-exams' ? 'is-active' : '' }}" href="{{ route('workspace.section', 'mock-exams') }}"><span aria-hidden="true">▤</span>Mock Exams</a>
                <a class="side-link {{ request()->route('section') === 'ai-tutor' ? 'is-active' : '' }}" href="{{ route('workspace.section', 'ai-tutor') }}"><span aria-hidden="true">✧</span>AI Tutor</a>
                <a class="side-link {{ request()->route('section') === 'study-resources' ? 'is-active' : '' }}" href="{{ route('workspace.section', 'study-resources') }}"><span aria-hidden="true">▧</span>Study Resources</a>
                <a class="side-link {{ request()->route('section') === 'progress' ? 'is-active' : '' }}" href="{{ route('workspace.section', 'progress') }}"><span aria-hidden="true">↗</span>Progress</a>
                <a class="side-link {{ request()->route('section') === 'subscriptions' ? 'is-active' : '' }}" href="{{ route('workspace.section', 'subscriptions') }}"><span aria-hidden="true">◇</span>Subscriptions</a>
            </nav>
            <div class="sidebar-profile"><span class="profile-avatar">S</span><span><strong>Study space</strong><small>Guest learner</small></span></div>
        </aside>
        <div class="workspace-main">
            <header class="workspace-topbar">
                <a class="mobile-brand" href="{{ route('dashboard') }}"><span class="brand-symbol" aria-hidden="true">↗</span> ExamPilot</a>
                <div class="topbar-note">Your learning space</div>
                <a class="topbar-home" href="{{ route('home') }}">About ExamPilot <span aria-hidden="true">↗</span></a>
            </header>
            <main class="workspace-content">@yield('content')</main>
        </div>
    </div>
    <nav class="mobile-nav" aria-label="Mobile navigation">
        <a class="{{ request()->routeIs('dashboard') ? 'is-active' : '' }}" href="{{ route('dashboard') }}"><span>⌂</span>Home</a>
        <a class="{{ request()->routeIs('exams.*') ? 'is-active' : '' }}" href="{{ route('exams.index') }}"><span>▣</span>Practice</a>
        <a href="{{ route('workspace.section', 'ai-tutor') }}"><span>✧</span>AI Tutor</a>
        <a href="{{ route('workspace.section', 'progress') }}"><span>↗</span>Progress</a>
        <a href="{{ route('workspace.section', 'study-resources') }}"><span>☰</span>More</a>
    </nav>
</body>
</html>
