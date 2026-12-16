<?php
/**
 * Mobile driver login view (served on /driver/login for phones).
 *
 * @var callable $e
 * @var callable $url
 * @var callable $asset
 * @var string $csrfToken
 * @var array{type: string, message: string}|null $flash
 */
$flash = $flash ?? null;
$flashMessage = is_array($flash) ? (string) ($flash['message'] ?? '') : '';
$flashIsInfo = is_array($flash) && ($flash['type'] ?? '') === 'info';
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
    <meta name="theme-color" content="#ffd400">
    <title>Driver Sign In | AASL Taxi Go</title>
    <link rel="stylesheet" href="<?= $e($asset('assets/css/mobile-login.css')) ?>">
</head>
<body class="m-login">
<div class="m-bg" aria-hidden="true"></div>

<main class="m-wrap">
    <a class="m-quickpay" href="<?= $e($url('/pay')) ?>">
        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><rect x="2" y="6" width="20" height="12" rx="2"/><circle cx="12" cy="12" r="2.5"/></svg>
        Pay without Login
    </a>

    <section class="m-hero">
        <a class="m-brand" href="<?= $e($url('/')) ?>">
            <span class="m-logo">
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M5 17H3v-5l2-5h14l2 5v5h-2"/><circle cx="7.5" cy="17" r="1.8"/><circle cx="16.5" cy="17" r="1.8"/><path d="M3 12h18M10 4h4"/></svg>
            </span>
            <span class="m-brand-txt"><b>AASL Taxi Go</b><small>Vehicle Revenue Licence Portal</small></span>
        </a>
        <h1>Your journey,<br>made simpler.</h1>
        <p>Manage your vehicle revenue licence payments quickly and securely.</p>
    </section>

    <form class="login-form m-card" novalidate
          data-endpoint="<?= $e($url('/auth/driver-login')) ?>"
          data-redirect="<?= $e($url('/driver/dashboard')) ?>">
        <input type="hidden" name="_token" value="<?= $e($csrfToken ?? '') ?>">

        <span class="m-pill">Driver Portal</span>
        <h2>Welcome back!</h2>
        <p class="m-lead">Sign in to continue.</p>

        <label for="username">Username / Mobile Number</label>
        <input class="m-input" id="username" name="username" type="text" autocomplete="username"
               autocapitalize="none" placeholder="NIC, driver ID or mobile number" required>

        <label for="password">Password</label>
        <div class="m-pw">
            <input class="m-input" id="password" name="password" type="password"
                   autocomplete="current-password" placeholder="Enter your password" required>
            <button type="button" class="toggle-pw" aria-label="Show password">
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M1 12s4-8 11-8 11 8 11 8-4 8-11 8S1 12 1 12z"/><circle cx="12" cy="12" r="3"/></svg>
            </button>
        </div>

        <div class="m-row">
            <label class="m-check"><input type="checkbox" name="remember" value="1" checked> Remember Me</label>
            <a href="<?= $e($url('/forgot-password?role=driver')) ?>">Forgot Password?</a>
        </div>

        <p class="form-msg<?= $flashIsInfo ? ' is-info' : '' ?>" role="alert"><?= $e($flashMessage) ?></p>

        <button type="submit" class="btn-signin">Sign in as Driver &rarr;</button>

        <a class="m-pay" href="<?= $e($url('/pay')) ?>">
            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><rect x="2" y="6" width="20" height="12" rx="2"/><circle cx="12" cy="12" r="2.5"/></svg>
            Pay Licence Fee without Login
        </a>
        <p class="m-switch">Are you a vehicle owner? <a href="<?= $e($url('/owner/login')) ?>">Owner sign in</a> · <a href="<?= $e($url('/admin/login')) ?>">Admin</a></p>
    </form>

    <footer class="m-foot">Secure vehicle licence payment portal</footer>
</main>

<script src="<?= $e($asset('assets/js/login.js')) ?>"></script>
</body>
</html>
