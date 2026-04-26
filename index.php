<?php
/**
 * Safe Space - Landing Page (Green)
 */

require_once 'config/config.php';

if (is_logged_in()) {
    redirect('dashboard/index.php');
}

if (is_admin_logged_in()) {
    redirect('admin/dashboard.php');
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="description" content="Safe Space - A comprehensive mental health support platform offering anonymous peer support, professional consultations, and community resources">
    <meta name="keywords" content="mental health, support, therapy, counseling, peer support, wellness">
    <title>Safe Space | Your Mental Health Support Community</title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Manrope:wght@400;500;600;700;800&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="assets/css/styles.css">
    <style>
        :root {
            /* Landing page palette aligned to the calm dashboard theme */
            --primary: #39FF14;
            --primary-dark: rgba(57, 255, 20, 0.72);
            --text: rgba(240, 247, 244, 0.96);
            --muted: rgba(240, 247, 244, 0.76);
            --bg: #07110D;
            --shell: #08130F;
            --border: rgba(240, 247, 244, 0.14);
            --card: rgba(16, 27, 21, 0.92);
        }
        * { box-sizing: border-box; }
        body {
            margin: 0;
            font-family: 'Manrope', 'Segoe UI', Tahoma, Geneva, Verdana, sans-serif;
            background:
                radial-gradient(700px 360px at 18% 10%, rgba(57, 255, 20, 0.06), rgba(57, 255, 20, 0.0) 60%),
                radial-gradient(720px 420px at 82% 18%, rgba(240, 247, 244, 0.04), rgba(240, 247, 244, 0.0) 64%),
                linear-gradient(180deg, #0A1912 0%, #07110D 55%, #06100C 100%);
            color: var(--text);
            min-height: 100vh;
        }
        .page-shell {
            width: 100%;
            max-width: none;
            margin: 0;
            /* Offset for fixed header (keeps content from sliding under it) */
            padding: 118px 0 60px;
        }
        header {
            /* Full-width, tall, stable header (reference-like structure) */
            position: fixed;
            top: 0;
            left: 0;
            right: 0;
            width: 100%;
            height: 92px;
            background: var(--shell);
            z-index: 50;
            border-bottom: 1px solid var(--border);
        }

        .header-inner {
            height: 100%;
            max-width: 1200px;
            margin: 0 auto;
            padding: 0 20px;
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 18px;
        }
        .brand {
            display: flex;
            align-items: center;
            gap: 12px;
            font-weight: 700;
            font-size: 20px;
            color: rgba(240, 247, 244, 0.92);
        }
        .brand-icon {
            width: 44px;
            height: 44px;
            border-radius: 14px;
            background: linear-gradient(135deg, rgba(240, 247, 244, 0.16), rgba(57, 255, 20, 0.22));
            display: grid;
            place-items: center;
            box-shadow: 0 16px 34px rgba(0, 0, 0, 0.25);
            border: 1px solid var(--border);
        }
        nav { display: flex; align-items: center; gap: 30px; }
        nav a { color: rgba(240, 247, 244, 0.78); text-decoration: none; font-weight: 600; font-size: 15px; }
        nav a:hover { color: rgba(240, 247, 244, 0.92); }
        .nav-actions { display: flex; align-items: center; gap: 12px; }
        .btn {
            border: 0;
            cursor: pointer;
            border-radius: 14px;
            font-weight: 700;
            font-size: 15px;
            padding: 12px 18px;
            text-decoration: none;
            transition: transform 0.2s ease, box-shadow 0.2s ease, background 0.2s ease;
        }
        .btn-ghost { background: transparent; color: rgba(240, 247, 244, 0.92); }
        .btn-primary {
            background: linear-gradient(135deg, rgba(57, 255, 20, 0.92), rgba(57, 255, 20, 0.74));
            color: #071009;
            box-shadow: 0 16px 34px rgba(0, 0, 0, 0.28);
        }
        /* .btn-ghost defined above */
        .btn:hover { transform: translateY(-2px); }
        .hero {
            padding: 44px 0 30px;
        }
        .hero-inner {
            max-width: 1200px;
            margin: 0 auto;
            padding: 0 20px;
            display: grid;
            gap: 22px;
            text-align: center;
            position: relative;
        }
        /* Subtle pattern (no blur, no fog): adds texture behind headline */
        .hero-inner::before {
            content: '';
            position: absolute;
            inset: -16px;
            border-radius: 26px;
            background:
                repeating-linear-gradient(135deg, rgba(240, 247, 244, 0.06) 0 1px, transparent 1px 12px);
            opacity: 0.20;
            pointer-events: none;
        }
        .hero-inner > * { position: relative; }
        .pill {
            display: inline-flex;
            align-items: center;
            gap: 10px;
            background: rgba(240, 247, 244, 0.06);
            color: rgba(240, 247, 244, 0.92);
            padding: 10px 16px;
            border-radius: 999px;
            font-weight: 700;
            font-size: 14px;
            box-shadow: 0 10px 22px rgba(0, 0, 0, 0.18);
            border: 1px solid var(--border);
        }
        .hero h1 {
            font-size: clamp(36px, 5vw, 62px);
            line-height: 1.08;
            margin: 10px 0;
            letter-spacing: -0.02em;
        }
        .accent { color: var(--primary); }
        .hero p {
            margin: 0 auto;
            max-width: 740px;
            color: var(--muted);
            font-size: 18px;
            line-height: 1.6;
        }
        .hero-actions { display: flex; justify-content: center; gap: 14px; flex-wrap: wrap; margin-top: 10px; }
        .btn-outline {
            border: 1px solid rgba(240, 247, 244, 0.18);
            background: rgba(16, 27, 21, 0.55);
            color: rgba(240, 247, 244, 0.92);
            box-shadow: none;
        }
        .stats {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(160px, 1fr));
            gap: 18px;
            margin: 26px 0 12px;
        }
        .stat {
            background: var(--card);
            border: 1px solid var(--border);
            border-radius: 18px;
            padding: 18px;
            box-shadow: 0 18px 38px rgba(0, 0, 0, 0.18);
            text-align: center;
        }
        .stat strong { display: block; font-size: 28px; color: var(--primary); }
        .stat span { color: rgba(240, 247, 244, 0.74); font-size: 15px; }
        .section-title { text-align: center; margin: 60px 0 14px; }
        .section-title h2 { font-size: 32px; margin: 0 0 8px; }
        .section-title p { color: var(--muted); margin: 0; }
        .features {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(260px, 1fr));
            gap: 18px;
        }
        .feature-card {
            border-radius: 26px;
            padding: 22px;
            color: var(--text);
            min-height: 190px;
            position: relative;
            overflow: hidden;
            box-shadow: 0 24px 50px rgba(0, 0, 0, 0.26);
            border: 1px solid var(--border);
        }
        .feature-card h3 { margin: 0 0 10px; font-size: 20px; }
        .feature-card p { margin: 0; font-size: 15px; line-height: 1.55; }
        .feature-icon {
            width: 56px;
            height: 56px;
            border-radius: 16px;
            background: rgba(240, 247, 244, 0.08);
            display: grid;
            place-items: center;
            margin-bottom: 14px;
        }
        .bg-teal { background: linear-gradient(135deg, rgba(57, 255, 20, 0.16), rgba(7, 17, 13, 0.98)); }
        .bg-purple { background: linear-gradient(135deg, rgba(240, 247, 244, 0.10), rgba(7, 17, 13, 0.98)); }
        .bg-coral { background: linear-gradient(135deg, rgba(57, 255, 20, 0.10), rgba(240, 247, 244, 0.06)); }
        .bg-sky { background: linear-gradient(135deg, rgba(240, 247, 244, 0.08), rgba(8, 19, 15, 0.98)); }
        .bg-lime { background: linear-gradient(135deg, rgba(57, 255, 20, 0.18), rgba(16, 27, 21, 0.98)); color: var(--text); }
        .bg-indigo { background: linear-gradient(135deg, rgba(240, 247, 244, 0.10), rgba(8, 19, 15, 0.98)); }
        .assurance {
            background: var(--card);
            border-radius: 24px;
            padding: 26px;
            width: calc(100% - 40px);
            max-width: 1200px;
            margin: 52px auto 18px;
            box-shadow: 0 18px 40px rgba(0, 0, 0, 0.26);
            text-align: center;
            border: 1px solid var(--border);
        }
        .assurance p { margin: 0 0 10px; color: var(--muted); }

        footer {
            text-align: center;
            color: var(--muted);
            font-size: 14px;
            margin: 18px auto 0;
            max-width: 1200px;
            padding: 0 20px;
        }
        @media (max-width: 768px) {
            header { height: 92px; }
            .page-shell { padding: 118px 0 60px; }
            .header-inner { flex-wrap: wrap; justify-content: center; row-gap: 10px; padding: 10px 16px; }
            nav { width: 100%; justify-content: center; }
            .hero h1 { font-size: 36px; }
            .nav-actions { width: 100%; justify-content: center; }
        }
    </style>
</head>
<body>
    <header>
        <div class="header-inner">
            <a class="brand" href="<?php echo is_logged_in() ? 'dashboard/index.php' : 'index.php'; ?>" style="text-decoration:none;">
                <img src="images/logo.png" alt="Safe Space" style="width: 44px; height: 44px; border-radius: 14px; object-fit: cover; object-position: center;">
                Safe Space
            </a>
            <nav>
                <a href="#features">Features</a>
                <a href="#about">About</a>
                <a href="#faq">FAQ</a>
                <a href="#contact">Contact</a>
            </nav>
            <div class="nav-actions">
                <a class="btn btn-ghost" href="auth/login.php">Sign In</a>
                <a class="btn btn-primary" href="auth/registration.php">Get Started</a>
            </div>
        </div>
    </header>

    <div class="page-shell">

        <main>
            <section class="hero" id="about">
                <div class="hero-inner">
                    <div class="pill">
                        <span aria-hidden="true"><svg class="icon icon--sm" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M12 2l1.8 6.1L20 12l-6.2 3.9L12 22l-1.8-6.1L4 12l6.2-3.9L12 2z"/></svg></span>
                        <span>Your mental wellness matters</span>
                    </div>
                    <h1>A Safe Space for Your <span class="accent">Mental Health</span> Journey</h1>
                    <p>Connect anonymously, share openly, and heal together with a supportive community that understands. You are never alone here.</p>
                    <div class="hero-actions">
                        <a class="btn btn-primary" href="auth/registration.php">Join Safe Space</a>
                        <a class="btn btn-outline" href="auth/login.php">Learn More</a>
                    </div>
                    <div class="stats" id="stories">
                        <div class="stat"><strong>50K+</strong><span>Community Members</span></div>
                        <div class="stat"><strong>24/7</strong><span>Support Available</span></div>
                        <div class="stat"><strong>100+</strong><span>Professional Counselors</span></div>
                        <div class="stat"><strong>98%</strong><span>User Satisfaction</span></div>
                    </div>
                </div>
            </section>

            <!-- Healing Cards Auto-Scroll Component -->
            <?php include 'assets/components/healing-cards-section.php'; ?>

            <!-- User Stories/Testimonials Section -->
            <?php include 'assets/components/stories-section.php'; ?>

            <!-- How It Works Section -->
            <section style="max-width: 1200px; margin: 60px auto 0; padding: 0 20px;">
                <div class="section-title">
                    <h2>How It Works</h2>
                    <p>Getting support is simple — just three easy steps</p>
                </div>
                <div style="display: grid; grid-template-columns: repeat(auto-fit, minmax(260px, 1fr)); gap: 24px; margin-top: 28px;">
                    <div style="text-align: center; padding: 28px 20px; background: var(--bg-card); border: 1px solid var(--border-soft); border-radius: 22px; box-shadow: var(--shadow-md);">
                        <div style="width: 64px; height: 64px; border-radius: 18px; background: linear-gradient(135deg, rgba(57, 255, 20, 0.22), rgba(57, 255, 20, 0.08)); border: 1px solid rgba(57, 255, 20, 0.18); display: grid; place-items: center; margin: 0 auto 16px; color: var(--text-primary);">
                            <svg viewBox="0 0 24 24" width="28" height="28" fill="none" stroke="currentColor" stroke-width="2"><path d="M16 21v-2a4 4 0 0 0-4-4H5a4 4 0 0 0-4 4v2"/><circle cx="8.5" cy="7" r="4"/><line x1="20" y1="8" x2="20" y2="14"/><line x1="23" y1="11" x2="17" y2="11"/></svg>
                        </div>
                        <div style="font-size: 13px; font-weight: 800; color: var(--accent-primary); margin-bottom: 6px;">STEP 1</div>
                        <h3 style="margin: 0 0 8px; font-size: 18px;">Create Your Account</h3>
                        <p style="margin: 0; color: var(--text-secondary); font-size: 14px; line-height: 1.5;">Sign up in seconds. Choose to stay anonymous or use your name — it's your choice.</p>
                    </div>
                    <div style="text-align: center; padding: 28px 20px; background: var(--bg-card); border: 1px solid var(--border-soft); border-radius: 22px; box-shadow: var(--shadow-md);">
                        <div style="width: 64px; height: 64px; border-radius: 18px; background: linear-gradient(135deg, rgba(57, 255, 20, 0.22), rgba(57, 255, 20, 0.08)); border: 1px solid rgba(57, 255, 20, 0.18); display: grid; place-items: center; margin: 0 auto 16px; color: var(--text-primary);">
                            <svg viewBox="0 0 24 24" width="28" height="28" fill="none" stroke="currentColor" stroke-width="2"><path d="M21 15a2 2 0 0 1-2 2H7l-4 4V5a2 2 0 0 1 2-2h14a2 2 0 0 1 2 2z"/></svg>
                        </div>
                        <div style="font-size: 13px; font-weight: 800; color: var(--accent-primary); margin-bottom: 6px;">STEP 2</div>
                        <h3 style="margin: 0 0 8px; font-size: 18px;">Share &amp; Connect</h3>
                        <p style="margin: 0; color: var(--text-secondary); font-size: 14px; line-height: 1.5;">Join forums, write blogs, or talk in community spaces. Find people who understand.</p>
                    </div>
                    <div style="text-align: center; padding: 28px 20px; background: var(--bg-card); border: 1px solid var(--border-soft); border-radius: 22px; box-shadow: var(--shadow-md);">
                        <div style="width: 64px; height: 64px; border-radius: 18px; background: linear-gradient(135deg, rgba(57, 255, 20, 0.22), rgba(57, 255, 20, 0.08)); border: 1px solid rgba(57, 255, 20, 0.18); display: grid; place-items: center; margin: 0 auto 16px; color: var(--text-primary);">
                            <svg viewBox="0 0 24 24" width="28" height="28" fill="none" stroke="currentColor" stroke-width="2"><path d="M22 11.08V12a10 10 0 1 1-5.93-9.14"/><polyline points="22 4 12 14.01 9 11.01"/></svg>
                        </div>
                        <div style="font-size: 13px; font-weight: 800; color: var(--accent-primary); margin-bottom: 6px;">STEP 3</div>
                        <h3 style="margin: 0 0 8px; font-size: 18px;">Heal &amp; Grow</h3>
                        <p style="margin: 0; color: var(--text-secondary); font-size: 14px; line-height: 1.5;">Track your mood, book professional sessions, and watch your progress blossom.</p>
                    </div>
                </div>
            </section>

            <!-- Trust Indicators -->
            <section style="max-width: 1200px; margin: 52px auto 0; padding: 0 20px;">
                <div style="display: grid; grid-template-columns: repeat(auto-fit, minmax(220px, 1fr)); gap: 18px;">
                    <div style="display: flex; align-items: center; gap: 14px; padding: 20px 22px; background: var(--bg-card); border: 1px solid var(--border-soft); border-radius: 18px; box-shadow: var(--shadow-md);">
                        <div style="width: 48px; height: 48px; border-radius: 14px; background: var(--accent-soft); display: grid; place-items: center; flex-shrink: 0; color: var(--accent-primary);">
                            <svg viewBox="0 0 24 24" width="24" height="24" fill="none" stroke="currentColor" stroke-width="2"><path d="M12 22s8-4 8-10V5l-8-3-8 3v7c0 6 8 10 8 10z"/></svg>
                        </div>
                        <div>
                            <div style="font-weight: 800; font-size: 15px; color: var(--text-primary);">100% Safe</div>
                            <div style="font-size: 13px; color: var(--text-muted); margin-top: 2px;">Moderated and secure environment</div>
                        </div>
                    </div>
                    <div style="display: flex; align-items: center; gap: 14px; padding: 20px 22px; background: var(--bg-card); border: 1px solid var(--border-soft); border-radius: 18px; box-shadow: var(--shadow-md);">
                        <div style="width: 48px; height: 48px; border-radius: 14px; background: var(--accent-soft); display: grid; place-items: center; flex-shrink: 0; color: var(--accent-primary);">
                            <svg viewBox="0 0 24 24" width="24" height="24" fill="none" stroke="currentColor" stroke-width="2"><rect x="3" y="11" width="18" height="11" rx="2" ry="2"/><path d="M7 11V7a5 5 0 0 1 10 0v4"/></svg>
                        </div>
                        <div>
                            <div style="font-weight: 800; font-size: 15px; color: var(--text-primary);">Confidential</div>
                            <div style="font-size: 13px; color: var(--text-muted); margin-top: 2px;">Your data stays private, always</div>
                        </div>
                    </div>
                    <div style="display: flex; align-items: center; gap: 14px; padding: 20px 22px; background: var(--bg-card); border: 1px solid var(--border-soft); border-radius: 18px; box-shadow: var(--shadow-md);">
                        <div style="width: 48px; height: 48px; border-radius: 14px; background: var(--accent-soft); display: grid; place-items: center; flex-shrink: 0; color: var(--accent-primary);">
                            <svg viewBox="0 0 24 24" width="24" height="24" fill="none" stroke="currentColor" stroke-width="2"><path d="M22 11.08V12a10 10 0 1 1-5.93-9.14"/><polyline points="22 4 12 14.01 9 11.01"/></svg>
                        </div>
                        <div>
                            <div style="font-weight: 800; font-size: 15px; color: var(--text-primary);">Verified Professionals</div>
                            <div style="font-size: 13px; color: var(--text-muted); margin-top: 2px;">Licensed and background-checked</div>
                        </div>
                    </div>
                </div>
            </section>

            <!-- Testimonials Section -->
            <section style="max-width: 1200px; margin: 60px auto 0; padding: 0 20px;">
                <div class="section-title">
                    <h2>What Our Members Say</h2>
                    <p>Real stories from real people in our community</p>
                </div>
                <div style="display: grid; grid-template-columns: repeat(auto-fit, minmax(300px, 1fr)); gap: 20px; margin-top: 28px;">
                    <div style="background: var(--bg-card); border: 1px solid var(--border-soft); border-radius: 22px; padding: 24px; box-shadow: var(--shadow-md);">
                        <div style="display: flex; gap: 4px; margin-bottom: 12px; color: var(--accent-primary);">
                            <?php for ($i = 0; $i < 5; $i++): ?>
                                <svg viewBox="0 0 24 24" width="16" height="16" fill="currentColor" stroke="none"><polygon points="12 2 15.09 8.26 22 9.27 17 14.14 18.18 21.02 12 17.77 5.82 21.02 7 14.14 2 9.27 8.91 8.26 12 2"/></svg>
                            <?php endfor; ?>
                        </div>
                        <p style="margin: 0 0 14px; color: var(--text-secondary); font-size: 14.5px; line-height: 1.6; font-style: italic;">"Safe Space helped me realize I'm not alone. The anonymous forums gave me confidence to open up about my anxiety for the first time."</p>
                        <div style="display: flex; align-items: center; gap: 10px;">
                            <div style="width: 36px; height: 36px; border-radius: 50%; background: linear-gradient(135deg, rgba(57, 255, 20, 0.95), rgba(57, 255, 20, 0.55)); display: grid; place-items: center; color: var(--bg-page); font-weight: 950; font-size: 14px;">S</div>
                            <div>
                                <div style="font-weight: 800; font-size: 13.5px; color: var(--text-primary);">Sarah M.</div>
                                <div style="font-size: 12px; color: var(--text-muted);">Community Member</div>
                            </div>
                        </div>
                    </div>
                    <div style="background: var(--bg-card); border: 1px solid var(--border-soft); border-radius: 22px; padding: 24px; box-shadow: var(--shadow-md);">
                        <div style="display: flex; gap: 4px; margin-bottom: 12px; color: var(--accent-primary);">
                            <?php for ($i = 0; $i < 5; $i++): ?>
                                <svg viewBox="0 0 24 24" width="16" height="16" fill="currentColor" stroke="none"><polygon points="12 2 15.09 8.26 22 9.27 17 14.14 18.18 21.02 12 17.77 5.82 21.02 7 14.14 2 9.27 8.91 8.26 12 2"/></svg>
                            <?php endfor; ?>
                        </div>
                        <p style="margin: 0 0 14px; color: var(--text-secondary); font-size: 14.5px; line-height: 1.6; font-style: italic;">"The mood tracker transformed how I understand my emotions. Seeing patterns over weeks helped me and my therapist make real progress."</p>
                        <div style="display: flex; align-items: center; gap: 10px;">
                            <div style="width: 36px; height: 36px; border-radius: 50%; background: linear-gradient(135deg, rgba(57, 255, 20, 0.95), rgba(57, 255, 20, 0.55)); display: grid; place-items: center; color: var(--bg-page); font-weight: 950; font-size: 14px;">A</div>
                            <div>
                                <div style="font-weight: 800; font-size: 13.5px; color: var(--text-primary);">Arif K.</div>
                                <div style="font-size: 12px; color: var(--text-muted);">Active Since 2024</div>
                            </div>
                        </div>
                    </div>
                    <div style="background: var(--bg-card); border: 1px solid var(--border-soft); border-radius: 22px; padding: 24px; box-shadow: var(--shadow-md);">
                        <div style="display: flex; gap: 4px; margin-bottom: 12px; color: var(--accent-primary);">
                            <?php for ($i = 0; $i < 5; $i++): ?>
                                <svg viewBox="0 0 24 24" width="16" height="16" fill="currentColor" stroke="none"><polygon points="12 2 15.09 8.26 22 9.27 17 14.14 18.18 21.02 12 17.77 5.82 21.02 7 14.14 2 9.27 8.91 8.26 12 2"/></svg>
                            <?php endfor; ?>
                        </div>
                        <p style="margin: 0 0 14px; color: var(--text-secondary); font-size: 14.5px; line-height: 1.6; font-style: italic;">"As a professional, this platform lets me reach people who might never walk into a clinic. The community trust here is incredible."</p>
                        <div style="display: flex; align-items: center; gap: 10px;">
                            <div style="width: 36px; height: 36px; border-radius: 50%; background: linear-gradient(135deg, rgba(57, 255, 20, 0.95), rgba(57, 255, 20, 0.55)); display: grid; place-items: center; color: var(--bg-page); font-weight: 950; font-size: 14px;">D</div>
                            <div>
                                <div style="font-weight: 800; font-size: 13.5px; color: var(--text-primary);">Dr. Nadia R.</div>
                                <div style="font-size: 12px; color: var(--text-muted);">Licensed Counselor</div>
                            </div>
                        </div>
                    </div>
                </div>
            </section>

            <!-- FAQ Section -->
            <section style="max-width: 800px; margin: 60px auto 0; padding: 0 20px;" id="faq">
                <div class="section-title">
                    <h2>Frequently Asked Questions</h2>
                    <p>Everything you need to know about Safe Space</p>
                </div>
                <div style="margin-top: 24px; display: flex; flex-direction: column; gap: 10px;" id="faqAccordion">
                    <?php
                    $faqs = [
                        ['q' => 'Is Safe Space really free?', 'a' => 'Yes! All community features, forums, blogs, mood tracking, and peer support are completely free. Professional consultation sessions may have optional paid tiers in the future, but core support is always free.'],
                        ['q' => 'Is my information kept private?', 'a' => 'Absolutely. You can use Safe Space anonymously. We never share your personal data with third parties. All conversations and sessions are confidential and encrypted.'],
                        ['q' => 'Who are the professionals on the platform?', 'a' => 'Our professionals include licensed counselors, psychologists, and mental health experts. Each one goes through a verification process before they can offer services on Safe Space.'],
                        ['q' => 'Can I use Safe Space for my child?', 'a' => 'Yes! We have a dedicated Kids Mode with age-appropriate content, games, stories, and mood tracking. Parents can manage their child\'s experience through parental controls.'],
                        ['q' => 'What if I\'m in a crisis?', 'a' => 'If you\'re in immediate danger, please call your local emergency number. Safe Space also provides quick access to crisis hotlines (988 in the US) and emergency resources through our Emergency page.'],
                        ['q' => 'How do communities work?', 'a' => 'Communities are themed groups where members with shared experiences can connect. You can join existing communities or create your own. Each community has its own posts, discussions, and moderation.'],
                    ];
                    foreach ($faqs as $i => $faq):
                    ?>
                        <div style="background: var(--bg-card); border: 1px solid var(--border-soft); border-radius: 14px; overflow: hidden; box-shadow: var(--shadow-sm);">
                            <button type="button" class="faq-toggle" onclick="toggleFaq(this)" style="width: 100%; display: flex; align-items: center; justify-content: space-between; padding: 18px 20px; border: none; background: none; cursor: pointer; text-align: left; gap: 12px;">
                                <span style="font-weight: 800; font-size: 15px; color: var(--text-primary);"><?php echo htmlspecialchars($faq['q']); ?></span>
                                <svg class="faq-chevron" viewBox="0 0 24 24" width="18" height="18" fill="none" stroke="currentColor" stroke-width="2" style="flex-shrink: 0; transition: transform 0.2s ease; color: var(--accent-primary);"><polyline points="6 9 12 15 18 9"/></svg>
                            </button>
                            <div class="faq-answer" style="max-height: 0; overflow: hidden; transition: max-height 0.25s ease;">
                                <div style="padding: 0 20px 18px; color: var(--text-secondary); font-size: 14px; line-height: 1.65;"><?php echo htmlspecialchars($faq['a']); ?></div>
                            </div>
                        </div>
                    <?php endforeach; ?>
                </div>
            </section>

            <!-- Contact Us Section -->
            <section style="max-width: 1200px; margin: 60px auto 0; padding: 0 20px;" id="contact">
                <div style="background: radial-gradient(900px 320px at 20% 10%, rgba(57, 255, 20, 0.12), transparent 60%), linear-gradient(135deg, var(--shell-bg-solid), var(--bg-surface)); border-radius: 26px; padding: 40px 32px; color: var(--text-primary); box-shadow: var(--shadow-lg); border: 1px solid var(--shell-border);">
                    <div style="text-align: center; margin-bottom: 32px;">
                        <h2 style="margin: 0 0 8px; font-size: 28px; color: var(--text-primary);">Get In Touch</h2>
                        <p style="margin: 0; color: var(--text-secondary); font-size: 15px;">We'd love to hear from you. Reach out anytime.</p>
                    </div>
                    <div style="display: grid; grid-template-columns: repeat(auto-fit, minmax(220px, 1fr)); gap: 20px; max-width: 800px; margin: 0 auto;">
                        <div style="display: flex; align-items: center; gap: 14px; padding: 20px; background: rgba(240, 247, 244, 0.06); border: 1px solid rgba(240, 247, 244, 0.12); border-radius: 16px;">
                            <div style="width: 44px; height: 44px; border-radius: 12px; background: var(--accent-soft); display: grid; place-items: center; flex-shrink: 0; color: var(--accent-primary);">
                                <svg viewBox="0 0 24 24" width="20" height="20" fill="none" stroke="currentColor" stroke-width="2"><path d="M4 4h16c1.1 0 2 .9 2 2v12c0 1.1-.9 2-2 2H4c-1.1 0-2-.9-2-2V6c0-1.1.9-2 2-2z"/><polyline points="22,6 12,13 2,6"/></svg>
                            </div>
                            <div>
                                <div style="font-weight: 800; font-size: 13px; color: var(--text-muted);">Email</div>
                                <div style="font-weight: 600; font-size: 14px;">support@safespace.com</div>
                            </div>
                        </div>
                        <div style="display: flex; align-items: center; gap: 14px; padding: 20px; background: rgba(240, 247, 244, 0.06); border: 1px solid rgba(240, 247, 244, 0.12); border-radius: 16px;">
                            <div style="width: 44px; height: 44px; border-radius: 12px; background: var(--accent-soft); display: grid; place-items: center; flex-shrink: 0; color: var(--accent-primary);">
                                <svg viewBox="0 0 24 24" width="20" height="20" fill="none" stroke="currentColor" stroke-width="2"><path d="M22 16.92v3a2 2 0 0 1-2.18 2 19.79 19.79 0 0 1-8.63-3.07 19.5 19.5 0 0 1-6-6 19.79 19.79 0 0 1-3.07-8.67A2 2 0 0 1 4.11 2h3a2 2 0 0 1 2 1.72 12.84 12.84 0 0 0 .7 2.81 2 2 0 0 1-.45 2.11L8.09 9.91a16 16 0 0 0 6 6l1.27-1.27a2 2 0 0 1 2.11-.45 12.84 12.84 0 0 0 2.81.7A2 2 0 0 1 22 16.92z"/></svg>
                            </div>
                            <div>
                                <div style="font-weight: 800; font-size: 13px; color: var(--text-muted);">Phone</div>
                                <div style="font-weight: 600; font-size: 14px;">+880 1234 567890</div>
                            </div>
                        </div>
                        <div style="display: flex; align-items: center; gap: 14px; padding: 20px; background: rgba(240, 247, 244, 0.06); border: 1px solid rgba(240, 247, 244, 0.12); border-radius: 16px;">
                            <div style="width: 44px; height: 44px; border-radius: 12px; background: var(--accent-soft); display: grid; place-items: center; flex-shrink: 0; color: var(--accent-primary);">
                                <svg viewBox="0 0 24 24" width="20" height="20" fill="none" stroke="currentColor" stroke-width="2"><circle cx="12" cy="12" r="10"/><polyline points="12 6 12 12 16 14"/></svg>
                            </div>
                            <div>
                                <div style="font-weight: 800; font-size: 13px; color: var(--text-muted);">Hours</div>
                                <div style="font-weight: 600; font-size: 14px;">Sun — Thu, 9 AM — 5 PM</div>
                            </div>
                        </div>
                    </div>
                </div>
            </section>

            <section class="assurance">
                <h3>Ready when you are</h3>
                <p>Join thousands finding support, hope, and healing. Your privacy is our priority.</p>
                <div class="hero-actions" style="margin-top: 8px;">
                    <a class="btn btn-primary" href="auth/registration.php">Get Started</a>
                    <a class="btn btn-outline" href="auth/login.php">Sign In</a>
                </div>
            </section>
        </main>

        <footer>
            Crisis Helpline: 988 (US) · Available 24/7
        </footer>
    </div>

    <script>
    function toggleFaq(btn) {
        const answer = btn.nextElementSibling;
        const chevron = btn.querySelector('.faq-chevron');
        const isOpen = answer.style.maxHeight && answer.style.maxHeight !== '0px';
        
        // Close all
        document.querySelectorAll('.faq-answer').forEach(a => a.style.maxHeight = '0px');
        document.querySelectorAll('.faq-chevron').forEach(c => c.style.transform = 'rotate(0deg)');
        
        if (!isOpen) {
            answer.style.maxHeight = answer.scrollHeight + 'px';
            chevron.style.transform = 'rotate(180deg)';
        }
    }
    </script>
</body>
</html>
