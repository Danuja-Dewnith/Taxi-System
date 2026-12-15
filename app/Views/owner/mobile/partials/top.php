<?php
/**
 * Shared mobile owner shell (document head, app bar and slide-out menu).
 * Set before including: $title, $subtitle, $barIcon, $barAction (HTML), $active, $mode ('home'|'page').
 *
 * @var callable $e
 * @var callable $url
 * @var callable $asset
 * @var string $csrfToken
 * @var array{type: string, message: string}|null $flash
 * @var array<string, mixed> $sessionUser
 * @var array<string, mixed>|null $owner
 * @var string $quickPayUrl
 */
use App\Services\MobileUi as UI;

$mode = $mode ?? 'page';
$active = $active ?? '';
$barAction = $barAction ?? '';
$subtitle = $subtitle ?? '';
$flash = $flash ?? null;
$ownerName = (string) ($owner['name'] ?? $sessionUser['name'] ?? 'Owner');
$ownerId = (int) ($owner['owner_id'] ?? $sessionUser['owner_id'] ?? 0);
$ownerNic = (string) ($owner['nic_number'] ?? $sessionUser['nic'] ?? '');
$quickPayUrl = $quickPayUrl ?? ('/pay' . ($ownerNic !== '' ? '?nic=' . rawurlencode($ownerNic) : ''));
$initials = UI::initials($ownerName);
$menu = [
    'dashboard' => ['/owner/dashboard', 'home', 'Dashboard'],
    'payments'  => ['/owner/payments',  'file', 'Payment History'],
    'pay'       => [$quickPayUrl,       'card', 'Make Payment'],
    'trips'     => ['/owner/trips',     'route', 'Turn History'],
    'profile'   => ['/owner/profile',   'user', 'My Profile'],
];
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
    <meta name="theme-color" content="#ffffff">
    <title><?= $e($title) ?> | AASL Taxi Go Owner</title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@400;500;600;700;800&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="<?= $e($asset('assets/css/mobile-driver.css')) ?>">
</head>
<body class="drv" data-page="<?= $e($active) ?>">

<header class="appbar">
    <button type="button" class="icon-btn" data-menu aria-label="Open menu" aria-expanded="false"><?= UI::icon('menu') ?></button>

    <?php if ($mode === 'home'): ?>
        <a class="brand" href="<?= $e($url('/owner/dashboard')) ?>">
            <span class="bar-ico"><?= UI::icon('car') ?></span>
            <span class="bar-txt"><b>AASL Taxi Go</b><small>Owner Portal</small></span>
        </a>
        <div class="bar-right">
            <a class="avatar" href="<?= $e($url('/owner/profile')) ?>" aria-label="My profile"><?= $e($initials) ?></a>
        </div>
    <?php else: ?>
        <div class="page-title">
            <?php if (!empty($barIcon)): ?><span class="bar-ico"><?= UI::icon($barIcon) ?></span><?php endif; ?>
            <span class="bar-txt"><b><?= $e($title) ?></b><?php if ($subtitle !== ''): ?><small><?= $e($subtitle) ?></small><?php endif; ?></span>
        </div>
        <div class="bar-right"><?= $barAction ?></div>
    <?php endif; ?>
</header>

<div class="backdrop" data-backdrop hidden></div>
<aside class="drawer" data-drawer aria-hidden="true">
    <div class="drawer-head">
        <span class="avatar dark"><?= $e($initials) ?></span>
        <div><b><?= $e($ownerName) ?></b><small><?= $ownerId > 0 ? 'Owner #' . $ownerId : 'Vehicle Owner' ?></small></div>
        <button type="button" class="icon-btn" data-menu-close aria-label="Close menu"><?= UI::icon('close') ?></button>
    </div>
    <nav>
        <?php foreach ($menu as $key => [$href, $icon, $label]): ?>
            <a class="<?= $key === $active ? 'on' : '' ?>" href="<?= $e($url($href)) ?>"><?= UI::icon($icon) ?><span><?= $e($label) ?></span></a>
        <?php endforeach; ?>
    </nav>
    <form method="post" action="<?= $e($url('/logout')) ?>">
        <input type="hidden" name="_token" value="<?= $e($csrfToken ?? '') ?>">
        <button class="btn danger" type="submit"><?= UI::icon('logout') ?> Logout</button>
    </form>
</aside>

<main class="body">
<?php if (is_array($flash) && !empty($flash['message'])): ?>
    <?php
    $fType = (string) ($flash['type'] ?? 'info');
    $fCls = $fType === 'error' ? 'is-error' : ($fType === 'success' ? 'is-success' : 'is-info');
    ?>
    <div class="flash-bar <?= $fCls ?>" role="status"><?= $e($flash['message']) ?></div>
<?php endif; ?>
