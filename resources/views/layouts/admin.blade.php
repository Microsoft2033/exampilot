<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="theme-color" content="#082f68">
    <title>@yield('title', 'Admin dashboard') · ExamPilot Admin</title>
    <link rel="icon" type="image/png" href="{{ asset('images/exampilot-mark.png') }}">
    @vite(['resources/css/app.css', 'resources/js/app.js'])
</head>
<body class="workspace-body admin-body">
    <div class="workspace-shell">
        <aside class="sidebar" aria-label="Administrator navigation">
            <a class="workspace-brand" href="{{ route('admin.dashboard') }}"><img class="brand-mark-image" src="{{ asset('images/exampilot-mark.png') }}" alt=""><img class="brand-wordmark-image" src="{{ asset('images/exampilot-wordmark.png') }}" alt="ExamPilot"></a>
            <nav class="side-nav">
                <a class="side-link {{ request()->routeIs('admin.dashboard') ? 'is-active' : '' }}" href="{{ route('admin.dashboard') }}">Dashboard</a>
                @can('content.questions.access')<a class="side-link {{ request()->routeIs('admin.content.questions.index', 'admin.content.questions.show', 'admin.content.questions.create', 'admin.content.questions.revise', 'admin.content.topics.*') ? 'is-active' : '' }}" href="{{ route('admin.content.questions.index') }}">Question management</a><a class="side-link {{ request()->routeIs('admin.content.questions.quality') ? 'is-active' : '' }}" href="{{ route('admin.content.questions.quality') }}">Question quality</a>@endcan
                @can('content.questions.access')<a class="side-link {{ request()->routeIs('admin.content.questions.bulk*') ? 'is-active' : '' }}" href="{{ route('admin.content.questions.bulk') }}">Question CSV tools</a>@endcan
                @can('content.sources.access')<a class="side-link {{ request()->routeIs('admin.content.sources.*') ? 'is-active' : '' }}" href="{{ route('admin.content.sources.index') }}">Content sources</a>@endcan
                @can('content.questions.review')<a class="side-link {{ request()->routeIs('admin.content.reports.*') ? 'is-active' : '' }}" href="{{ route('admin.content.reports.index') }}">Question reports</a>@endcan
                @can('billing.catalog.manage')<a class="side-link {{ request()->routeIs('admin.billing.catalog') ? 'is-active' : '' }}" href="{{ route('admin.billing.catalog') }}">Plan catalog</a><a class="side-link {{ request()->routeIs('admin.billing.grants*') ? 'is-active' : '' }}" href="{{ route('admin.billing.grants') }}">Fund user from plan</a>@endcan
                @can('mock.blueprints.manage')<a class="side-link {{ request()->routeIs('admin.mock-exams.*') ? 'is-active' : '' }}" href="{{ route('admin.mock-exams.index') }}">Mock blueprints</a>@endcan
                @can('ai.usage.view')<a class="side-link {{ request()->routeIs('admin.ai-usage.*') ? 'is-active' : '' }}" href="{{ route('admin.ai-usage.ocr') }}">AI usage</a>@endcan
                @can('ai.credits.adjust')<a class="side-link {{ request()->routeIs('admin.ai-credits.*') ? 'is-active' : '' }}" href="{{ route('admin.ai-credits.index') }}">AI credit adjustments</a>@endcan
                @can('audit.logs.view')<a class="side-link {{ request()->routeIs('admin.audit-logs.*') ? 'is-active' : '' }}" href="{{ route('admin.audit-logs.index') }}">Audit logs</a>@endcan
                @can('staff.access')<a class="side-link {{ request()->routeIs('admin.staff.*') ? 'is-active' : '' }}" href="{{ route('admin.staff.index') }}">Staff access</a>@endcan
                @can('platform.alerts.view')<a class="side-link {{ request()->routeIs('admin.alerts.*') ? 'is-active' : '' }}" href="{{ route('admin.alerts.index') }}">Platform alerts</a>@endcan
                <a class="side-link {{ request()->routeIs('admin.security*') ? 'is-active' : '' }}" href="{{ route('admin.security') }}">Account security</a>
            </nav>
            <div class="sidebar-profile"><span class="profile-avatar">{{ mb_strtoupper(mb_substr(auth()->user()->name, 0, 1)) }}</span><span><strong>{{ auth()->user()->name }}</strong><small>Administrator</small></span></div>
        </aside>
        <div class="workspace-main">
            <header class="workspace-topbar">
                <a class="mobile-brand" href="{{ route('admin.dashboard') }}"><img class="brand-mark-image" src="{{ asset('images/exampilot-mark.png') }}" alt=""><img class="brand-wordmark-image" src="{{ asset('images/exampilot-wordmark.png') }}" alt="ExamPilot Admin"></a>
                <div class="topbar-note">Administration</div>
                <div class="topbar-actions"><a class="topbar-home" href="{{ route('home') }}">View site</a><form method="POST" action="{{ route('admin.logout') }}">@csrf<button class="logout-button" type="submit">Sign out</button></form></div>
            </header>
            <main class="workspace-content">@yield('content')</main>
        </div>
    </div>
    @include('components.feedback-popup')
</body>
</html>
