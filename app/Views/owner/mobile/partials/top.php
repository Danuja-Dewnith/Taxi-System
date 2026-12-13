<?php
/**
 * Shared mobile owner shell (document head, app bar and slide-out menu).
 * Set before including: $title, $subtitle, $barIcon, $barAction (HTML), $active, $mode ('home'|'page').
 *
 * @var callable $e
 * @var callable $url
 * @var callable $asset
 * @var string $csrfToken
 * @var array<string, mixed> $sessionUser
 * @var array<string, mixed>|null $owner
 */
use App\Services\MobileUi as UI;

$mode = $mode ?? 'page';
$active = $active ?? '';
$barAction = $barAction ?? '';
$subtitle = $subtitle ?? '';
$ownerName = (string) ($owner['name'] ?? $sessionUser['name'] ?? 'Owner');
$ownerId = (int) ($owner['owner_id'] ?? $sessionUser['owner_id'] ?? 0);
$initials = UI::initials($ownerName);
$menu = [
    'dashboard' => ['/owner/dashboard', 'home', 'Dashboard'],
    'vehicles' => ['/owner/vehicles', 'car', 'My Vehicles'],
    'drivers' => ['/owner/drivers', 'users', 'My Drivers'],
    'payments' => ['/owner/payments', 'file', 'Payments'],
    'profile' => ['/owner/profile', 'user', 'My Profile'],
    'pay' => ['/pay', 'card', 'Pay Licence Fee'],
];
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
    <meta name="theme-color" content="#ffffff">
    <title><?= $e($title) ?> | MeterGo Owner</title>
    <link rel="stylesheet" href="<?= $e($asset('assets/css/mobile-driver.css')) ?>">
</head>
<body class="drv" data-page="<?= $e($active) ?>">

<header class="appbar">
    <button type="button" class="icon-btn" data-menu aria-label="Open menu" aria-expanded="false"><?= UI::icon('menu') ?></button>

    <?php if ($mode === 'home'): ?>
        <a class="brand" href="<?= $e($url('/owner/dashboard')) ?>">
            <span class="bar-ico"><?= UI::icon('car') ?></span>
            <span class="bar-txt"><b>MeterGo</b><small>Owner Portal</small></span>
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
        <div><b><?= $e($ownerName) ?></b><small><?= $ownerId > 0 ? 'Owner #' . $ownerId : 'Owner' ?></small></div>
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
