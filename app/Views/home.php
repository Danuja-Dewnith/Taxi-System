<?php
/**
 * AASL Taxi Go Front / Home page.
 *
 * @var callable $e
 * @var callable $url
 * @var callable $asset
 * @var array<string, mixed>|null $authUser
 */
$e = $e ?? static fn($v): string => htmlspecialchars((string) $v, ENT_QUOTES, 'UTF-8');
$url = $url ?? static fn(string $path = '/'): string => $path;
$asset = $asset ?? static fn(string $path): string => '/' . ltrim($path, '/');
$csrfToken = $csrfToken ?? '';
$authUser = $authUser ?? null;
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>AASL Taxi Go | Vehicle Revenue Licence Portal</title>
    <link rel="stylesheet" href="<?= $e($asset('assets/css/home.css')) ?>">
</head>
<body class="home-page">
<div class="page-bg" aria-hidden="true"></div>

<header class="site-header">
    <div class="container header-inner">
        <a class="brand" href="<?= $e($url('/')) ?>">
            <span class="brand-logo">
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M5 17H3v-5l2-5h14l2 5v5h-2"/><circle cx="7.5" cy="17" r="1.8"/><circle cx="16.5" cy="17" r="1.8"/><path d="M3 12h18M10 4h4"/></svg>
            </span>
            <span>
                <span class="brand-name">AASL Taxi Go</span>
                <span class="brand-sub">Vehicle Revenue Licence Portal</span>
            </span>
        </a>

        <nav class="header-nav" aria-label="Primary navigation">
            <a class="nav-link" href="<?= $e($url('/pay')) ?>">Driver Payment</a>
            <a class="nav-link" href="<?= $e($url('/bookings')) ?>">Bookings</a>
            <?php if (is_array($authUser)): ?>
                <?php
                $userRole = (string) ($authUser['role'] ?? '');
                $dashUrl = $userRole === 'admin'
                    ? '/admin/dashboard'
                    : ($userRole === 'operator'
                        ? '/operator/dashboard'
                        : ($userRole === 'owner' ? '/owner/dashboard' : '/driver/dashboard'));
                ?>
                <a class="user-pill" href="<?= $e($url($dashUrl)) ?>">
                    <?= $e(($authUser['name'] ?? 'User') . ' (' . ucfirst((string) ($authUser['role'] ?? '')) . ')') ?>
                </a>
                <form method="POST" action="<?= $e($url('/logout')) ?>" class="logout-form">
                    <input type="hidden" name="_token" value="<?= $e($csrfToken) ?>">
                    <button type="submit" class="nav-link nav-btn">Sign Out</button>
                </form>
            <?php else: ?>
                <a class="nav-link" href="<?= $e($url('/driver/login')) ?>">Driver Login</a>
                <a class="nav-link" href="<?= $e($url('/owner/login')) ?>">Owner Login</a>
                <a class="nav-link" href="<?= $e($url('/admin/login')) ?>">Admin Login</a>
            <?php endif; ?>
            <a class="btn btn-yellow btn-nav" href="<?= $e($url('/pay')) ?>">
                Pay Now
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" stroke-linejoin="round"><path d="M5 12h14M13 6l6 6-6 6"/></svg>
            </a>
        </nav>
    </div>
</header>

<main class="home-main">
    <section class="hero">
        <div class="container hero-inner">
            <span class="hero-pill">
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M12 3l8 3v6c0 5-3.5 8-8 9-4.5-1-8-4-8-9V6z"/><path d="M9 12l2 2 4-4"/></svg>
                Quick NIC Payment · No Login Required
            </span>
            <h1>Pay your vehicle revenue licence in minutes.</h1>
            <p class="hero-lead">
                Drivers can verify with a Sri Lankan NIC number, select monthly fleet periods,
                and download an instant payment receipt — without needing to sign in.
            </p>
            <div class="hero-actions">
                <a class="btn btn-yellow btn-lg" href="<?= $e($url('/pay')) ?>">
                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"><rect x="2" y="6" width="20" height="12" rx="2"/><circle cx="12" cy="12" r="2.5"/></svg>
                    Pay Licence Fee Now
                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" stroke-linejoin="round"><path d="M5 12h14M13 6l6 6-6 6"/></svg>
                </a>
                <a class="btn btn-outline btn-lg" href="<?= $e($url('/driver/login')) ?>">
                    Driver Sign In
                </a>
            </div>
        </div>
    </section>

    <section class="portals">
        <div class="container">
            <div class="portal-grid">
                <article class="portal-card is-featured">
                    <div class="portal-top">
                        <span class="portal-ico ico-yellow">
                            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><rect x="2" y="6" width="20" height="12" rx="2"/><circle cx="12" cy="12" r="2.5"/></svg>
                        </span>
                        <span class="portal-tag tag-yellow">No Login Required</span>
                    </div>
                    <h2>Quick Driver Payment</h2>
                    <p>Enter your 9-digit or 12-digit NIC to verify your vehicle, select unpaid or upcoming months, and settle dues immediately.</p>
                    <a class="btn btn-yellow btn-block" href="<?= $e($url('/pay')) ?>">
                        Go to Payment Page
                        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" stroke-linejoin="round"><path d="M5 12h14M13 6l6 6-6 6"/></svg>
                    </a>
                </article>

                <article class="portal-card">
                    <div class="portal-top">
                        <span class="portal-ico ico-blue">
                            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M5 17H3v-5l2-5h14l2 5v5h-2"/><circle cx="7.5" cy="17" r="1.8"/><circle cx="16.5" cy="17" r="1.8"/></svg>
                        </span>
                        <span class="portal-tag tag-blue">Driver Portal</span>
                    </div>
                    <h2>Driver Sign In</h2>
                    <p>Sign in with your username or mobile number to access your driver profile, licence status, and full payment history.</p>
                    <a class="btn btn-outline btn-block" href="<?= $e($url('/driver/login')) ?>">
                        Sign in as Driver
                        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" stroke-linejoin="round"><path d="M5 12h14M13 6l6 6-6 6"/></svg>
                    </a>
                </article>

                <article class="portal-card">
                    <div class="portal-top">
                        <span class="portal-ico ico-blue">
                            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><circle cx="9" cy="8" r="3.5"/><path d="M2 21c0-3.5 3.2-5.5 7-5.5s7 2 7 5.5"/><circle cx="17" cy="9" r="2.8"/><path d="M18.5 15.2c2 .6 3.5 2.2 3.5 4.8"/></svg>
                        </span>
                        <span class="portal-tag tag-blue">Owner Portal</span>
                    </div>
                    <h2>Owner Sign In</h2>
                    <p>Sign in with your username or NIC to view your vehicles, check your drivers, and pay fleet licence fees.</p>
                    <a class="btn btn-outline btn-block" href="<?= $e($url('/owner/login')) ?>">
                        Sign in as Owner
                        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" stroke-linejoin="round"><path d="M5 12h14M13 6l6 6-6 6"/></svg>
                    </a>
                </article>

                <article class="portal-card">
                    <div class="portal-top">
                        <span class="portal-ico ico-navy">
                            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M12 3l8 3v6c0 5-3.5 8-8 9-4.5-1-8-4-8-9V6z"/></svg>
                        </span>
                        <span class="portal-tag tag-navy">Admin Portal</span>
                    </div>
                    <h2>Administrator Sign In</h2>
                    <p>Access enterprise fleet operations, verify driver compliance, track collections, and manage fleet records.</p>
                    <a class="btn btn-navy btn-block" href="<?= $e($url('/admin/login')) ?>">
                        Sign in as Admin
                        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"><path d="M15 3h4a2 2 0 012 2v14a2 2 0 01-2 2h-4M10 17l5-5-5-5M15 12H3"/></svg>
                    </a>
                </article>
            </div>
        </div>
    </section>

    <section class="steps-band">
        <div class="container">
            <div class="steps-card">
                <div class="steps-head">
                    <div>
                        <span class="eyebrow">How Direct Payment Works</span>
                        <h3>Complete your fee payment in 4 simple steps</h3>
                    </div>
                    <a class="text-link" href="<?= $e($url('/pay')) ?>">Start now &rarr;</a>
                </div>
                <ol class="steps-list">
                    <li>
                        <span class="step-num">1</span>
                        <div>
                            <strong>Verify NIC</strong>
                            <span>Look up your driver profile and active vehicle using your NIC number.</span>
                        </div>
                    </li>
                    <li>
                        <span class="step-num">2</span>
                        <div>
                            <strong>Choose Period</strong>
                            <span>Select one or multiple unpaid or upcoming months across years.</span>
                        </div>
                    </li>
                    <li>
                        <span class="step-num">3</span>
                        <div>
                            <strong>Review Summary</strong>
                            <span>Confirm fleet fees, any late charges, and total payable amount.</span>
                        </div>
                    </li>
                    <li>
                        <span class="step-num">4</span>
                        <div>
                            <strong>Pay &amp; Receipt</strong>
                            <span>Complete payment securely and print or save your PDF receipt.</span>
                        </div>
                    </li>
                </ol>
            </div>
        </div>
    </section>
</main>

<footer class="site-footer">
    <div class="container footer-inner">
        <span class="footer-note">
            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M12 3l8 3v6c0 5-3.5 8-8 9-4.5-1-8-4-8-9V6z"/><path d="M9 12l2 2 4-4"/></svg>
            AASL Taxi Go · Secure vehicle revenue licence payment portal
        </span>
        <div class="footer-links">
            <a href="<?= $e($url('/pay')) ?>">Quick Pay</a>
            <a href="<?= $e($url('/driver/login')) ?>">Driver Portal</a>
            <a href="<?= $e($url('/owner/login')) ?>">Owner Portal</a>
            <a href="<?= $e($url('/admin/login')) ?>">Admin Portal</a>
            <a href="<?= $e($url('/bookings')) ?>">Taxi Bookings</a>
        </div>
    </div>
</footer>
</body>
</html>
