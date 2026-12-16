<?php
/**
 * Desktop Owner login view (/owner/login).
 *
 * @var callable $e
 * @var callable $url
 * @var callable $asset
 * @var string $csrfToken
 * @var array{type: string, message: string}|null $flash
 */
$e = $e ?? static fn($v): string => htmlspecialchars((string) $v, ENT_QUOTES, 'UTF-8');
$url = $url ?? static fn(string $path = '/'): string => $path;
$asset = $asset ?? static fn(string $path): string => '/' . ltrim($path, '/');
$csrfToken = $csrfToken ?? '';
$flash = $flash ?? null;
$flashMessage = is_array($flash) ? (string) ($flash['message'] ?? '') : '';
$flashIsInfo = is_array($flash) && ($flash['type'] ?? '') === 'info';
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Owner Sign In | AASL Taxi System</title>
    <link rel="stylesheet" href="<?= $e($asset('assets/css/login.css')) ?>">
</head>
<body class="login-page driver">
<div class="page-bg" aria-hidden="true"></div>

<header class="topbar">
    <a class="brand" href="<?= $e($url('/')) ?>">
        <span class="brand-logo">
            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M5 17H3v-5l2-5h14l2 5v5h-2"/><circle cx="7.5" cy="17" r="1.8"/><circle cx="16.5" cy="17" r="1.8"/><path d="M3 12h18M10 4h4"/></svg>
        </span>
        <span>
            <span class="brand-name">AASL Taxi System</span>
            <span class="brand-sub">Vehicle Owner Fleet Portal</span>
        </span>
    </a>
    <div class="topbar-actions">
        <a class="quick-pay-link" href="<?= $e($url('/pay')) ?>">
            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><rect x="2" y="6" width="20" height="12" rx="2"/><circle cx="12" cy="12" r="2.5"/></svg>
            Pay without Login
        </a>
        <a class="back-home" href="<?= $e($url('/')) ?>">
            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M3 11l9-8 9 8"/><path d="M5 10v10h14V10"/></svg>
            Back to Home
        </a>
    </div>
</header>

<main class="login-main">
    <div class="hero">
        <h2>Your fleet,<br>in one place.</h2>
        <p>Monitor your registered vehicles, manage your drivers, and pay revenue licence fees quickly.</p>
    </div>

    <section class="login-card">
        <span class="badge-pill">
            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><circle cx="9" cy="8" r="3.5"/><path d="M2 21c0-3.5 3.2-5.5 7-5.5s7 2 7 5.5"/><circle cx="17" cy="9" r="2.8"/><path d="M18.5 15.2c2 .6 3.5 2.2 3.5 4.8"/></svg>
            Owner Portal
        </span>
        <h1>Welcome back!</h1>
        <p class="lead">Sign in to view your vehicles, drivers, and licence fee payments.</p>

        <form class="login-form" novalidate
              data-endpoint="<?= $e($url('/auth/owner-login')) ?>"
              data-redirect="<?= $e($url('/owner/dashboard')) ?>">
            <input type="hidden" name="_token" value="<?= $e($csrfToken) ?>">

            <div class="field">
                <label for="username">Username / NIC / Mobile Number</label>
                <div class="input-wrap">
                    <svg class="icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><circle cx="12" cy="8" r="4"/><path d="M4 21c0-4 4-6 8-6s8 2 8 6"/></svg>
                    <input id="username" name="username" type="text" autocomplete="username"
                           placeholder="Enter your username or NIC number" required>
                </div>
            </div>

            <div class="field">
                <label for="password">Password</label>
                <div class="input-wrap">
                    <svg class="icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><rect x="5" y="11" width="14" height="10" rx="2"/><path d="M8 11V8a4 4 0 018 0v3"/></svg>
                    <input id="password" name="password" type="password" autocomplete="current-password"
                           placeholder="Enter your password" required>
                    <button type="button" class="toggle-pw" aria-label="Show password">
                        <svg class="eye-off" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M17.9 17.9A10.9 10.9 0 0112 20C5 20 1 12 1 12a18 18 0 015.1-5.9M9.9 4.2A10 10 0 0112 4c7 0 11 8 11 8a18 18 0 01-2.2 3.2M1 1l22 22"/><path d="M14.1 14.1a3 3 0 01-4.2-4.2"/></svg>
                        <svg class="eye-open" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M1 12s4-8 11-8 11 8 11 8-4 8-11 8S1 12 1 12z"/><circle cx="12" cy="12" r="3"/></svg>
                    </button>
                </div>
            </div>

            <div class="row-between">
                <label class="remember"><input type="checkbox" name="remember" value="1" checked> Remember Me</label>
                <a class="forgot" href="<?= $e($url('/forgot-password?role=owner')) ?>">Forgot Password?</a>
            </div>

            <p class="form-msg<?= $flashIsInfo ? ' is-info' : '' ?>" role="alert"><?= $e($flashMessage) ?></p>

            <button type="submit" class="btn-signin">
                Sign in as Owner
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" stroke-linejoin="round"><path d="M5 12h14M13 6l6 6-6 6"/></svg>
            </button>

            <p class="switch-note" style="margin-top:14px;text-align:center;font-size:13px;color:#64748b">
                Are you a driver? <a href="<?= $e($url('/driver/login')) ?>" style="color:#0b2a47;font-weight:600">Sign in to Driver Portal</a>
            </p>
        </form>
    </section>
</main>

<footer class="secure-note">
    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M12 3l8 3v6c0 5-3.5 8-8 9-4.5-1-8-4-8-9V6z"/><path d="M9 12l2 2 4-4"/></svg>
    Secure vehicle owner fleet portal
</footer>

<script src="<?= $e($asset('assets/js/login.js')) ?>"></script>
</body>
</html>
