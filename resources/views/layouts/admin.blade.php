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
    <script src="{{ asset('offline-store.js') }}"></script>
    <div class="workspace-shell">
        <aside class="sidebar" aria-label="Administrator navigation">
            <a class="workspace-brand" href="{{ route('admin.dashboard') }}"><img class="brand-mark-image" src="{{ asset('images/exampilot-mark.png') }}" alt=""><img class="brand-wordmark-image" src="{{ asset('images/exampilot-wordmark.png') }}" alt="ExamPilot"></a>
            <nav class="side-nav">
                @include('components.admin-navigation-links')
            </nav>
            <div class="sidebar-profile"><span class="profile-avatar">{{ mb_strtoupper(mb_substr(auth()->user()->name, 0, 1)) }}</span><span><strong>{{ auth()->user()->name }}</strong><small>Administrator</small></span></div>
        </aside>
        <div class="workspace-main">
            <header class="workspace-topbar">
                <a class="mobile-brand" href="{{ route('admin.dashboard') }}"><img class="brand-mark-image" src="{{ asset('images/exampilot-mark.png') }}" alt=""><img class="brand-wordmark-image" src="{{ asset('images/exampilot-wordmark.png') }}" alt="ExamPilot Admin"></a>
                <div class="topbar-note">Administration</div>
                <div class="topbar-actions">@include('components.pwa-install-button')<a class="topbar-home" href="{{ route('home') }}">View site</a><form method="POST" action="{{ route('admin.logout') }}" data-pwa-clear-offline>@csrf<button class="logout-button" type="submit">Sign out</button></form></div>
                <details class="mobile-menu">
                    <summary aria-label="Open navigation menu"><span aria-hidden="true">☰</span><span class="sr-only">Menu</span></summary>
                    <nav aria-label="Administrator menu">
                        @include('components.admin-navigation-links')
                        <form method="POST" action="{{ route('admin.logout') }}" data-pwa-clear-offline>@csrf<button type="submit">Sign out</button></form>
                    </nav>
                </details>
            </header>
            <main class="workspace-content">@yield('content')</main>
        </div>
    </div>
    @include('components.feedback-popup')
    @include('components.pwa-install-dialog')
    <script src="{{ asset('pwa-install.js') }}"></script>
</body>
</html>
