<?php
/**
 * Mobile Driver First-Login Credential Setup view (served on /driver/first-login for phones).
 *
 * @var array<string, mixed> $sessionUser
 * @var string $oldUsername
 * @var string $csrfToken
 * @var array{type: string, message: string}|null $flash
 * @var callable $e
 * @var callable $url
 * @var callable $asset
 */
$e = $e ?? static fn($v): string => htmlspecialchars((string) $v, ENT_QUOTES, 'UTF-8');
$url = $url ?? static fn(string $path = '/'): string => $path;
$asset = $asset ?? static fn(string $path): string => '/' . ltrim($path, '/');
$csrfToken = $csrfToken ?? '';
$flash = $flash ?? null;
$flashMessage = is_array($flash) ? (string) ($flash['message'] ?? '') : '';
$flashIsInfo = is_array($flash) && ($flash['type'] ?? '') === 'info';
$driverName = (string) ($sessionUser['name'] ?? 'Driver');
$currentNic = (string) ($sessionUser['nic'] ?? $sessionUser['username'] ?? '');
$usernameVal = $oldUsername !== '' ? $oldUsername : (string) ($sessionUser['username'] ?? '');
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
    <meta name="theme-color" content="#ffd400">
    <title>First-Time Account Setup | AASL Taxi Go</title>
    <link rel="stylesheet" href="<?= $e($asset('assets/css/mobile-login.css')) ?>">
</head>
<body class="m-login">
<div class="m-bg" aria-hidden="true"></div>

<main class="m-wrap">
    <form method="post" action="<?= $e($url('/logout')) ?>" style="margin:0">
        <input type="hidden" name="_token" value="<?= $e($csrfToken) ?>">
        <button type="submit" class="m-quickpay" style="border:0;cursor:pointer;font-family:inherit">Sign Out</button>
    </form>

    <section class="m-hero">
        <a class="m-brand" href="<?= $e($url('/')) ?>">
            <span class="m-logo">
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M5 17H3v-5l2-5h14l2 5v5h-2"/><circle cx="7.5" cy="17" r="1.8"/><circle cx="16.5" cy="17" r="1.8"/><path d="M3 12h18M10 4h4"/></svg>
            </span>
            <span class="m-brand-txt"><b>AASL Taxi Go</b><small>Driver Account Setup</small></span>
        </a>
        <h1>Secure your account,<br><?= $e($driverName) ?>.</h1>
        <p>Change your default NIC password and choose your preferred username.</p>
    </section>

    <form class="first-login-form m-card" method="post" action="<?= $e($url('/driver/first-login')) ?>">
        <input type="hidden" name="_token" value="<?= $e($csrfToken) ?>">

        <span class="m-pill">First Sign-In Setup</span>
        <h2>Update Credentials</h2>
        <p class="m-lead">NIC: <?= $e($currentNic) ?></p>

        <label for="new_username">Username</label>
        <input class="m-input" id="new_username" name="new_username" type="text" autocomplete="username"
               autocapitalize="none" value="<?= $e($usernameVal) ?>" minlength="4" maxlength="50"
               pattern="[A-Za-z0-9._-]{4,50}" placeholder="Choose your username" required>
        <small style="display:block;margin-top:4px;font-size:11.5px;color:#64748b">Keep your ID or pick a custom username (4–50 chars, not your NIC). You can still sign in with your NIC.</small>

        <label for="new_password">New Password</label>
        <div class="m-pw">
            <input class="m-input" id="new_password" name="new_password" type="password"
                   autocomplete="new-password" minlength="8" maxlength="128"
                   placeholder="Min 8 characters (not your NIC)" required>
            <button type="button" class="toggle-pw" data-pw-for="new_password" aria-label="Show password">
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M1 12s4-8 11-8 11 8 11 8-4 8-11 8S1 12 1 12z"/><circle cx="12" cy="12" r="3"/></svg>
            </button>
        </div>

        <label for="confirm_password">Confirm New Password</label>
        <div class="m-pw">
            <input class="m-input" id="confirm_password" name="confirm_password" type="password"
                   autocomplete="new-password" minlength="8" maxlength="128"
                   placeholder="Re-enter your new password" required>
            <button type="button" class="toggle-pw" data-pw-for="confirm_password" aria-label="Show password">
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M1 12s4-8 11-8 11 8 11 8-4 8-11 8S1 12 1 12z"/><circle cx="12" cy="12" r="3"/></svg>
            </button>
        </div>

        <p class="form-msg<?= $flashIsInfo ? ' is-info' : '' ?>" role="alert"><?= $e($flashMessage) ?></p>

        <button type="submit" class="btn-signin">Save &amp; Continue &rarr;</button>
    </form>

    <footer class="m-foot">One-time security setup for new driver accounts</footer>
</main>

<script nonce="<?= $e($cspNonce ?? '') ?>">
(function () {
    document.querySelectorAll('[data-pw-for]').forEach(function (btn) {
        btn.addEventListener('click', function () {
            var input = document.getElementById(btn.getAttribute('data-pw-for'));
            if (!input) return;
            var showing = input.type === 'text';
            input.type = showing ? 'password' : 'text';
            btn.classList.toggle('showing', !showing);
            btn.setAttribute('aria-label', showing ? 'Show password' : 'Hide password');
        });
    });
    var form = document.querySelector('.first-login-form');
    if (form) {
        form.addEventListener('submit', function () {
            try {
                var u = document.getElementById('new_username');
                if (u && u.value.trim()) localStorage.setItem('metergo_driver_user', u.value.trim());
            } catch (e) {}
        });
    }
})();
</script>
</body>
</html>
