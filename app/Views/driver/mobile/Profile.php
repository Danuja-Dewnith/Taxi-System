<?php
/**
 * Mobile driver profile (/driver/profile).
 *
 * @var callable $e
 * @var callable $url
 * @var string $csrfToken
 * @var array<string, mixed> $sessionUser
 * @var array<string, mixed>|null $driver
 * @var array<string, mixed>|null $vehicle
 * @var array<string, mixed>|null $owner
 */

use App\Services\MobileUi as UI;

$title = 'My Profile';
$barIcon = 'user';
$active = 'profile';

$fullName = (string) ($driver['name'] ?? $sessionUser['name'] ?? 'Driver');
$driverId = (int) ($driver['driver_id'] ?? $sessionUser['driver_id'] ?? 0);
$username = (string) ($sessionUser['username'] ?? '');
$phone = (string) ($driver['contact'] ?? $sessionUser['phone'] ?? '');
$phone2 = (string) ($driver['contact2'] ?? '');
$nic = \Core\Security::displayNic($driver['nic_number'] ?? ($sessionUser['nic'] ?? null), '');
$address = trim((string) ($driver['address'] ?? ''));

$rawStatus = strtolower(trim((string) ($driver['status'] ?? 'active')));
$statusLabel = $rawStatus === 'suspended' ? 'Suspended' : ($rawStatus === 'inactive' ? 'Inactive' : 'Active');
$statusCls = $rawStatus === 'suspended' ? 'danger' : ($rawStatus === 'inactive' ? 'muted' : 'success');
$barAction = '<span class="tag ' . $statusCls . '">' . $e($statusLabel) . '</span>';

$hasVehicle = is_array($vehicle) && !empty($vehicle['registration_no']);
$expRaw = $hasVehicle ? trim((string) ($vehicle['expiry_date'] ?? '')) : '';
$expNice = $expRaw !== '' && strtotime($expRaw) !== false ? date('d M Y', strtotime($expRaw)) : '—';

require __DIR__ . '/partials/top.php';
?>
<section class="panel who">
    <span class="avatar dark big"><?= $e(UI::initials($fullName)) ?></span>
    <div>
        <h3><?= $e($fullName) ?></h3>
        <span class="mono"><?= $e($phone !== '' ? $phone : '—') ?></span><br>
        <small><?= $e($nic !== '' ? 'NIC: ' . $nic . ' · ' : '') ?><?= $driverId > 0 ? 'Driver #' . $driverId : 'Taxi Driver' ?></small>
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
            <span>Primary Contact</span>
            <b class="mono"><?= $e($phone !== '' ? $phone : '—') ?></b>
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

<h4>ASSIGNED VEHICLE &amp; OWNER</h4>
<section class="panel">
    <div class="meta-grid" style="margin-top:0;padding-top:0;border-top:0">
        <div>
            <span>Vehicle No</span>
            <b class="mono"><?= $e($hasVehicle ? (string) $vehicle['registration_no'] : 'Unassigned') ?></b>
        </div>
        <div>
            <span>Type &amp; Capacity</span>
            <b>
                <?php if ($hasVehicle): ?>
                    <?= $e((string) ($vehicle['vehicle_type'] ?? 'Taxi')) ?><?= !empty($vehicle['capacity']) ? ' · ' . $e((string) $vehicle['capacity']) : '' ?>
                <?php else: ?>
                    —
                <?php endif; ?>
            </b>
        </div>
        <div>
            <span>Assigned Turn</span>
            <b><?= $e($hasVehicle && !empty($vehicle['turn_name']) ? (string) $vehicle['turn_name'] : 'Not Assigned') ?></b>
        </div>
        <div>
            <span>Licence Expiry</span>
            <b><?= $e($expNice) ?></b>
        </div>
        <div>
            <span>Fleet Owner</span>
            <b><?= $e(is_array($owner) && !empty($owner['name']) ? (string) $owner['name'] : '—') ?></b>
        </div>
        <div>
            <span>Owner Contact</span>
            <b class="mono"><?= $e(is_array($owner) && !empty($owner['contact']) ? (string) $owner['contact'] : '—') ?></b>
        </div>
    </div>
</section>

<h4>PORTAL SHORTCUTS</h4>
<nav class="list">
    <a class="row-link" href="<?= $e($url('/driver/dashboard')) ?>"><?= UI::icon('home') ?><span class="grow">Dashboard</span><?= UI::icon('chevron') ?></a>
    <a class="row-link" href="<?= $e($url('/driver/trips')) ?>"><?= UI::icon('route') ?><span class="grow">Trip History</span><?= UI::icon('chevron') ?></a>
</nav>

<h4>PREFERENCES</h4>
<nav class="list">
    <label class="row-link" for="notify">
        <?= UI::icon('bell') ?><span class="grow">Notifications</span>
        <input type="checkbox" id="notify" data-pref="notify" checked>
    </label>
</nav>

<form method="post" action="<?= $e($url('/logout')) ?>">
    <input type="hidden" name="_token" value="<?= $e($csrfToken ?? '') ?>">
    <button class="btn danger block" type="submit"><?= UI::icon('logout') ?> Logout</button>
</form>
<?php require __DIR__ . '/partials/bottom.php'; ?>
