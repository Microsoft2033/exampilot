<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="theme-color" content="#082f68">
    <title>@yield('title', 'Student space') · ExamPilot</title>
    <meta name="description" content="Explore ExamPilot's examination catalogue and prepare with confidence.">
    <link rel="icon" type="image/png" href="{{ asset('images/exampilot-mark.png') }}">
    @vite(['resources/css/app.css', 'resources/js/app.js'])
</head>
<body class="workspace-body">
    <div class="workspace-shell">
        <aside class="sidebar" aria-label="Student navigation">
            <a class="workspace-brand" href="{{ route('dashboard') }}"><img class="brand-mark-image" src="{{ asset('images/exampilot-mark.png') }}" alt=""><img class="brand-wordmark-image" src="{{ asset('images/exampilot-wordmark.png') }}" alt="ExamPilot"></a>
            <nav class="side-nav">
                <a class="side-link {{ request()->routeIs('dashboard') ? 'is-active' : '' }}" href="{{ route('dashboard') }}"><span aria-hidden="true">⌂</span>Dashboard</a>
                <a class="side-link {{ request()->routeIs('practice.*') || request()->routeIs('exams.*') ? 'is-active' : '' }}" href="{{ route('practice.index') }}"><span aria-hidden="true">▣</span>Past Questions</a>
                <a class="side-link {{ request()->routeIs('mock-exams.*') ? 'is-active' : '' }}" href="{{ route('mock-exams.index') }}"><span aria-hidden="true">▤</span>Mock Exams</a>
                <a class="side-link {{ request()->route('section') === 'ai-tutor' ? 'is-active' : '' }}" href="{{ route('workspace.section', 'ai-tutor') }}"><span aria-hidden="true">✧</span>AI Tutor</a>
                <a class="side-link {{ request()->route('section') === 'study-resources' ? 'is-active' : '' }}" href="{{ route('workspace.section', 'study-resources') }}"><span aria-hidden="true">▧</span>Study Resources</a>
                <a class="side-link {{ request()->route('section') === 'progress' ? 'is-active' : '' }}" href="{{ route('workspace.section', 'progress') }}">Progress</a>
                <a class="side-link {{ request()->routeIs('billing.*') ? 'is-active' : '' }}" href="{{ route('billing.entitlements') }}"><span aria-hidden="true">◇</span>Subscriptions</a>
                @can('content.questions.access')
                    <a class="side-link {{ request()->routeIs('admin.content.*') ? 'is-active' : '' }}" href="{{ route('admin.content.questions.index') }}"><span aria-hidden="true">✎</span>Content admin</a>
                @endcan
                @can('ai.usage.view')<a class="side-link {{ request()->routeIs('admin.ai-usage.*') ? 'is-active' : '' }}" href="{{ route('admin.ai-usage.ocr') }}"><span aria-hidden="true">AI</span>AI usage</a>@endcan
                @can('billing.catalog.manage')<a class="side-link {{ request()->routeIs('admin.billing.*') ? 'is-active' : '' }}" href="{{ route('admin.billing.catalog') }}"><span aria-hidden="true">◇</span>Plan catalog</a>@endcan
            </nav>
            <a class="sidebar-profile" href="{{ route('profile.edit') }}"><span class="profile-avatar">{{ mb_strtoupper(mb_substr(auth()->user()->name, 0, 1)) }}</span><span><strong>{{ auth()->user()->name }}</strong><small>Student account</small></span></a>
        </aside>
        <div class="workspace-main">
            <header class="workspace-topbar">
                <a class="mobile-brand" href="{{ route('dashboard') }}"><img class="brand-mark-image" src="{{ asset('images/exampilot-mark.png') }}" alt=""><img class="brand-wordmark-image" src="{{ asset('images/exampilot-wordmark.png') }}" alt="ExamPilot"></a>
                <div class="topbar-note">Your learning space</div>
                <div class="topbar-actions"><a class="topbar-home" href="{{ route('home') }}">About ExamPilot</a><form method="POST" action="{{ route('logout') }}">@csrf<button class="logout-button" type="submit">Sign out</button></form></div>
                <details class="mobile-menu">
                    <summary aria-label="Open more navigation links"><span aria-hidden="true">☰</span><span class="sr-only">More</span></summary>
                    <nav aria-label="More navigation links">
                        <a href="{{ route('workspace.section', 'ai-tutor') }}">AI Tutor</a>
                        <a href="{{ route('workspace.section', 'study-resources') }}">Study resources</a>
                        <a href="{{ route('billing.entitlements') }}">Subscriptions</a>
                        <a href="{{ route('profile.edit') }}">Profile</a>
                        @can('content.questions.access')<a href="{{ route('admin.content.questions.index') }}">Content admin</a>@endcan
                        @can('billing.catalog.manage')<a href="{{ route('admin.billing.catalog') }}">Plan catalog</a>@endcan
                        @can('ai.usage.view')<a href="{{ route('admin.ai-usage.ocr') }}">AI usage</a>@endcan
                        <a href="{{ route('home') }}">About ExamPilot</a>
                        <form method="POST" action="{{ route('logout') }}">@csrf<button type="submit">Sign out</button></form>
                    </nav>
                </details>
            </header>
            <main class="workspace-content">@yield('content')</main>
        </div>
    </div>
    <nav class="mobile-nav" aria-label="Mobile navigation">
        <a class="{{ request()->routeIs('dashboard') ? 'is-active' : '' }}" href="{{ route('dashboard') }}"><span aria-hidden="true">⌂</span>Home</a>
        <a class="{{ request()->routeIs('practice.*', 'exams.*') ? 'is-active' : '' }}" href="{{ route('practice.index') }}"><span aria-hidden="true">▣</span>Practice</a>
        <a class="{{ request()->routeIs('mock-exams.*') ? 'is-active' : '' }}" href="{{ route('mock-exams.index') }}"><span aria-hidden="true">◷</span>Mock exams</a>
        <a class="{{ request()->route('section') === 'progress' ? 'is-active' : '' }}" href="{{ route('workspace.section', 'progress') }}">Progress</a>
        <a class="{{ request()->route('section') === 'study-resources' || request()->route('section') === 'ai-tutor' || request()->routeIs('billing.*', 'profile.*', 'admin.content.*') ? 'is-active' : '' }}" href="{{ route('workspace.section', 'study-resources') }}"><span aria-hidden="true">☰</span>More</a>
    </nav>
    @include('components.feedback-popup')
</body>
</html>
