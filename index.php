<?php
session_start();

if (isset($_SESSION['user_id'])) {
    header("Location: dashboard.php");
    exit;
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <title>HackMatch - Build Winning Hackathon Teams</title>
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <link href="https://fonts.googleapis.com/css2?family=Space+Grotesk:wght@500;600;700&family=Plus+Jakarta+Sans:wght@400;500;600;700&display=swap" rel="stylesheet">
    <style>
        :root {
            --bg: #081321;
            --surface: #0f2135;
            --surface-soft: #152d48;
            --line: #2b4c73;
            --text: #f2f7ff;
            --muted: #b7c9df;
            --primary: #1ea896;
            --primary-dark: #137f72;
            --accent: #ffb703;
            --radius: 16px;
        }
        * { box-sizing: border-box; }
        body {
            margin: 0;
            color: var(--text);
            font-family: "Plus Jakarta Sans", "Segoe UI", sans-serif;
            background:
                radial-gradient(circle at 10% 0%, rgba(30, 168, 150, 0.24), transparent 36%),
                radial-gradient(circle at 100% 18%, rgba(255, 183, 3, 0.24), transparent 34%),
                linear-gradient(160deg, #05101b 0%, #0a1d31 56%, #0f2b47 100%);
        }
        .container { max-width: 1180px; margin: 0 auto; padding: 0 18px; }
        .nav {
            position: sticky; top: 0; z-index: 9; backdrop-filter: blur(8px);
            background: rgba(5, 16, 38, 0.72); border-bottom: 1px solid rgba(153, 183, 241, 0.2);
        }
        .nav-inner { min-height: 76px; display: flex; align-items: center; justify-content: space-between; gap: 12px; }
        .brand { font-family: "Space Grotesk", sans-serif; font-size: 27px; font-weight: 700; text-decoration: none; color: #fff; letter-spacing: 0.2px; }
        .brand span { color: var(--accent); }
        .links { display: flex; gap: 10px; flex-wrap: wrap; }
        .btn {
            text-decoration: none; border-radius: 10px; border: 1px solid #3e638a; color: #e7f2ff;
            background: rgba(22, 46, 74, 0.78); padding: 10px 15px; font-size: 14px; font-weight: 600; transition: .2s ease;
            display: inline-block;
        }
        .btn:hover { transform: translateY(-2px); }
        .btn-primary { background: linear-gradient(135deg, #20b8a4, var(--primary)); border-color: var(--primary); color: #fff; }
        .hero { padding: 34px 0 12px; display: grid; grid-template-columns: 1.1fr 0.9fr; gap: 16px; }
        .panel { background: linear-gradient(140deg, #112844 0%, #102238 100%); border: 1px solid var(--line); border-radius: var(--radius); padding: 24px; box-shadow: 0 16px 36px rgba(4, 12, 27, 0.4); }
        .chip { display: inline-block; background: rgba(255, 183, 3, 0.16); border: 1px solid rgba(255, 183, 3, 0.55); color: #ffe7a6; padding: 6px 12px; border-radius: 999px; font-size: 12px; font-weight: 700; margin-bottom: 12px; }
        h1 { margin: 0; font-family: "Space Grotesk", sans-serif; font-size: clamp(36px, 5vw, 54px); line-height: 1.05; letter-spacing: -0.7px; }
        .muted { color: var(--muted); }
        .hero-cta { margin-top: 16px; display: flex; gap: 10px; flex-wrap: wrap; }
        .stats { display: grid; grid-template-columns: repeat(2, minmax(0,1fr)); gap: 10px; }
        .stat { background: linear-gradient(145deg, #10253c 0%, #14304d 100%); border: 1px solid #345978; border-radius: 13px; padding: 16px; }
        .stat b { font-size: 32px; font-family: "Space Grotesk", sans-serif; display: block; margin-bottom: 2px; color: #eaf8ff; }
        .section { margin-top: 18px; background: var(--surface); border: 1px solid var(--line); border-radius: var(--radius); padding: 22px; }
        h2 { margin: 0 0 14px; font-family: "Space Grotesk", sans-serif; font-size: 32px; letter-spacing: -0.3px; }
        .grid3 { display: grid; grid-template-columns: repeat(3, minmax(0,1fr)); gap: 12px; }
        .grid2 { display: grid; grid-template-columns: repeat(2, minmax(0,1fr)); gap: 12px; }
        .card { background: linear-gradient(150deg, #122a45 0%, #0e223a 100%); border: 1px solid #315678; border-radius: 14px; padding: 16px; }
        .step { width: 30px; height: 30px; border-radius: 999px; display: inline-flex; align-items: center; justify-content: center; background: rgba(30, 168, 150, 0.32); color: #c5fff4; font-weight: 800; margin-bottom: 9px; }
        .price { font-size: 34px; font-family: "Space Grotesk", sans-serif; margin: 6px 0 8px; }
        .price small { font-size: 12px; color: var(--muted); }
        .list { margin: 0 0 14px; padding-left: 18px; color: #d1ddf5; }
        .list li { margin-bottom: 6px; }
        .cta-strip { margin-top: 16px; border: 1px solid #2da596; border-radius: 14px; background: linear-gradient(120deg, #0f8174 0%, #22b29f 100%); padding: 16px; display: flex; justify-content: space-between; align-items: center; gap: 10px; flex-wrap: wrap; }
        .footer { text-align: center; color: #b6c6e6; margin: 28px 0; font-size: 14px; }
        .small { font-size: 14px; }
        @media (max-width: 920px) {
            .hero, .grid3, .grid2 { grid-template-columns: 1fr; }
            .links { gap: 8px; }
            .links .btn { padding: 8px 11px; font-size: 13px; }
        }
    </style>`r`n
</head>
<body>
<header class="nav">
    <div class="container nav-inner">
        <a href="index.php" class="brand">Hack<span>Match</span></a>
        <div class="links">
            <a class="btn" href="#about">About</a>
            <a class="btn" href="#features">Features</a>
            <a class="btn" href="#how">How It Works</a>
            <a class="btn" href="#pricing">Pricing</a>
            <a class="btn" href="#faq">FAQ</a>
            <a class="btn" href="login.php">Sign In</a>
            <a class="btn btn-primary" href="register.php">Get Started</a>
        </div>
    </div>
</header>

<main class="container">
    <section class="hero">
        <div class="panel">
            <div class="chip">India-first hackathon collaboration platform</div>
            <h1>Find your dream team and ship faster.</h1>
            <p class="muted">HackMatch is a full platform for participants and organizers. Participants discover teammates by skills, build teams, receive invites, and join hackathons. Organizers can post hackathons, manage entries, and grow participation.</p>
            <div class="hero-cta">
                <a class="btn btn-primary" href="register.php">Create Free Account</a>
                <a class="btn" href="hackathons.php">Explore Hackathons</a>
            </div>
        </div>
        <div class="stats">
            <div class="stat"><b>3,500+</b><span class="muted">Active participants</span></div>
            <div class="stat"><b>420+</b><span class="muted">Hackathons listed</span></div>
            <div class="stat"><b>12,000+</b><span class="muted">Team matches made</span></div>
            <div class="stat"><b>93%</b><span class="muted">Invite response rate</span></div>
        </div>
    </section>

    <section id="about" class="section">
        <h2>What Is HackMatch?</h2>
        <div class="grid2">
            <article class="card">
                <h3>For Participants</h3>
                <ul class="list small">
                    <li>Create a strong profile with bio and skills</li>
                    <li>Discover teammates using skill filters</li>
                    <li>Create teams and send invites</li>
                    <li>Track invites and accepted teams on dashboard</li>
                </ul>
            </article>
            <article class="card">
                <h3>For Organizers</h3>
                <ul class="list small">
                    <li>Post new hackathons with details and fees</li>
                    <li>Manage participant discovery ecosystem</li>
                    <li>Drive registrations and quality teams</li>
                    <li>Use admin views for platform oversight</li>
                </ul>
            </article>
        </div>
    </section>

    <section id="features" class="section">
        <h2>Platform Features</h2>
        <div class="grid3">
            <article class="card"><h3>Smart Team Discovery</h3><p class="muted">Filter by skill, search by profile, and invite directly into open teams.</p></article>
            <article class="card"><h3>Team Management</h3><p class="muted">Create multiple teams, control member limits, and manage pending/accepted states.</p></article>
            <article class="card"><h3>Hackathon Listings</h3><p class="muted">Browse hackathons with status, dates, organizers, and entry fee information.</p></article>
            <article class="card"><h3>Secure Authentication</h3><p class="muted">CSRF protection, login attempt limits, and secure password hashing.</p></article>
            <article class="card"><h3>Profile + Skills</h3><p class="muted">Showcase your tech stack and bio to attract relevant teammates.</p></article>
            <article class="card"><h3>Role-Based Experience</h3><p class="muted">Separate flows for users, organizers, and admins to keep actions focused.</p></article>
        </div>
    </section>

    <section id="how" class="section">
        <h2>How It Works</h2>
        <div class="grid3">
            <article class="card"><div class="step">1</div><h3>Sign Up</h3><p class="muted">Register as participant or organizer and complete your profile.</p></article>
            <article class="card"><div class="step">2</div><h3>Connect</h3><p class="muted">Find teammates through filters and send team invites instantly.</p></article>
            <article class="card"><div class="step">3</div><h3>Build & Compete</h3><p class="muted">Join hackathons, collaborate, and submit better projects with balanced teams.</p></article>
        </div>
    </section>

    <section id="pricing" class="section">
        <h2>Pricing</h2>
        <div class="grid3">
            <article class="card">
                <h3>Free</h3>
                <div class="price">INR 0 <small>/ forever</small></div>
                <ul class="list"><li>Basic profile and matching</li><li>Join public hackathons</li><li>Community support</li></ul>
                <a class="btn" href="register.php">Start Free</a>
            </article>
            <article class="card">
                <h3>Pro Monthly</h3>
                <div class="price">INR 99 <small>/ month</small></div>
                <ul class="list"><li>Priority teammate visibility</li><li>Unlimited team invites</li><li>Advanced filters</li></ul>
                <a class="btn btn-primary" href="register.php">Choose Pro</a>
            </article>
            <article class="card">
                <h3>Pro Annual</h3>
                <div class="price">INR 799 <small>/ year</small></div>
                <ul class="list"><li>All Pro Monthly features</li><li>Best value plan</li><li>Early feature access</li></ul>
                <a class="btn" href="register.php">Choose Annual</a>
            </article>
        </div>
        <div class="cta-strip">
            <div>
                <strong>Ready to build your next winning team?</strong>
                <div class="small">Join HackMatch today and start discovering collaborators in minutes.</div>
            </div>
            <a class="btn" style="background:#fff;color:#0e44aa;border-color:#fff;" href="register.php">Create Account</a>
        </div>
    </section>

    <section id="faq" class="section">
        <h2>FAQ</h2>
        <div class="grid2">
            <article class="card"><h3>Is HackMatch only for coders?</h3><p class="muted">No. Designers, analysts, product thinkers, and marketers can all join and find teams.</p></article>
            <article class="card"><h3>Can organizers post events?</h3><p class="muted">Yes. Organizer accounts can post and manage hackathon listings directly.</p></article>
            <article class="card"><h3>How are invites handled?</h3><p class="muted">Invites appear on the dashboard where users can accept or reject with one click.</p></article>
            <article class="card"><h3>Is there a free plan?</h3><p class="muted">Yes. Free plan is available with core matching and participation features.</p></article>
        </div>
    </section>
</main>

<div class="footer">&copy; 2026 HackMatch. Built for builders, organizers, and winners.</div>
</body>
</html>



