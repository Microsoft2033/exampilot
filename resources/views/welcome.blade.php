<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="theme-color" content="#102a43">
    <link rel="icon" type="image/png" href="{{ asset('images/exampilot-mark.png') }}">
    <title>ExamPilot — Study smarter. Score higher.</title>
    <meta name="description" content="Prepare for JAMB, WAEC, NECO, and NABTEB with focused practice and clear explanations.">
    @vite(['resources/css/app.css', 'resources/js/app.js'])
</head>
<body class="landing-page">
    <header class="topbar">
        <nav class="shell nav" aria-label="Main navigation">
            <a class="brand" href="{{ route('home') }}"><img class="brand-mark-image" src="{{ asset('images/exampilot-mark.png') }}" alt=""><img class="brand-wordmark-image" src="{{ asset('images/exampilot-wordmark.png') }}" alt="ExamPilot"></a>
            <div class="nav-links"><a href="#exams">Examinations</a><a href="#how-it-works">How it works</a><a href="#about">About</a></div>
            <div class="nav-auth-actions">
                @auth
                    <a class="nav-action" href="{{ route('dashboard') }}">Go to dashboard</a>
                    <form method="POST" action="{{ route('logout') }}">@csrf<button class="nav-auth-link nav-signout" type="submit">Sign out</button></form>
                @else
                    <a class="nav-auth-link" href="{{ route('login') }}">Sign in</a><a class="nav-action" href="{{ route('register') }}">Create account</a>
                @endauth
            </div>
        </nav>
    </header>
    <main>
        <section class="landing-hero">
            <div class="shell landing-hero-grid">
                <div class="landing-hero-copy">
                    <div class="eyebrow">Your next exam, better prepared</div>
                    <h1>Make your next move <span>your best one.</span></h1>
                    <p class="hero-copy">Build confidence with focused practice for Nigeria’s leading school-leaving and university entrance examinations.</p>
                    <div class="hero-cta"><a class="button" href="#exams">Find your examination <span aria-hidden="true">→</span></a><a class="button secondary" href="#how-it-works">How ExamPilot works</a></div>
                    <div class="landing-trust"><span aria-hidden="true">✓</span> Learn at your pace <span aria-hidden="true">✓</span> Track your progress <span aria-hidden="true">✓</span> Study with purpose</div>
                </div>
                <aside class="landing-preview" aria-label="ExamPilot study overview">
                    <div class="preview-orbit orbit-one"></div><div class="preview-orbit orbit-two"></div>
                    <div class="preview-top"><span class="preview-mark">✦</span><span><strong>One goal at a time</strong><small>Your exam prep, organised</small></span><span class="preview-check">✓</span></div>
                    <div class="preview-title"><span>CHOOSE YOUR PATH</span><strong>Where are you headed?</strong></div>
                    <div class="preview-exam"><span class="preview-exam-icon blue">JU</span><span><strong>JAMB UTME</strong><small>University entrance</small></span><b>→</b></div>
                    <div class="preview-exam"><span class="preview-exam-icon green">W</span><span><strong>WAEC SSCE</strong><small>Senior school certificate</small></span><b>→</b></div>
                    <div class="preview-exam"><span class="preview-exam-icon purple">N</span><span><strong>NECO SSCE</strong><small>Senior school certificate</small></span><b>→</b></div>
                    <div class="preview-exam"><span class="preview-exam-icon orange">N</span><span><strong>NABTEB</strong><small>Technical &amp; business</small></span><b>→</b></div>
                    <div class="preview-foot"><span class="preview-foot-dot"></span> Your learning journey starts here</div>
                </aside>
            </div>
        </section>
        <section class="section landing-exams" id="exams">
            <div class="shell">
                <div class="landing-section-heading">
                    <div><span class="eyebrow">Find your path</span><h2>Every exam. One place to prepare.</h2><p>Choose the examination you’re working towards. We’ll help you take it one subject at a time.</p></div>
                    <a class="landing-all-link" href="{{ route('exams.index') }}">Browse catalogue <span aria-hidden="true">→</span></a>
                </div>
                <div class="landing-exam-grid">
                    @foreach ($examOptions as $exam)
                        <article class="landing-exam-card">
                            <div class="landing-exam-card-top"><span class="landing-exam-icon {{ $exam['tone'] }}">{{ $exam['icon'] }}</span><span class="availability {{ $exam['available'] ? 'available' : 'upcoming' }}"><i></i>{{ $exam['available'] ? 'Available now' : 'Coming soon' }}</span></div>
                            <span class="landing-exam-code">{{ $exam['code'] }}</span>
                            <h3>{{ $exam['name'] }}</h3>
                            <p class="landing-exam-fullname">{{ $exam['full_name'] }}</p>
                            <p class="landing-exam-description">{{ $exam['description'] }}</p>
                            @if ($exam['available'])
                                <a class="landing-exam-link" href="{{ $exam['url'] }}">Explore {{ $exam['code'] }} <span aria-hidden="true">→</span></a>
                            @else
                                <span class="landing-exam-link disabled" aria-label="{{ $exam['name'] }} preparation is coming soon">On our roadmap <span aria-hidden="true">↗</span></span>
                            @endif
                        </article>
                    @endforeach
                </div>
                <p class="landing-catalogue-note">Exam availability depends on the reviewed subjects currently in our catalogue. More preparation paths are on the way.</p>
            </div>
        </section>
        <section class="landing-how" id="how-it-works">
            <div class="shell">
                <div class="section-heading"><span class="eyebrow">A calmer way to study</span><h2>Small steps. Stronger results.</h2><p>Turn exam preparation into a routine you can keep.</p></div>
                <div class="features landing-features">
                    <article class="feature"><span class="feature-icon" aria-hidden="true">01</span><div><h3>Choose what matters</h3><p>Find your examination and focus on the subjects you need.</p></div></article>
                    <article class="feature"><span class="feature-icon" aria-hidden="true">02</span><div><h3>Practise with purpose</h3><p>Work through questions at your pace and learn from explanations.</p></div></article>
                    <article class="feature"><span class="feature-icon" aria-hidden="true">03</span><div><h3>See your progress</h3><p>Build a clearer picture of what you know and what to revisit.</p></div></article>
                </div>
            </div>
        </section>
    </main>
    <footer class="footer" id="about"><div class="shell footer-inner"><span>© {{ date('Y') }} ExamPilot · Study smarter. Score higher.</span><span>Independent study support. No examination body endorsement is implied.</span></div></footer>
    @include('components.feedback-popup')
</body>
</html>
