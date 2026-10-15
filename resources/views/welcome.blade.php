<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="theme-color" content="#102a43">
    <link rel="icon" type="image/png" href="{{ asset('images/exampilot-mark.png') }}">
    <title>ExamPilot — Study smarter. Score higher.</title>
    <meta name="description" content="A clearer, more confident way to prepare for your next examination.">
    @vite(['resources/css/app.css', 'resources/js/app.js'])
</head>
<body>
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
        <section class="hero">
            <div class="shell hero-grid">
                <div>
                    <div class="eyebrow">A better way to get ready</div>
                    <h1>Study smarter. <span>Score higher.</span></h1>
                    <p class="hero-copy">Practise exam questions, understand your answers, and see what to study next — all in one calm, focused place.</p>
                    <div class="hero-cta"><a class="button" href="{{ route('exams.index') }}">Explore examinations <span aria-hidden="true">&nbsp;→</span></a><a class="button secondary" href="#how-it-works">How ExamPilot works</a></div>
                    <p class="trust-note">Built for Nigerian learners. Designed for learning that lasts.</p>
                </div>
                <div class="study-card" aria-label="Preview of a practice question">
                    <div class="card-top"><span>Illustrative preview · Mathematics</span><span class="pill">Example</span></div>
                    <h2>If 2x + 5 = 17, what is the value of x?</h2>
                    <p class="question">Choose the best answer. This is an original example, not an official past question.</p>
                    <div class="option">A &nbsp; 5</div><div class="option selected">B &nbsp; 6</div><div class="option">C &nbsp; 7</div><div class="option">D &nbsp; 11</div>
                    <div class="card-bottom"><span>Understand each answer</span><span>Track your progress&nbsp; ↗</span></div>
                </div>
            </div>
        </section>
        <section class="section" id="exams">
            <div class="shell">
                <div class="section-heading"><h2>Start with JAMB UTME</h2><p>We’re beginning with English Language and Mathematics, then we’ll expand the catalogue with reviewed content.</p></div>
                <div class="exam-grid exam-grid-single">
                    <article class="exam exam-featured"><span class="exam-code">JAMB</span><h3>UTME</h3><p>English Language and Mathematics are the first two subject pages in this catalogue.</p><a class="text-link" href="{{ route('exams.show', ['examBody' => 'JAMB', 'examCode' => 'UTME']) }}">View subjects <span aria-hidden="true">→</span></a></article>
                </div>
            </div>
        </section>
        <section class="feature-band" id="how-it-works">
            <div class="shell features">
                <article class="feature"><span class="feature-icon" aria-hidden="true">01</span><div><h3>Practise at your pace</h3><p>Find questions by examination, subject, year, and topic.</p></div></article>
                <article class="feature"><span class="feature-icon" aria-hidden="true">02</span><div><h3>Understand your answers</h3><p>Review clear explanations and trusted answer guidance.</p></div></article>
                <article class="feature"><span class="feature-icon" aria-hidden="true">03</span><div><h3>Know what to study next</h3><p>Use your practice history to focus on the topics that need you.</p></div></article>
            </div>
        </section>
    </main>
    <footer class="footer" id="about"><div class="shell footer-inner"><span>© {{ date('Y') }} ExamPilot · Prepare smarter. Understand more.</span><span>Question content will be published only after review and rights checks.</span></div></footer>
    @include('components.feedback-popup')
</body>
</html>
