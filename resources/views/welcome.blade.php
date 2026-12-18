<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="theme-color" content="#102a43">
    <link rel="manifest" href="{{ asset('manifest.webmanifest') }}">
    <link rel="icon" type="image/png" href="{{ asset('images/exampilot-mark.png') }}">
    <title>ExamPilot — Study smarter. Score higher.</title>
    <meta name="description" content="Prepare for JAMB, WAEC, NECO, and NABTEB with focused practice and clear explanations.">
    @vite(['resources/css/app.css', 'resources/js/app.js'])
</head>
<body class="landing-page" data-pwa-user-id="{{ auth()->check() ? auth()->id() : '' }}">
    <script src="{{ asset('offline-store.js') }}"></script>
    <header class="topbar">
        <nav class="shell nav" aria-label="Main navigation">
            <a class="brand" href="{{ route('home') }}"><img class="brand-mark-image" src="{{ asset('images/exampilot-mark.png') }}" alt=""><img class="brand-wordmark-image" src="{{ asset('images/exampilot-wordmark.png') }}" alt="ExamPilot"></a>
            <div class="nav-links"><a href="#exams">Examinations</a><a href="#how-it-works">How it works</a><a href="#about">About</a></div>
            <div class="nav-auth-actions">
                @include('components.pwa-install-button')
                @auth
                    <a class="nav-action" href="{{ route('dashboard') }}">Go to dashboard</a>
                    <form method="POST" action="{{ route('logout') }}" data-pwa-clear-offline>@csrf<button class="nav-auth-link nav-signout" type="submit">Sign out</button></form>
                @else
                    <a class="nav-auth-link" href="{{ route('login') }}">Sign in</a><a class="nav-action" href="{{ route('register') }}">Create account</a>
                @endauth
            </div>
        </nav>
    </header>
    <p class="pwa-offline-notice" data-pwa-offline-notice role="status" aria-live="polite" hidden>You're offline. Some pages need a connection.</p>
    @include('components.pwa-install-dialog')
    <main>
        <section class="landing-hero">
            <div class="shell landing-hero-grid">
                <div class="landing-hero-copy">
                    
                    <h1>Make your next move <span>your best one.</span></h1>
                    <p class="hero-copy">Build confidence with focused practice for Nigeria’s leading school-leaving and university entrance examinations.</p>
                    <div class="hero-cta"><a class="button" href="#exams">Find your examination </a><a class="button secondary" href="#how-it-works">How ExamPilot works</a></div>
                    <div class="landing-trust"><span aria-hidden="true">✓</span> Learn at your pace <span aria-hidden="true">✓</span> Track your progress <span aria-hidden="true">✓</span> Study with purpose</div>
                </div>
                <aside class="landing-preview" aria-label="ExamPilot study overview">
                    <div class="preview-orbit orbit-one"></div><div class="preview-orbit orbit-two"></div>
                    <div class="preview-top"><span class="preview-mark">✦</span><span><strong>One goal at a time</strong><small>Your exam prep, organised</small></span><span class="preview-check">✓</span></div>
                    <div class="preview-title"><span>CHOOSE YOUR PATH</span><strong>Where are you headed?</strong></div>
                    <div class="preview-exam"><img class="preview-exam-icon" src="{{ asset('images/jamb.png') }}" alt=""><span><strong>JAMB UTME</strong><small>University entrance</small></span></div>
                    <div class="preview-exam"><img class="preview-exam-icon" src="{{ asset('images/waec.jpeg') }}" alt=""><span><strong>WAEC SSCE</strong><small>Senior school certificate</small></span></div>
                    <div class="preview-exam"><img class="preview-exam-icon" src="{{ asset('images/neco.jpeg') }}" alt=""><span><strong>NECO SSCE</strong><small>Senior school certificate</small></span></div>
                    <div class="preview-exam"><img class="preview-exam-icon" src="{{ asset('images/nabteb.jpeg') }}" alt=""><span><strong>NABTEB</strong><small>Technical &amp; business</small></span></div>
                    <div class="preview-foot"><span class="preview-foot-dot"></span> Your learning journey starts here</div>
                </aside>
            </div>
        </section>
        <section class="section landing-exams" id="exams">
            <div class="shell">
                <div class="landing-section-heading">
                    <div><h2>Every exam. One place to prepare.</h2><p>Choose the examination you’re working towards. We’ll help you take it one subject at a time.</p></div>
                    <a class="landing-all-link" href="{{ route('exams.index') }}">Browse catalogue </a>
                </div>
                <div class="landing-exam-grid">
                    @foreach ($examOptions as $exam)
                        <article class="landing-exam-card">
                            <div class="landing-exam-card-top"><img class="landing-exam-icon" src="{{ asset('images/'.$exam['image']) }}" alt=""><span class="availability {{ $exam['available'] ? 'available' : 'upcoming' }}"><i></i>{{ $exam['available'] ? 'Available now' : 'Coming soon' }}</span></div>
                            <span class="landing-exam-code">{{ $exam['code'] }}</span>
                            <h3>{{ $exam['name'] }}</h3>
                            <p class="landing-exam-fullname">{{ $exam['full_name'] }}</p>
                            <p class="landing-exam-description">{{ $exam['description'] }}</p>
                            @if ($exam['available'])
                                <a class="landing-exam-link" href="{{ $exam['url'] }}">Explore {{ $exam['code'] }} </a>
                            @else
                                <span class="landing-exam-link disabled" aria-label="{{ $exam['name'] }} preparation is coming soon">On our roadmap </span>
                            @endif
                        </article>
                    @endforeach
                </div>
            </div>
        </section>
        <section class="landing-how" id="how-it-works">
            <div class="shell">
                <div class="section-heading"><h2>Small steps. Stronger results.</h2><p>Turn exam preparation into a routine you can keep.</p></div>
                <div class="features landing-features">
                    <article class="feature"><span class="feature-icon" aria-hidden="true">01</span><div><h3>Choose what matters</h3><p>Find your examination and focus on the subjects you need.</p></div></article>
                    <article class="feature"><span class="feature-icon" aria-hidden="true">02</span><div><h3>Practise with purpose</h3><p>Work through questions at your pace and learn from explanations.</p></div></article>
                    <article class="feature"><span class="feature-icon" aria-hidden="true">03</span><div><h3>See your progress</h3><p>Build a clearer picture of what you know and what to revisit.</p></div></article>
                </div>
            </div>
        </section>
    </main>
    <footer class="footer" id="about"><div class="shell footer-inner"><span>© {{ date('Y') }} ExamPilot · Study smarter. Score higher.</span></div></footer>
    @include('components.feedback-popup')
    <script src="{{ asset('pwa-install.js') }}"></script>
</body>
</html>
