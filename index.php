<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="theme-color" content="#0b2930">
    <title>GoIsland — Semporna trips, organised</title>
    <style>
        :root {
            color-scheme: dark;
            --ink: #0b2930;
            --ink-soft: #103740;
            --sea: #176f76;
            --sea-light: #238b91;
            --paper: #f5faf8;
            --muted: #b7cbd0;
            --gold: #f4c875;
            --line: rgba(222, 241, 238, .16);
        }

        * { box-sizing: border-box; }
        html { scroll-behavior: smooth; }
        body {
            margin: 0;
            background: var(--ink);
            color: var(--paper);
            font-family: Inter, ui-sans-serif, system-ui, -apple-system, BlinkMacSystemFont, "Segoe UI", sans-serif;
            line-height: 1.6;
        }
        a { color: inherit; }
        .shell { width: min(1120px, calc(100% - 48px)); margin: 0 auto; }
        .site-header {
            position: sticky;
            z-index: 10;
            top: 0;
            border-bottom: 1px solid var(--line);
            background: rgba(11, 41, 48, .94);
            backdrop-filter: blur(14px);
        }
        .nav {
            min-height: 72px;
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 24px;
        }
        .brand {
            display: inline-flex;
            align-items: center;
            gap: 10px;
            text-decoration: none;
            font-size: 1.05rem;
            font-weight: 800;
            letter-spacing: -.03em;
        }
        .brand-mark {
            display: grid;
            width: 30px;
            height: 30px;
            place-items: center;
            border-radius: 50%;
            background: var(--gold);
            color: var(--ink);
            font-size: 17px;
        }
        .nav-links { display: flex; align-items: center; gap: 30px; }
        .nav-links a {
            color: var(--muted);
            font-size: .85rem;
            font-weight: 650;
            text-decoration: none;
        }
        .nav-links a:hover, .text-link:hover { color: var(--gold); }
        .nav-actions { display: flex; align-items: center; gap: 10px; }
        .button {
            display: inline-flex;
            min-height: 44px;
            align-items: center;
            justify-content: center;
            padding: 0 19px;
            border: 1px solid transparent;
            border-radius: 10px;
            color: var(--ink);
            background: var(--gold);
            font: inherit;
            font-size: .9rem;
            font-weight: 750;
            text-decoration: none;
            transition: transform .18s ease, background .18s ease;
        }
        .button:hover { transform: translateY(-2px); background: #ffda8b; }
        .button-outline {
            border-color: rgba(222, 241, 238, .28);
            color: var(--paper);
            background: transparent;
        }
        .button-outline:hover { background: rgba(255, 255, 255, .08); }
        .button-small { min-height: 38px; padding: 0 15px; font-size: .82rem; }

        .hero { padding: 78px 0 88px; }
        .hero-grid {
            display: grid;
            grid-template-columns: 1fr 1fr;
            align-items: center;
            gap: clamp(42px, 8vw, 100px);
        }
        .eyebrow {
            display: inline-flex;
            align-items: center;
            gap: 8px;
            padding: 4px 11px;
            border: 1px solid rgba(244, 200, 117, .35);
            border-radius: 999px;
            color: var(--gold);
            font-size: .7rem;
            font-weight: 800;
            letter-spacing: .06em;
            text-transform: uppercase;
        }
        h1 {
            max-width: 570px;
            margin: 20px 0 15px;
            font-size: clamp(2.8rem, 6vw, 4.25rem);
            line-height: 1.05;
            letter-spacing: -.055em;
        }
        .hero-copy > p { max-width: 470px; margin: 0; color: #d3e2e4; font-size: 1.03rem; }
        .hero-actions { display: flex; flex-wrap: wrap; gap: 12px; margin-top: 25px; }
        .supporting-copy { margin-top: 20px !important; color: var(--muted) !important; font-size: .78rem !important; }

        /* Replace this placeholder block with an <img> when the final hero image is ready. */
        .hero-placeholder {
            position: relative;
            min-height: 325px;
            overflow: hidden;
            border: 1px solid rgba(225, 250, 245, .12);
            border-radius: 22px;
            background: linear-gradient(180deg, #123f49 0 52%, #1c7379 52% 100%);
            isolation: isolate;
        }
        .hero-placeholder::before,
        .hero-placeholder::after {
            position: absolute;
            z-index: -1;
            right: -5%;
            bottom: 34%;
            left: -5%;
            height: 44%;
            background: #176b73;
            clip-path: polygon(0 72%, 18% 25%, 34% 58%, 49% 8%, 66% 62%, 78% 30%, 100% 70%, 100% 100%, 0 100%);
            content: "";
        }
        .hero-placeholder::after {
            z-index: -2;
            bottom: 29%;
            height: 46%;
            background: #23858b;
            clip-path: polygon(0 82%, 21% 40%, 38% 69%, 55% 15%, 72% 62%, 84% 39%, 100% 68%, 100% 100%, 0 100%);
            opacity: .8;
        }
        .placeholder-sun {
            position: absolute;
            top: 18%;
            right: 18%;
            width: 68px;
            aspect-ratio: 1;
            border-radius: 50%;
            background: var(--gold);
            box-shadow: 0 0 60px rgba(244, 200, 117, .16);
        }
        .placeholder-waterline {
            position: absolute;
            right: 0;
            bottom: 24%;
            left: 0;
            height: 3px;
            background: rgba(194, 237, 228, .24);
        }
        .placeholder-boat {
            position: absolute;
            bottom: 18%;
            left: 50%;
            width: 150px;
            height: 43px;
            transform: translateX(-50%);
        }
        .placeholder-boat::before {
            position: absolute;
            right: 0;
            bottom: 0;
            left: 0;
            height: 15px;
            border-bottom: 5px solid #e7f2e9;
            border-radius: 0 0 28px 28px;
            background: #e7f2e9;
            clip-path: polygon(0 0, 100% 0, 88% 100%, 12% 100%);
            content: "";
        }
        .placeholder-boat::after {
            position: absolute;
            bottom: 14px;
            left: 46px;
            width: 58px;
            height: 19px;
            border: 4px solid var(--gold);
            border-radius: 5px 5px 2px 2px;
            background: #d2a954;
            content: "";
        }
        .placeholder-mast {
            position: absolute;
            bottom: 32px;
            left: 74px;
            width: 3px;
            height: 34px;
            background: #f5f4e8;
        }
        .placeholder-mast::after {
            position: absolute;
            top: 2px;
            left: 3px;
            width: 19px;
            height: 12px;
            background: var(--gold);
            clip-path: polygon(0 0, 100% 50%, 0 100%);
            content: "";
        }
        .image-hint {
            position: absolute;
            right: 13px;
            bottom: 12px;
            padding: 4px 8px;
            border: 1px solid rgba(255, 255, 255, .2);
            border-radius: 6px;
            background: rgba(11, 41, 48, .72);
            color: #e0eeee;
            font-size: .67rem;
        }
        .wave-edge {
            height: 25px;
            background: radial-gradient(50px 25px at 50% 100%, var(--paper) 98%, transparent 100%) 0 0 / 230px 25px repeat-x;
        }
        .section-light { background: var(--paper); color: var(--ink); }
        .section { padding: 82px 0; }
        .section-heading { max-width: 620px; margin: 0 auto 38px; text-align: center; }
        .section-heading .eyebrow { border-color: rgba(23, 111, 118, .2); color: var(--sea); }
        h2 { margin: 13px 0 10px; font-size: clamp(2rem, 4vw, 2.8rem); line-height: 1.12; letter-spacing: -.045em; }
        .section-heading p { margin: 0; color: #52696e; }
        .feature-grid { display: grid; grid-template-columns: repeat(3, 1fr); gap: 18px; }
        .feature-card {
            padding: 24px;
            border: 1px solid #dfe9e7;
            border-radius: 16px;
            background: #fff;
        }
        .feature-icon {
            display: grid;
            width: 44px;
            height: 44px;
            place-items: center;
            border-radius: 12px;
            background: #e7f4f1;
            font-size: 1.35rem;
        }
        .feature-card h3 { margin: 18px 0 7px; font-size: 1.1rem; }
        .feature-card p { margin: 0; color: #5b6f73; font-size: .92rem; }
        .steps { display: grid; grid-template-columns: repeat(3, 1fr); gap: 30px; }
        .step { padding-top: 20px; border-top: 1px solid var(--line); }
        .step-number { color: var(--gold); font-size: .8rem; font-weight: 800; letter-spacing: .08em; }
        .step h3 { margin: 8px 0; font-size: 1.12rem; }
        .step p { margin: 0; color: var(--muted); font-size: .92rem; }
        .guide-panel {
            display: grid;
            grid-template-columns: 1fr auto;
            align-items: center;
            gap: 32px;
            padding: 38px;
            border: 1px solid var(--line);
            border-radius: 20px;
            background: var(--ink-soft);
        }
        .guide-panel h2 { margin-top: 0; }
        .guide-panel p { max-width: 650px; margin-bottom: 0; color: var(--muted); }
        .guide-panel .eyebrow { margin-bottom: 14px; }
        .site-footer { padding: 25px 0; border-top: 1px solid var(--line); color: var(--muted); font-size: .82rem; }
        .footer-inner { display: flex; align-items: center; justify-content: space-between; gap: 20px; }
        .footer-links { display: flex; gap: 20px; }
        .footer-links a { color: var(--muted); text-decoration: none; }
        .footer-links a:hover { color: var(--gold); }

        @media (max-width: 760px) {
            .shell { width: min(100% - 36px, 560px); }
            .nav { min-height: 64px; }
            .nav-links { display: none; }
            .hero { padding: 60px 0 65px; }
            .hero-grid { grid-template-columns: 1fr; gap: 36px; }
            .hero-placeholder { min-height: 280px; }
            .feature-grid, .steps { grid-template-columns: 1fr; }
            .feature-grid { gap: 12px; }
            .section { padding: 64px 0; }
            .guide-panel { grid-template-columns: 1fr; padding: 27px; }
            .guide-panel .button { justify-self: start; }
        }
        @media (max-width: 420px) {
            .shell { width: calc(100% - 28px); }
            .brand { font-size: .95rem; }
            .nav-actions { gap: 6px; }
            .button-small { min-height: 36px; padding: 0 10px; }
            .hero-actions .button { flex: 1; padding: 0 12px; }
            .footer-inner { align-items: flex-start; flex-direction: column; }
        }
    </style>
</head>
<body>
    <header class="site-header">
        <nav class="shell nav" aria-label="Main navigation">
            <a class="brand" href="index.php" aria-label="GoIsland home">
                <span class="brand-mark" aria-hidden="true">≈</span>
                <span>GoIsland</span>
            </a>
            <div class="nav-links">
                <a href="#features">Features</a>
                <a href="#who-its-for">Who it is for</a>
                <a href="#how-it-works">How it works</a>
                <a href="#ar-guide">AR guide</a>
            </div>
            <div class="nav-actions">
                <a class="button button-outline button-small" href="auth/login.php">Log in</a>
                <a class="button button-small" href="auth/register.php">Register</a>
            </div>
        </nav>
    </header>

    <main>
        <section class="hero">
            <div class="shell hero-grid">
                <div class="hero-copy">
                    <span class="eyebrow">Semporna, Sabah</span>
                    <h1>Island trips,<br>organised.</h1>
                    <p>GoIsland brings bookings, boat assignment, passenger manifests and trip finances into one system for Semporna tour operators, with an AR guide that teaches tourists to identify real fish.</p>
                    <div class="hero-actions">
                        <a class="button" href="auth/register.php">Book a trip</a>
                        <a class="button button-outline" href="auth/login.php">Operator login</a>
                    </div>
                    <p class="supporting-copy">Built for four roles: operator, agent, boatman and tourist.</p>
                </div>

                <div class="hero-placeholder" role="img" aria-label="Replaceable placeholder illustration of a boat among Semporna islands">
                    <span class="placeholder-sun" aria-hidden="true"></span>
                    <span class="placeholder-waterline" aria-hidden="true"></span>
                    <span class="placeholder-boat" aria-hidden="true"><span class="placeholder-mast"></span></span>
                    <span class="image-hint">Hero image placeholder — replace anytime</span>
                </div>
            </div>
        </section>

        <div class="wave-edge" aria-hidden="true"></div>

        <section class="section section-light" id="features">
            <div class="shell">
                <div class="section-heading">
                    <span class="eyebrow">One connected platform</span>
                    <h2>Make every trip easier to manage</h2>
                    <p>From the first booking request to the final passenger manifest, keep the day moving with less paperwork.</p>
                </div>
                <div class="feature-grid" id="who-its-for">
                    <article class="feature-card">
                        <span class="feature-icon" aria-hidden="true">🧭</span>
                        <h3>For tourists</h3>
                        <p>Request a trip, keep passenger details together and explore marine life with the AR guide.</p>
                    </article>
                    <article class="feature-card">
                        <span class="feature-icon" aria-hidden="true">🗂️</span>
                        <h3>For operators &amp; agents</h3>
                        <p>Review bookings, organise boat assignments and keep trip operations in one place.</p>
                    </article>
                    <article class="feature-card">
                        <span class="feature-icon" aria-hidden="true">⚓</span>
                        <h3>For boatmen</h3>
                        <p>Maintain your boat profile and access the trip and passenger information you need.</p>
                    </article>
                </div>
            </div>
        </section>

        <section class="section" id="how-it-works">
            <div class="shell">
                <div class="section-heading">
                    <span class="eyebrow">A simpler trip flow</span>
                    <h2>From request to island day</h2>
                    <p>Clear steps help tourists and local teams stay on the same page.</p>
                </div>
                <div class="steps">
                    <article class="step">
                        <span class="step-number">01 — REQUEST</span>
                        <h3>Plan your trip</h3>
                        <p>Tourists or agents submit a booking request with trip and passenger details.</p>
                    </article>
                    <article class="step">
                        <span class="step-number">02 — ORGANISE</span>
                        <h3>Prepare the boat</h3>
                        <p>Operators review requests and coordinate boat assignments and trip information.</p>
                    </article>
                    <article class="step">
                        <span class="step-number">03 — EXPLORE</span>
                        <h3>Enjoy Semporna</h3>
                        <p>Boatmen use the trip details, while visitors discover marine life with the AR guide.</p>
                    </article>
                </div>
            </div>
        </section>

        <section class="section" id="ar-guide">
            <div class="shell">
                <div class="guide-panel">
                    <div>
                        <span class="eyebrow">Coming into view</span>
                        <h2>Meet the sea life around you</h2>
                        <p>The GoIsland AR guide is designed to help visitors recognise real fish and learn about the marine life around Semporna.</p>
                    </div>
                    <a class="button" href="auth/register.php">Get started</a>
                </div>
            </div>
        </section>
    </main>

    <footer class="site-footer">
        <div class="shell footer-inner">
            <a class="brand" href="index.php"><span class="brand-mark" aria-hidden="true">≈</span><span>GoIsland</span></a>
            <span>Semporna, Sabah · Island trips, organised.</span>
            <div class="footer-links">
                <a href="auth/login.php">Log in</a>
                <a href="auth/register.php">Register</a>
            </div>
        </div>
    </footer>
</body>
</html>
