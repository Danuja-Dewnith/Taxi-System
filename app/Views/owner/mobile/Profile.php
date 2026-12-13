<?php
/**
 * Mobile owner profile (/owner/profile).
 *
 * @var callable $e
 * @var callable $url
 * @var string $csrfToken
 * @var array<string, mixed> $sessionUser
 * @var array<string, mixed>|null $owner
 * @var array{total: int, active: int, inactive: int, suspended: int} $vehicleStats
 * @var array{total: int, active: int, inactive: int} $driverStats
 */

use App\Services\MobileUi as UI;

$title = 'My Profile';
$barIcon = 'user';
$active = 'profile';
$barAction = '<span class="tag success">Verified Owner</span>';

$fullName = (string) ($owner['name'] ?? $sessionUser['name'] ?? 'Owner');
$ownerId = (int) ($owner['owner_id'] ?? $sessionUser['owner_id'] ?? 0);
$username = (string) ($sessionUser['username'] ?? '');
$phone = (string) ($owner['contact'] ?? $sessionUser['phone'] ?? '');
$phone2 = (string) ($owner['contact2'] ?? '');
$nic = (string) ($owner['nic_number'] ?? $sessionUser['nic'] ?? '');
$address = trim(((string) ($owner['address1'] ?? '')) . ', ' . ((string) ($owner['address2'] ?? '')), ', ');

require __DIR__ . '/partials/top.php';
?>
<section class="panel who">
    <span class="avatar dark big"><?= $e(UI::initials($fullName)) ?></span>
    <div>
        <h3><?= $e($fullName) ?></h3>
        <span class="mono"><?= $e($phone !== '' ? $phone : '—') ?></span><br>
        <small><?= $e($nic !== '' ? 'NIC: ' . $nic . ' · ' : '') ?>Owner #<?= $ownerId ?></small>
    </div>
</section>

<section class="panel">
    <div class="meta-grid" style="margin-top:0;padding-top:0;border-top:0">
        <div>
            <span>Username</span>
            <b class="mono"><?= $e($username !== '' ? $username : '—') ?></b>
        </div>
        <div>
            <span>Fleet Size</span>
            <b><?= (int) $vehicleStats['total'] ?> vehicles · <?= (int) $driverStats['total'] ?> drivers</b>
        </div>
        <?php if ($phone2 !== ''): ?>
            <div>
                <span>Secondary Phone</span>
                <b class="mono"><?= $e($phone2) ?></b>
            </div>
        <?php endif; ?>
        <div style="grid-column:span 2">
            <span>Registered Address</span>
            <b><?= $e($address !== '' ? $address : '—') ?></b>
        </div>
    </div>
</section>

<h4>PORTAL SHORTCUTS</h4>
<nav class="list">
    <a class="row-link" href="<?= $e($url('/owner/vehicles')) ?>"><?= UI::icon('car') ?><span class="grow">My Vehicles</span><small><?= (int) $vehicleStats['total'] ?></small><?= UI::icon('chevron') ?></a>
    <a class="row-link" href="<?= $e($url('/owner/drivers')) ?>"><?= UI::icon('users') ?><span class="grow">My Drivers</span><small><?= (int) $driverStats['total'] ?></small><?= UI::icon('chevron') ?></a>
    <a class="row-link" href="<?= $e($url('/owner/payments')) ?>"><?= UI::icon('file') ?><span class="grow">Fleet Payments</span><?= UI::icon('chevron') ?></a>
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
