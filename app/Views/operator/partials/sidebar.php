<?php
/**
 * Shared Operator Sidebar partial.
 *
 * Expected variables (all have safe defaults):
 *   @var string $activeNav  One of: dashboard, pax, driver, owner, vehicle, sale, bills, reports, notifications, help, profile
 *   @var int    $unread     Unread notifications badge count
 *   @var string $csrfToken  CSRF token for POST /logout
 *   @var callable $e
 *   @var callable $url
 */
$e = $e ?? static fn($v): string => htmlspecialchars((string) $v, ENT_QUOTES, 'UTF-8');
$url = $url ?? static fn(string $path = '/'): string => $path;
$activeNav = $activeNav ?? 'dashboard';
$unread = (int) ($unread ?? 0);
$csrfToken = $csrfToken ?? '';

$sidebarIcons = [
    'dash'  => '<rect x="3" y="3" width="7" height="9" rx="1"/><rect x="14" y="3" width="7" height="5" rx="1"/><rect x="14" y="12" width="7" height="9" rx="1"/><rect x="3" y="16" width="7" height="5" rx="1"/>',
    'bill'  => '<path d="M6 3h12v18l-3-2-3 2-3-2-3 2z"/><path d="M9 8h6M9 12h6"/>',
    'reg'   => '<rect x="5" y="3" width="14" height="18" rx="2"/><path d="M9 8h6M9 12h6M9 16h3"/>',
    'owner' => '<path d="M16 21v-2a4 4 0 0 0-4-4H6a4 4 0 0 0-4 4v2"/><circle cx="9" cy="7" r="4"/><path d="M22 21v-2a4 4 0 0 0-3-3.87M16 3.13a4 4 0 0 1 0 7.75"/>',
    'car'   => '<path d="M5 16l1.5-5a2 2 0 0 1 1.9-1.4h7.2a2 2 0 0 1 1.9 1.4L19 16M3 16h18v3H3zM7 19v1.5M17 19v1.5"/>',
    'sale'  => '<path d="M3 21h18M5 21V9l7-5 7 5v12M9 21v-6h6v6"/>',
    'hist'  => '<path d="M3 12a9 9 0 1 0 3-6.7L3 8"/><path d="M3 3v5h5M12 7v5l3 2"/>',
    'chart' => '<path d="M4 20V10M10 20V4M16 20v-7M22 20H2"/>',
    'bell'  => '<path d="M6 16V11a6 6 0 0 1 12 0v5l2 2H4zM10 21h4"/>',
    'help'  => '<circle cx="12" cy="12" r="9"/><path d="M9.5 9a2.5 2.5 0 1 1 3.5 2.3c-.7.4-1 1-1 1.7M12 17h.01"/>',
    'user'  => '<circle cx="12" cy="8" r="4"/><path d="M4 21a8 8 0 0 1 16 0"/>',
    'out'   => '<path d="M9 21H5a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h4M16 17l5-5-5-5M21 12H9"/>',
];

$sidebarIcon = static function (string $name) use ($sidebarIcons): string {
    return '<svg class="ic" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">'
        . ($sidebarIcons[$name] ?? '')
        . '</svg>';
};

// [label, icon, href, key]
$sidebarNav = [
<<<<<<< Updated upstream
    ['Dashboard',          'dash',  '/operator/dashboard',     'dashboard'],
    ['Issue Bill to PAX',  'bill',  '/operator/pax-bill',      'pax'],
=======
    ['Dashboard',            'dash',  '/operator/dashboard',      'dashboard'],
    ['Issue Bill to PAX',    'bill',  '/operator/pax-bill',       'pax'],
    ['Payment',              'card',  '/operator/manual-payment', 'manual_payment'],
    ['Vehicle Registration', 'reg',   '/operator/vehicle-reg',    'vehicle_reg'],
>>>>>>> Stashed changes
    ['Drivers',            'reg',   '/operator/drivers',       'driver'],
    ['Owners',             'owner', '/operator/owners',        'owner'],
    ['Vehicles',           'car',   '/operator/vehicles',      'vehicle'],
    ['Sale End',           'sale',  '/operator/sale-end',      'sale'],
    ['Bill History',       'hist',  '/operator/bills',         'bills'],
    ['Reports',            'chart', '/operator/reports',       'reports'],
    ['Notifications',      'bell',  '/operator/notifications', 'notifications'],
];
?>
<aside class="sidebar" id="sidebar" aria-label="Operator navigation">
    <a class="brand" href="<?= $e($url('/operator/dashboard')) ?>">
        <span class="brand-logo"><?= $sidebarIcon('sale') ?></span>
        <div><strong>MeterGo</strong><small>ASA Operations</small></div>
    </a>

    <nav class="nav">
        <?php foreach ($sidebarNav as [$label, $ic, $href, $key]): ?>
            <a href="<?= $e($url($href)) ?>" class="nav-item<?= $key === $activeNav ? ' active' : '' ?>">
                <?= $sidebarIcon($ic) ?><span><?= $e($label) ?></span>
                <?php if ($key === 'notifications' && $unread > 0): ?><em class="badge"><?= $unread ?></em><?php endif; ?>
            </a>
        <?php endforeach; ?>
    </nav>

    <div class="nav nav-bottom">
        <a href="<?= $e($url('/operator/help')) ?>" class="nav-item<?= $activeNav === 'help' ? ' active' : '' ?>">
            <?= $sidebarIcon('help') ?><span>Help &amp; Support</span>
        </a>
        <a href="<?= $e($url('/operator/profile')) ?>" class="nav-item<?= $activeNav === 'profile' ? ' active' : '' ?>">
            <?= $sidebarIcon('user') ?><span>My Profile</span>
        </a>
        <form method="post" action="<?= $e($url('/logout')) ?>">
            <input type="hidden" name="_token" value="<?= $e($csrfToken) ?>">
            <button type="submit" class="nav-item nav-btn"><?= $sidebarIcon('out') ?><span>Logout</span></button>
        </form>
    </div>
</aside>
