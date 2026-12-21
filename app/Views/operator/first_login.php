<?php
/**
 * Operator First-Login / Post-Reset Credential Setup view (/operator/first-login).
 *
 * @var array<string, mixed> $sessionUser
 * @var string $oldUsername
 * @var string $csrfToken
 * @var string $cspNonce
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
$operatorName = (string) ($sessionUser['name'] ?? 'Staff Member');
$serviceNo = (string) ($sessionUser['service_no'] ?? '');
$usernameVal = $oldUsername !== '' ? $oldUsername : (string) ($sessionUser['username'] ?? '');
$formAction = isset($formAction) && is_string($formAction) && $formAction !== '' ? $formAction : '/operator/first-login';
$portalLabel = isset($portalLabel) && is_string($portalLabel) && $portalLabel !== '' ? $portalLabel : 'Operator Portal';
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>First-Time Account Setup | AASL Taxi System</title>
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
            <span class="brand-name">AASL Taxi System</span>
            <span class="brand-sub"><?= $e($portalLabel) ?> · Credential Setup</span>
        </span>
    </a>
    <div class="topbar-actions">
        <form method="post" action="<?= $e($url('/logout')) ?>" style="margin:0">
            <input type="hidden" name="_token" value="<?= $e($csrfToken) ?>">
            <button type="submit" class="back-home" style="cursor:pointer;font:inherit">Sign Out</button>
        </form>
    </div>
</header>

<main class="login-main">
    <section class="login-card">
        <span class="badge-pill">
            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><rect x="5" y="11" width="14" height="10" rx="2"/><path d="M8 11V8a4 4 0 018 0v3"/></svg>
            Account Security Setup
        </span>
        <h1>Welcome, <?= $e($operatorName) ?>!</h1>
        <p class="lead">Set your personal username and a new password before accessing the <?= $e($portalLabel) ?>.</p>

        <form class="first-login-form" method="post" action="<?= $e($url($formAction)) ?>">
            <input type="hidden" name="_token" value="<?= $e($csrfToken) ?>">

            <div class="field">
                <label for="new_username">
                    Username
                    <?php if ($serviceNo !== ''): ?>
                        <span style="font-weight:500;color:#64748b">(Service No: <?= $e($serviceNo) ?>)</span>
                    <?php endif; ?>
                </label>
                <div class="input-wrap">
                    <svg class="icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><circle cx="12" cy="8" r="4"/><path d="M4 21c0-4 4-6 8-6s8 2 8 6"/></svg>
                    <input id="new_username" name="new_username" type="text" autocomplete="username"
                           value="<?= $e($usernameVal) ?>" minlength="4" maxlength="50"
                           pattern="[A-Za-z0-9._-]{4,50}" placeholder="Choose your username" required>
                </div>
                <small style="display:block;margin-top:4px;font-size:11px;color:#64748b">You can keep your Service Number or choose a custom username (4–50 letters, numbers, ., _, -).</small>
            </div>

            <div class="field">
                <label for="new_password">New Password</label>
                <div class="input-wrap">
                    <svg class="icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><rect x="5" y="11" width="14" height="10" rx="2"/><path d="M8 11V8a4 4 0 018 0v3"/></svg>
                    <input id="new_password" name="new_password" type="password" autocomplete="new-password"
                           minlength="8" maxlength="72" placeholder="At least 8 characters (not your Service No)" required>
                    <button type="button" class="toggle-pw" data-pw-for="new_password" aria-label="Show password">
                        <svg class="eye-off" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M17.9 17.9A10.9 10.9 0 0112 20C5 20 1 12 1 12a18 18 0 015.1-5.9M9.9 4.2A10 10 0 0112 4c7 0 11 8 11 8a18 18 0 01-2.2 3.2M1 1l22 22"/><path d="M14.1 14.1a3 3 0 01-4.2-4.2"/></svg>
                        <svg class="eye-open" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M1 12s4-8 11-8 11 8 11 8-4 8-11 8S1 12 1 12z"/><circle cx="12" cy="12" r="3"/></svg>
                    </button>
                </div>
            </div>

            <div class="field">
                <label for="confirm_password">Confirm New Password</label>
                <div class="input-wrap">
                    <svg class="icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><rect x="5" y="11" width="14" height="10" rx="2"/><path d="M8 11V8a4 4 0 018 0v3"/></svg>
                    <input id="confirm_password" name="confirm_password" type="password" autocomplete="new-password"
                           minlength="8" maxlength="72" placeholder="Re-enter your new password" required>
                    <button type="button" class="toggle-pw" data-pw-for="confirm_password" aria-label="Show password">
                        <svg class="eye-off" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M17.9 17.9A10.9 10.9 0 0112 20C5 20 1 12 1 12a18 18 0 015.1-5.9M9.9 4.2A10 10 0 0112 4c7 0 11 8 11 8a18 18 0 01-2.2 3.2M1 1l22 22"/><path d="M14.1 14.1a3 3 0 01-4.2-4.2"/></svg>
                        <svg class="eye-open" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M1 12s4-8 11-8 11 8 11 8-4 8-11 8S1 12 1 12z"/><circle cx="12" cy="12" r="3"/></svg>
                    </button>
                </div>
            </div>

            <p class="form-msg<?= $flashIsInfo ? ' is-info' : '' ?>" role="alert"><?= $e($flashMessage) ?></p>

            <button type="submit" class="btn-signin">
                Save &amp; Continue
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" stroke-linejoin="round"><path d="M5 12h14M13 6l6 6-6 6"/></svg>
            </button>
        </form>
    </section>
</main>

<footer class="secure-note">
    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M12 3l8 3v6c0 5-3.5 8-8 9-4.5-1-8-4-8-9V6z"/><path d="M9 12l2 2 4-4"/></svg>
    Required security setup for new and reset <?= $e(strtolower($portalLabel)) ?> accounts
</footer>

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
})();
</script>
</body>
</html>
