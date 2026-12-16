<?php
/**
 * Mobile owner profile (/owner/profile).
 *
 * @var callable $e
 * @var callable $url
 * @var string $csrfToken
 * @var array<string, mixed> $sessionUser
 * @var array<string, mixed>|null $owner
 * @var string $quickPayUrl
 * @var array{total: int, active: int, inactive: int, suspended: int} $vehicleStats
 * @var array{total: int, active: int, inactive: int} $driverStats
 */

use App\Services\MobileUi as UI;

$title = 'My Profile';
$barIcon = 'user';
$active = 'profile';

$fullName = (string) ($owner['name'] ?? $sessionUser['name'] ?? 'Owner');
$ownerId = (int) ($owner['owner_id'] ?? $sessionUser['owner_id'] ?? 0);
$username = (string) ($sessionUser['username'] ?? '');
$phone = (string) ($owner['contact'] ?? $sessionUser['phone'] ?? '');
$phone2 = (string) ($owner['contact2'] ?? '');
$nic = (string) ($owner['nic_number'] ?? $sessionUser['nic'] ?? '');
$address = trim((string) ($owner['address'] ?? ''));
$quickPayUrl = $quickPayUrl ?? ($nic !== '' ? '/pay?nic=' . rawurlencode($nic) : '/pay');

$rawStatus = strtolower(trim((string) ($owner['status'] ?? 'active')));
$statusLabel = $rawStatus === 'suspended' ? 'Suspended' : ($rawStatus === 'inactive' ? 'Inactive' : 'Active');
$statusCls = $rawStatus === 'suspended' ? 'danger' : ($rawStatus === 'inactive' ? 'muted' : 'success');
$barAction = '<span class="tag ' . $statusCls . '">' . $e($statusLabel) . '</span>';

require __DIR__ . '/partials/top.php';
?>
<section class="panel who">
    <span class="avatar dark big"><?= $e(UI::initials($fullName)) ?></span>
    <div>
        <h3><?= $e($fullName) ?></h3>
        <span class="mono"><?= $e($phone !== '' ? $phone : '—') ?></span><br>
        <small><?= $e($nic !== '' ? 'NIC: ' . $nic . ' · ' : '') ?><?= $ownerId > 0 ? 'Owner #' . $ownerId : 'Vehicle Owner' ?></small>
    </div>
</section>

<section class="panel">
    <div class="meta-grid" style="margin-top:0;padding-top:0;border-top:0">
        <div>
            <span>Username</span>
            <b class="mono"><?= $e($username !== '' ? $username : '—') ?></b>
        </div>
        <div>
            <span>Account Status</span>
            <b><?= $e($statusLabel) ?></b>
        </div>
        <div>
            <span>Fleet Size</span>
            <b><?= (int) $vehicleStats['total'] ?> vehicles · <?= (int) $driverStats['total'] ?> drivers</b>
        </div>
        <div>
            <span>Secondary Contact</span>
            <b class="mono"><?= $e($phone2 !== '' ? $phone2 : '—') ?></b>
        </div>
        <div style="grid-column:span 2">
            <span>Registered Address</span>
            <b><?= $e($address !== '' ? $address : '—') ?></b>
        </div>
    </div>
</section>

<h4>PORTAL SHORTCUTS</h4>
<nav class="list">
    <a class="row-link" href="<?= $e($url('/owner/dashboard')) ?>"><?= UI::icon('home') ?><span class="grow">Dashboard &amp; Fleet</span><?= UI::icon('chevron') ?></a>
    <a class="row-link" href="<?= $e($url('/owner/payments')) ?>"><?= UI::icon('file') ?><span class="grow">Payment History</span><?= UI::icon('chevron') ?></a>
    <a class="row-link" href="<?= $e($url('/owner/trips')) ?>"><?= UI::icon('route') ?><span class="grow">Turn History</span><?= UI::icon('chevron') ?></a>
    <a class="row-link" href="<?= $e($url($quickPayUrl)) ?>"><?= UI::icon('card') ?><span class="grow">Make Licence Payment</span><?= UI::icon('chevron') ?></a>
</nav>

<h4>PREFERENCES</h4>
<nav class="list">
    <label class="row-link" for="notify">
        <?= UI::icon('bell') ?><span class="grow">Notifications</span>
        <input type="checkbox" id="notify" data-pref="owner_notify" checked>
    </label>
</nav>

<form method="post" action="<?= $e($url('/logout')) ?>">
    <input type="hidden" name="_token" value="<?= $e($csrfToken ?? '') ?>">
    <button class="btn danger block" type="submit"><?= UI::icon('logout') ?> Logout</button>
</form>
<?php require __DIR__ . '/partials/bottom.php'; ?>
