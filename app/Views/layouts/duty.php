<?php
/**
 * Duty Manager layout shell.
 *
 * Expected variables (provided by DutyManagerController):
 *   @var string $content
 *   @var string $pageTitle
 *   @var string $crumb
 *   @var string $activeNav     'approvals' | 'reports'
 *   @var int    $waitingBadge
 *   @var array<string, mixed>|null $user
 *   @var array{type: string, message: string}|null $flash
 *   @var string $csrfToken
 *   @var string $cspNonce
 *   @var callable $e
 *   @var callable $url
 *   @var callable $asset
 */

$e            = $e ?? static fn($v): string => htmlspecialchars((string) $v, ENT_QUOTES, 'UTF-8');
$url          = $url ?? static fn(string $path = '/'): string => $path;
$asset        = $asset ?? static fn(string $path): string => '/' . ltrim($path, '/');
$content      = (string) ($content ?? '');
$pageTitle    = trim((string) ($pageTitle ?? 'Duty Manager')) ?: 'Duty Manager';
$crumb        = trim((string) ($crumb ?? 'Duty Manager'));
$activeNav    = (string) ($activeNav ?? 'approvals');
$waitingBadge = max(0, (int) ($waitingBadge ?? 0));
$csrfToken    = (string) ($csrfToken ?? '');
$cspNonce     = (string) ($cspNonce ?? '');
$flash        = is_array($flash ?? null) ? $flash : null;

$userData    = is_array($user ?? null) ? $user : (is_array($authUser ?? null) ? $authUser : []);
$displayName = trim((string) ($userData['name'] ?? ''));
if ($displayName === '') {
    $displayName = trim((string) ($userData['username'] ?? '')) ?: 'Duty Manager';
}
$accessLevel = strtoupper(trim((string) ($userData['access_level'] ?? 'DUTY_MANAGER'))) ?: 'DUTY_MANAGER';

$initials = '';
foreach (preg_split('/\s+/', $displayName) ?: [] as $part) {
    $len = function_exists('mb_strlen') ? mb_strlen($initials) : strlen($initials);
    if ($part !== '' && $len < 2) {
        $initials .= function_exists('mb_substr')
            ? mb_strtoupper(mb_substr($part, 0, 1))
            : strtoupper(substr($part, 0, 1));
    }
}
if ($initials === '') {
    $initials = 'DM';
}

$icons = [
    'brand'     => '<path d="M3 21h18M5 21V9l7-5 7 5v12M9 21v-6h6v6"/>',
    'approvals' => '<path d="M9 12l2 2 4-4"/><path d="M12 3l8 3v6c0 5-3.5 8-8 9-4.5-1-8-4-8-9V6z"/>',
    'reports'   => '<path d="M4 20V10M10 20V4M16 20v-7M22 20H2"/>',
    'logout'    => '<path d="M9 21H5a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h4M16 17l5-5-5-5M21 12H9"/>',
    'menu'      => '<path d="M4 7h16M4 12h16M4 17h16"/>',
];

$icon = static function (string $name) use ($icons): string {
    return '<svg class="ic" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">'
        . ($icons[$name] ?? '')
        . '</svg>';
};

$primaryNav = [
    ['Approvals',     'approvals', '/duty/approvals', 'approvals', $waitingBadge],
    ['Sales Reports', 'reports',   '/duty/reports',   'reports',   0],
];

$flashMessage = is_array($flash) ? trim((string) ($flash['message'] ?? '')) : '';
$flashType    = is_array($flash) ? strtolower((string) ($flash['type'] ?? 'info')) : 'info';
$flashClass   = match ($flashType) {
    'success' => 'is-success',
    'error'   => 'is-error',
    default   => 'is-info',
};
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title><?= $e($pageTitle) ?> — AASL Taxi Go</title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@400;500;600;700;800&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="<?= $e($asset('assets/css/operator.css')) ?>">
    <link rel="stylesheet" href="<?= $e($asset('assets/css/duty.css')) ?>">
</head>
<body class="duty-body">
<div class="shell duty-shell">

    <aside class="sidebar duty-sidebar" id="dutySidebar" aria-label="Duty Manager navigation">
        <a class="brand" href="<?= $e($url('/duty/approvals')) ?>">
            <span class="brand-logo"><?= $icon('brand') ?></span>
            <div>
                <strong>AASL Taxi Go</strong>
                <small>Duty Manager</small>
            </div>
        </a>

        <nav class="nav" aria-label="Primary navigation">
            <?php foreach ($primaryNav as [$label, $ic, $href, $key, $badge]): ?>
                <a href="<?= $e($url($href)) ?>"
                   class="nav-item<?= $key === $activeNav ? ' active' : '' ?>"
                   <?= $key === $activeNav ? 'aria-current="page"' : '' ?>>
                    <?= $icon($ic) ?>
                    <span><?= $e($label) ?></span>
                    <?php if ($badge > 0): ?>
                        <em class="badge" aria-label="<?= $badge ?> waiting"><?= $badge ?></em>
                    <?php endif; ?>
                </a>
            <?php endforeach; ?>
        </nav>

        <div class="nav nav-bottom">
            <form method="post" action="<?= $e($url('/logout')) ?>">
                <input type="hidden" name="_token" value="<?= $e($csrfToken) ?>">
                <button type="submit" class="nav-item nav-btn">
                    <?= $icon('logout') ?>
                    <span>Logout</span>
                </button>
            </form>
        </div>
    </aside>

    <div class="sidebar-backdrop" id="dutySidebarBackdrop" hidden></div>

    <div class="main duty-main">
        <header class="topbar duty-topbar">
            <button type="button"
                    class="menu-btn"
                    id="dutyMenuBtn"
                    aria-label="Toggle navigation menu"
                    aria-expanded="false"
                    aria-controls="dutySidebar">
                <?= $icon('menu') ?>
            </button>

            <div class="topbar-title">
                <h1 class="page-title"><?= $e($pageTitle) ?></h1>
                <?php if ($crumb !== ''): ?>
                    <span class="topbar-crumb"><?= $e($crumb) ?></span>
                <?php endif; ?>
            </div>

            <div class="top-actions">
                <div class="user-chip">
                    <span class="avatar" aria-hidden="true"><?= $e($initials) ?></span>
                    <div>
                        <strong><?= $e($displayName) ?></strong>
                        <small><?= $e($accessLevel) ?></small>
                    </div>
                </div>
            </div>
        </header>

        <main class="content duty-content">
            <?php if ($flashMessage !== ''): ?>
                <div class="flash-bar <?= $flashClass ?>" role="<?= $flashType === 'error' ? 'alert' : 'status' ?>">
                    <?= $e($flashMessage) ?>
                </div>
            <?php endif; ?>

            <?= $content ?>
        </main>
    </div>
</div>

<script nonce="<?= $e($cspNonce) ?>">
(function () {
    'use strict';
    var btn = document.getElementById('dutyMenuBtn');
    var sidebar = document.getElementById('dutySidebar');
    var backdrop = document.getElementById('dutySidebarBackdrop');
    if (!btn || !sidebar) return;

    function setOpen(open) {
        sidebar.classList.toggle('open', open);
        btn.setAttribute('aria-expanded', open ? 'true' : 'false');
        if (backdrop) backdrop.hidden = !open;
    }

    btn.addEventListener('click', function (ev) {
        ev.stopPropagation();
        setOpen(!sidebar.classList.contains('open'));
    });

    if (backdrop) {
        backdrop.addEventListener('click', function () {
            setOpen(false);
        });
    }

    document.addEventListener('click', function (ev) {
        if (sidebar.classList.contains('open') && !sidebar.contains(ev.target) && !btn.contains(ev.target)) {
            setOpen(false);
        }
    });

    document.addEventListener('keydown', function (ev) {
        if (ev.key === 'Escape' && sidebar.classList.contains('open')) {
            setOpen(false);
            btn.focus();
        }
    });
})();
</script>
</body>
</html>
