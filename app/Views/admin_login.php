<?php
/**
 * Administrator login view.
 *
 * @var callable $e
 * @var callable $url
 * @var callable $asset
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
    <title>Administrator Sign In | MeterGo</title>
    <link rel="stylesheet" href="<?= $e($asset('assets/css/login.css')) ?>">
</head>
<body class="login-page admin">
<div class="page-bg" aria-hidden="true"></div>

<header class="topbar">
    <a class="brand" href="<?= $e($url('/')) ?>">
        <span class="brand-logo">
            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M5 17H3v-5l2-5h14l2 5v5h-2"/><circle cx="7.5" cy="17" r="1.8"/><circle cx="16.5" cy="17" r="1.8"/><path d="M3 12h18M10 4h4"/></svg>
        </span>
        <span>
            <span class="brand-name">MeterGo</span>
            <span class="brand-sub">Enterprise Fleet Operations</span>
        </span>
    </a>
    <a class="back-home" href="<?= $e($url('/')) ?>">
        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M3 11l9-8 9 8"/><path d="M5 10v10h14V10"/></svg>
        Back to Home
    </a>
</header>

<main class="login-main">
    <section class="login-card">
        <span class="badge-pill">
            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M12 3l8 3v6c0 5-3.5 8-8 9-4.5-1-8-4-8-9V6z"/></svg>
            Admin Portal
        </span>
        <h1>Administrator sign in</h1>
        <p class="lead">Access your fleet management workspace.</p>

        <form class="login-form" novalidate
              data-endpoint="<?= $e($url('/auth/admin-login')) ?>"
              data-redirect="<?= $e($url('/admin/dashboard')) ?>">
            <input type="hidden" name="_token" value="<?= $e($csrfToken) ?>">

            <div class="field">
                <label for="username">Email / Username</label>
                <div class="input-wrap">
                    <svg class="icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><rect x="3" y="5" width="18" height="14" rx="2"/><path d="M3 7l9 6 9-6"/></svg>
                    <input id="username" name="username" type="text" autocomplete="username"
                           placeholder="admin@metergo.lk" required>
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

            <div class="row-between row-right">
                <a class="forgot" href="<?= $e($url('/forgot-password?role=admin')) ?>">Forgot Password?</a>
            </div>

            <p class="form-msg<?= $flashIsInfo ? ' is-info' : '' ?>" role="alert"><?= $e($flashMessage) ?></p>

            <button type="submit" class="btn-signin">
                Sign in as Admin
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"><path d="M15 3h4a2 2 0 012 2v14a2 2 0 01-2 2h-4M10 17l5-5-5-5M15 12H3"/></svg>
            </button>

            <div class="or-divider">or</div>
            <p class="switch-line">Are you a driver? <a href="<?= $e($url('/driver/login')) ?>">Sign in here</a></p>
        </form>
    </section>
</main>

<footer class="secure-note">
    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M12 3l8 3v6c0 5-3.5 8-8 9-4.5-1-8-4-8-9V6z"/><path d="M9 12l2 2 4-4"/></svg>
    Protected by multi-factor session security
</footer>

<script src="<?= $e($asset('assets/js/login.js')) ?>"></script>
</body>
</html>
