<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="theme-color" content="#03045e">
    <title>GoIsland — Semporna trips, organised</title>
    <style>
        :root {
            color-scheme: light;
            --ink: #03045e;
            --ink-soft: #023e8a;
            --sea: #0077b6;
            --sea-light: #00b4d8;
            --sea-pale: #90e0ef;
            --paper: #f7fcfe;
            --muted: #536b83;
            --line: rgba(3, 4, 94, .14);
        }

        * { box-sizing: border-box; }
        html { scroll-behavior: smooth; }
        body {
            margin: 0;
            background: var(--paper);
            color: var(--ink);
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
            background: rgba(202, 240, 248, .94);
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
            background: var(--sea-light);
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
        .nav-links a:hover, .text-link:hover { color: var(--sea); }
        .nav-actions { display: flex; align-items: center; gap: 10px; }
        .button {
            display: inline-flex;
            min-height: 44px;
            align-items: center;
            justify-content: center;
            padding: 0 19px;
            border: 1px solid transparent;
            border-radius: 10px;
            color: #fff;
            background: var(--sea);
            font: inherit;
            font-size: .9rem;
            font-weight: 750;
            text-decoration: none;
            transition: transform .18s ease, background .18s ease;
        }
        .button:hover { transform: translateY(-2px); background: var(--sea-light); color: var(--ink); }
        .button-outline {
            border-color: rgba(3, 4, 94, .25);
            color: var(--ink);
            background: transparent;
        }
        .button-outline:hover { background: rgba(0, 180, 216, .12); color: var(--ink); }
        .button-small { min-height: 38px; padding: 0 15px; font-size: .82rem; }

        .hero {
            padding: 78px 0 88px;
            background: linear-gradient(125deg, var(--ink) 0%, var(--ink-soft) 58%, var(--sea) 100%);
            color: var(--paper);
        }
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
            border: 1px solid rgba(144, 224, 239, .48);
            border-radius: 999px;
            color: var(--sea-pale);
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
        .hero-copy > p { max-width: 470px; margin: 0; color: var(--paper); font-size: 1.03rem; }
        .hero-actions { display: flex; flex-wrap: wrap; gap: 12px; margin-top: 25px; }
        .supporting-copy { margin-top: 20px !important; color: var(--sea-pale) !important; font-size: .78rem !important; }
        .hero .button-outline {
            border-color: rgba(202, 240, 248, .58);
            color: var(--paper);
        }
        .hero .button-outline:hover { background: rgba(202, 240, 248, .12); color: #fff; }

        /* Replace this placeholder block with an <img> when the final hero image is ready. */
        .hero-placeholder {
            position: relative;
            min-height: 325px;
            overflow: hidden;
            border: 1px solid rgba(202, 240, 248, .35);
            border-radius: 22px;
            background: linear-gradient(180deg, var(--ink) 0 52%, var(--sea) 52% 100%);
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
            background: var(--ink-soft);
            clip-path: polygon(0 72%, 18% 25%, 34% 58%, 49% 8%, 66% 62%, 78% 30%, 100% 70%, 100% 100%, 0 100%);
            content: "";
        }
        .hero-placeholder::after {
            z-index: -2;
            bottom: 29%;
            height: 46%;
            background: var(--sea-light);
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
            background: var(--sea-pale);
            box-shadow: 0 0 60px rgba(144, 224, 239, .32);
        }
        .placeholder-waterline {
            position: absolute;
            right: 0;
            bottom: 24%;
            left: 0;
            height: 3px;
            background: rgba(202, 240, 248, .42);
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
            border: 4px solid var(--sea-light);
            border-radius: 5px 5px 2px 2px;
            background: var(--sea);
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
            background: var(--sea-light);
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
            background: rgba(3, 4, 94, .82);
            color: var(--paper);
            font-size: .67rem;
        }
        .wave-edge { height: 25px; background: var(--paper); }
        .section-light { background: var(--paper); color: var(--ink); }
        .section { padding: 82px 0; }
        #how-it-works { scroll-margin-top: 84px; }
        .section-heading { max-width: 620px; margin: 0 auto 38px; text-align: center; }
        .section-heading .eyebrow { border-color: rgba(0, 119, 182, .25); color: var(--sea); }
        h2 { margin: 13px 0 10px; font-size: clamp(2rem, 4vw, 2.8rem); line-height: 1.12; letter-spacing: -.045em; }
        .section-heading p { margin: 0; color: var(--muted); }
        .feature-grid { display: grid; grid-template-columns: repeat(3, 1fr); gap: 18px; }
        .feature-card {
            padding: 24px;
            border: 1px solid rgba(3, 4, 94, .12);
            border-radius: 16px;
            background: #fff;
        }
        .feature-icon {
            display: grid;
            width: 44px;
            height: 44px;
            place-items: center;
            border-radius: 12px;
            background: var(--paper);
            color: var(--sea);
            font-size: 1.35rem;
        }
        .feature-card h3 { margin: 18px 0 7px; font-size: 1.1rem; }
        .feature-card p { margin: 0; color: var(--muted); font-size: .92rem; }
        .trip-grid { display: grid; grid-template-columns: repeat(3, 1fr); gap: 20px; }
        .trip-card {
            overflow: hidden;
            border: 1px solid var(--line);
            border-radius: 18px;
            background: #fff;
            box-shadow: 0 12px 30px rgba(3, 4, 94, .07);
        }
        .trip-photo {
            position: relative;
            overflow: hidden;
            aspect-ratio: 1.55;
            isolation: isolate;
            background: linear-gradient(180deg, #90e0ef 0%, #caf0f8 53%, #00b4d8 53%, #0077b6 100%);
        }
        .trip-photo-organise {
            background: linear-gradient(180deg, #90e0ef 0%, #caf0f8 48%, #0077b6 48%, #00b4d8 100%);
        }
        .trip-photo-explore {
            background: linear-gradient(180deg, #caf0f8 0%, #90e0ef 52%, #00b4d8 52%, #0077b6 100%);
        }
        .trip-photo::before {
            position: absolute;
            z-index: -1;
            right: -8%;
            bottom: 32%;
            left: -8%;
            height: 48%;
            background: var(--ink-soft);
            clip-path: polygon(0 76%, 15% 34%, 27% 59%, 44% 5%, 60% 65%, 76% 28%, 100% 75%, 100% 100%, 0 100%);
            content: "";
        }
        .trip-photo::after {
            position: absolute;
            z-index: -1;
            right: -10%;
            bottom: -18%;
            left: -10%;
            height: 58%;
            border-radius: 50% 50% 0 0 / 20% 20% 0 0;
            background: var(--sea);
            content: "";
        }
        .trip-photo-organise::before { background: #023e8a; }
        .trip-photo-organise::after { background: #00b4d8; }
        .trip-photo-explore::before { background: #0077b6; }
        .trip-photo-explore::after { background: #023e8a; }
        .photo-sun {
            position: absolute;
            top: 16%;
            right: 15%;
            width: 15%;
            aspect-ratio: 1;
            border-radius: 50%;
            background: #fff;
            box-shadow: 0 0 36px rgba(255, 255, 255, .55);
        }
        .photo-boat {
            position: absolute;
            bottom: 24%;
            left: 47%;
            width: 23%;
            height: 7%;
            border-radius: 0 0 50% 50%;
            background: var(--ink);
        }
        .photo-boat::before {
            position: absolute;
            bottom: 100%;
            left: 46%;
            width: 3px;
            height: 180%;
            background: var(--ink);
            content: "";
        }
        .photo-label {
            position: absolute;
            bottom: 12px;
            left: 12px;
            padding: 4px 9px;
            border: 1px solid rgba(255, 255, 255, .45);
            border-radius: 999px;
            background: rgba(3, 4, 94, .76);
            color: #fff;
            font-size: .68rem;
            font-weight: 700;
            letter-spacing: .02em;
        }
        .trip-card-content { padding: 20px 21px 23px; }
        .step-number { color: var(--sea); font-size: .76rem; font-weight: 800; letter-spacing: .08em; }
        .trip-card h3 { margin: 8px 0 6px; font-size: 1.12rem; }
        .trip-card p { margin: 0; color: var(--muted); font-size: .92rem; }
        .guide-panel {
            display: grid;
            grid-template-columns: 1fr auto;
            align-items: center;
            gap: 32px;
            padding: 38px;
            border: 1px solid var(--line);
            border-radius: 20px;
            background: linear-gradient(120deg, var(--ink) 0%, var(--ink-soft) 60%, var(--sea) 100%);
            color: var(--paper);
        }
        .guide-panel h2 { margin-top: 0; color: var(--paper); }
        .guide-panel p { max-width: 650px; margin-bottom: 0; color: var(--sea-pale); }
        .guide-panel .eyebrow { margin-bottom: 14px; }
        .site-footer { padding: 25px 0; border-top: 1px solid var(--line); color: var(--muted); font-size: .82rem; }
        .footer-inner { display: flex; align-items: center; justify-content: space-between; gap: 20px; }
        .footer-links { display: flex; gap: 20px; }
        .footer-links a { color: var(--muted); text-decoration: none; }
        .footer-links a:hover { color: var(--sea); }

        @media (max-width: 760px) {
            .shell { width: min(100% - 36px, 560px); }
            .nav { min-height: 64px; }
            .nav-links { display: none; }
            .hero { padding: 60px 0 65px; }
            .hero-grid { grid-template-columns: 1fr; gap: 36px; }
            .hero-placeholder { min-height: 280px; }
            .feature-grid, .trip-grid { grid-template-columns: 1fr; }
            .feature-grid { gap: 12px; }
            .trip-grid { gap: 16px; }
            .trip-photo { aspect-ratio: 1.8; }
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
                    <span class="eyebrow">Timbun Mata, Semporna</span>
                    <h1>Island trips,<br>organised.</h1>
                    <p>GoIsland brings bookings, boat rental, water-based activity add-ons, passenger manifests and trip finances into one system for Semporna tour operators, with an AR fishing guide.</p>
                    <div class="hero-actions">
                        <a class="button" href="auth/register.php">Book a trip</a>
                    </div>
                    <p class="supporting-copy">Built for four roles: operator, tourism agent, boatman and tourist.</p>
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
                </div>
                <div class="feature-grid" id="who-its-for">
                    <article class="feature-card">
                        <span class="feature-icon" aria-hidden="true">🧭</span>
                        <h3>For tourists</h3>
                        <p>Request a trip, manage activities add-ons, and experience AR fishing guide.</p>
                    </article>
                    <article class="feature-card">
                        <span class="feature-icon" aria-hidden="true">🗂️</span>
                        <h3>For operator</h3>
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
                <div class="trip-grid">
                    <article class="trip-card">
                        <div class="trip-photo trip-photo-request" role="img" aria-label="Illustrated photo placeholder for planning an island trip">
                            <span class="photo-sun" aria-hidden="true"></span>
                            <span class="photo-boat" aria-hidden="true"></span>
                            <span class="photo-label" aria-hidden="true">Photo placeholder</span>
                        </div>
                        <div class="trip-card-content">
                            <span class="step-number">01 — REQUEST</span>
                            <h3>Plan your trip</h3>
                            <p>Tourists or agents submit a booking request with trip and passenger details.</p>
                        </div>
                    </article>
                    <article class="trip-card">
                        <div class="trip-photo trip-photo-organise" role="img" aria-label="Illustrated photo placeholder for preparing a boat">
                            <span class="photo-sun" aria-hidden="true"></span>
                            <span class="photo-boat" aria-hidden="true"></span>
                            <span class="photo-label" aria-hidden="true">Photo placeholder</span>
                        </div>
                        <div class="trip-card-content">
                            <span class="step-number">02 — ORGANISE</span>
                            <h3>Prepare the boat</h3>
                            <p>Operators review requests and coordinate boat assignments and trip information.</p>
                        </div>
                    </article>
                    <article class="trip-card">
                        <div class="trip-photo trip-photo-explore" role="img" aria-label="Illustrated photo placeholder for exploring the Semporna islands">
                            <span class="photo-sun" aria-hidden="true"></span>
                            <span class="photo-boat" aria-hidden="true"></span>
                            <span class="photo-label" aria-hidden="true">Photo placeholder</span>
                        </div>
                        <div class="trip-card-content">
                            <span class="step-number">03 — EXPLORE</span>
                            <h3>Enjoy Semporna</h3>
                            <p>Boatmen use the trip details, while visitors discover marine life with the AR guide.</p>
                        </div>
                    </article>
                </div>
            </div>
        </section>

        <section class="section" id="ar-guide">
            <div class="shell">
                <div class="guide-panel">
                    <div>
                        <span class="eyebrow">Coming into view</span>
                        <h2>AR fishing guide</h2>
                        <p>The GoIsland AR guide is designed to help visitors set up their fishing experience.</p>
                    </div>
                    <a class="button" href="auth/register.php">Get started</a>
                </div>
            </div>
        </section>
    </main>

    <footer class="site-footer">
        <div class="shell footer-inner">
            <a class="brand" href="index.php"><span class="brand-mark" aria-hidden="true">≈</span><span>GoIsland</span></a>
            <span>Timbun Mata, Semporna · Island trips, organised.</span>
            <div class="footer-links">
                <a href="auth/login.php">Log in</a>
                <a href="auth/register.php">Register</a>
            </div>
        </div>
        <p align="center">Copyright © 2026 GoIsland. All rights reserved.</p>
    </footer>
</body>
</html>
