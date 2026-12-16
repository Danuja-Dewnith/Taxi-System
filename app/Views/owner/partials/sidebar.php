<?php
/**
 * Shared Owner Sidebar partial (matches Operator workspace design).
 *
 * Expected variables:
 *   @var string $activeNav   One of: dashboard, payments, trips, profile
 *   @var string $quickPayUrl Pre-filled /pay?nic=... link
 *   @var string $csrfToken   CSRF token for POST /logout
 *   @var callable $e
 *   @var callable $url
 */
$e = $e ?? static fn($v): string => htmlspecialchars((string) $v, ENT_QUOTES, 'UTF-8');
$url = $url ?? static fn(string $path = '/'): string => $path;
$activeNav = $activeNav ?? 'dashboard';
$quickPayUrl = $quickPayUrl ?? '/pay';
$csrfToken = $csrfToken ?? '';

$sidebarIcons = [
    'dash'  => '<rect x="3" y="3" width="7" height="9" rx="1"/><rect x="14" y="3" width="7" height="5" rx="1"/><rect x="14" y="12" width="7" height="9" rx="1"/><rect x="3" y="16" width="7" height="5" rx="1"/>',
    'car'   => '<path d="M5 16l1.5-5a2 2 0 0 1 1.9-1.4h7.2a2 2 0 0 1 1.9 1.4L19 16M3 16h18v3H3zM7 19v1.5M17 19v1.5"/>',
    'bill'  => '<path d="M6 3h12v18l-3-2-3 2-3-2-3 2z"/><path d="M9 8h6M9 12h6"/>',
    'card'  => '<rect x="2" y="6" width="20" height="12" rx="2"/><circle cx="12" cy="12" r="2.5"/>',
    'route' => '<circle cx="6" cy="19" r="2"/><circle cx="18" cy="5" r="2"/><path d="M8 19h7a3 3 0 0 0 0-6H9a3 3 0 0 1 0-6h7"/>',
    'user'  => '<circle cx="12" cy="8" r="4"/><path d="M4 21a8 8 0 0 1 16 0"/>',
    'out'   => '<path d="M9 21H5a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h4M16 17l5-5-5-5M21 12H9"/>',
];

$sidebarIcon = static function (string $name) use ($sidebarIcons): string {
    return '<svg class="ic" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">'
        . ($sidebarIcons[$name] ?? '')
        . '</svg>';
};

// [label, icon, href, key] — Vehicles & Drivers are shown directly on the Dashboard
$sidebarNav = [
    ['Dashboard',       'dash',  '/owner/dashboard', 'dashboard'],
    ['Payment History', 'bill',  '/owner/payments',  'payments'],
    ['Make Payment',    'card',  $quickPayUrl,       'pay'],
    ['Turn History',    'route', '/owner/trips',     'trips'],
];
?>
<aside class="sidebar" id="sidebar" aria-label="Owner navigation">
    <a class="brand" href="<?= $e($url('/owner/dashboard')) ?>">
        <span class="brand-logo"><?= $sidebarIcon('car') ?></span>
        <div><strong>AASL Taxi Go</strong><small>Owner Portal</small></div>
    </a>

    <nav class="nav">
        <?php foreach ($sidebarNav as [$label, $ic, $href, $key]): ?>
            <a href="<?= $e($url($href)) ?>" class="nav-item<?= $key === $activeNav ? ' active' : '' ?>">
                <?= $sidebarIcon($ic) ?><span><?= $e($label) ?></span>
            </a>
        <?php endforeach; ?>
    </nav>

    <div class="nav nav-bottom">
        <a href="<?= $e($url('/owner/profile')) ?>" class="nav-item<?= $activeNav === 'profile' ? ' active' : '' ?>">
            <?= $sidebarIcon('user') ?><span>My Profile</span>
        </a>
        <form method="post" action="<?= $e($url('/logout')) ?>">
            <input type="hidden" name="_token" value="<?= $e($csrfToken) ?>">
            <button type="submit" class="nav-item nav-btn"><?= $sidebarIcon('out') ?><span>Logout</span></button>
        </form>
    </div>
</aside>
