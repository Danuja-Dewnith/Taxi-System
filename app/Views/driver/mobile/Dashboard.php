<?php
/**
 * Mobile driver dashboard (served on /driver/dashboard for phones).
 * Focused scope: Assigned vehicle summary, Trip History, My Profile.
 *
 * @var callable $e
 * @var callable $url
 * @var array<string, mixed> $sessionUser
 * @var array<string, mixed>|null $driver
 * @var array<string, mixed>|null $vehicle
 * @var array<int, array<string, mixed>> $trips
 * @var array{total: int, completed: int, cancelled: int, revenue: float} $tripStats
 * @var DateTimeImmutable $now
 */

use App\Services\MobileUi as UI;

$title = 'Driver Dashboard';
$active = 'dashboard';
$mode = 'home';

$fullName = (string) ($driver['name'] ?? $sessionUser['name'] ?? 'Driver');
$firstName = explode(' ', trim($fullName))[0] ?: 'Driver';
$hasVehicle = is_array($vehicle) && !empty($vehicle['registration_no']);
$plate = $hasVehicle ? (string) $vehicle['registration_no'] : 'Unassigned';
$vehicleType = $hasVehicle ? trim((string) ($vehicle['vehicle_type'] ?? 'Taxi')) : 'No Vehicle Assigned';
$capacity = $hasVehicle ? trim((string) ($vehicle['capacity'] ?? '')) : '';
$turnName = $hasVehicle && !empty($vehicle['turn_name']) ? (string) $vehicle['turn_name'] : 'No Turn Assigned';

$expRaw = $hasVehicle ? trim((string) ($vehicle['expiry_date'] ?? '')) : '';
$expTs = $expRaw !== '' ? strtotime($expRaw) : false;
$vehStatus = $hasVehicle ? strtolower(trim((string) ($vehicle['status'] ?? 'active'))) : 'unassigned';
$expired = $expTs !== false && $expTs < time();

if (!$hasVehicle) {
    $licenceLabel = 'Unassigned';
    $licenceClass = 'muted';
} elseif ($vehStatus === 'suspended') {
    $licenceLabel = 'Suspended';
    $licenceClass = 'danger';
} elseif ($vehStatus === 'inactive') {
    $licenceLabel = 'Inactive';
    $licenceClass = 'muted';
} elseif ($expired) {
    $licenceLabel = 'Expired';
    $licenceClass = 'danger';
} else {
    $licenceLabel = 'Active';
    $licenceClass = 'success';
}

require __DIR__ . '/partials/top.php';
?>
<section class="greet">
    <h1><?= $e(UI::greeting((int) $now->format('G'))) ?>, <?= $e($firstName) ?>!</h1>
    <p>Check your assigned vehicle, turn status, and trip history.</p>
    <span class="date-chip"><?= UI::icon('calendar') ?> <?= $e($now->format('d M Y')) ?></span>
</section>

<?php if (is_array($monthlyIncome ?? null)): ?>
<section class="income-card" aria-label="Monthly income benchmark">
    <div class="inc-head">
        <small>Monthly Income · <?= $e((string) ($monthlyIncome['month_label'] ?? date('F Y'))) ?></small>
        <?php if (!empty($monthlyIncome['cap_reached'])): ?>
            <span class="tag danger">Cap Reached</span>
        <?php elseif (!empty($monthlyIncome['monthly_cap'])): ?>
            <span class="tag success">Within Limit</span>
        <?php endif; ?>
    </div>
    <b class="inc-val">LKR <?= number_format((float) ($monthlyIncome['current_total'] ?? 0), 2) ?></b>
    <?php if (!empty($monthlyIncome['monthly_cap'])): ?>
        <div class="inc-meta">
            <span>Limit: <b>LKR <?= number_format((float) $monthlyIncome['monthly_cap'], 0) ?></b></span>
            <span>Remaining: <b>LKR <?= number_format((float) ($monthlyIncome['remaining_cap'] ?? 0), 0) ?></b></span>
        </div>
    <?php endif; ?>
</section>
<?php endif; ?>

<section class="panel vehicle">
    <div class="v-top">
        <span class="plate"><?= $e($plate) ?></span>
        <span class="tag <?= $licenceClass ?>"><?= $licenceClass === 'success' ? '✓ ' : '' ?><?= $e(strtoupper($licenceLabel)) ?></span>
        <a class="link" href="<?= $e($url('/driver/profile')) ?>">Profile</a>
    </div>
    <div class="v-body">
        <div>
            <h3><?= $e($vehicleType) ?><?= $capacity !== '' ? ' · ' . $e($capacity) : '' ?></h3>
            <p><?= $e($turnName) ?></p>
            <small>Licence Expires: <?= $e($expTs !== false ? date('d F Y', $expTs) : '—') ?></small>
        </div>
        <svg class="v-car" viewBox="0 0 120 70" aria-hidden="true">
            <rect width="120" height="70" rx="8" fill="#e4eefb"/>
            <path d="M18 46l7-17c1-3 4-5 8-5h54c4 0 7 2 9 5l8 17v10H18z" fill="#0b2a47"/>
            <path d="M32 30h20v14H28zM58 30h24l8 14H58z" fill="#cfe3fa"/>
            <circle cx="38" cy="56" r="8" fill="#0b2a47" stroke="#fff" stroke-width="3"/>
            <circle cx="86" cy="56" r="8" fill="#0b2a47" stroke="#fff" stroke-width="3"/>
        </svg>
    </div>
</section>

<section class="tiles">
    <div>
        <span>Status</span>
        <b class="<?= $licenceClass === 'success' ? 'green' : ($licenceClass === 'danger' ? 'red' : '') ?>"><?= $e($licenceLabel) ?></b>
        <small><?= $e($expTs !== false ? date('M Y', $expTs) : '—') ?></small>
    </div>
    <div>
        <span>Total Trips</span>
        <b><?= (int) $tripStats['total'] ?></b>
        <small>Recorded</small>
    </div>
    <div>
        <span>Completed</span>
        <b class="green"><?= (int) $tripStats['completed'] ?></b>
        <small><?= (int) $tripStats['cancelled'] ?> cancelled</small>
    </div>
</section>

<nav class="quick-nav cols-2" aria-label="Driver shortcuts">
    <a href="<?= $e($url('/driver/trips')) ?>"><?= UI::icon('route') ?><span>Trip History</span></a>
    <a href="<?= $e($url('/driver/profile')) ?>"><?= UI::icon('user') ?><span>My Profile</span></a>
</nav>

<section class="panel block">
    <div class="block-head">
        <h3>Recent Trips</h3>
        <a class="link" href="<?= $e($url('/driver/trips')) ?>">View All</a>
    </div>
    <?php if ($trips === []): ?>
        <p class="empty" style="padding:12px 0">No trips recorded yet.</p>
    <?php else: ?>
        <?php foreach (array_slice($trips, 0, 3) as $t): ?>
            <div class="row-item">
                <div class="grow">
                    <b class="mono"><?= $e((string) $t['trip_no']) ?></b>
                    <p><?= $e((string) ($t['destination'] ?? '—')) ?></p>
                    <small>
                        <?= $e((string) ($t['turn_name'] ?? '—')) ?>
                        · <?= $e(!empty($t['trip_date']) ? UI::niceDate((string) $t['trip_date']) : '—') ?>
                    </small>
                </div>
                <div class="end">
                    <b><?= $e(UI::lkr($t['amount'])) ?></b>
                    <?= UI::statusTag((string) $t['status']) ?>
                </div>
            </div>
        <?php endforeach; ?>
    <?php endif; ?>
</section>
<?php require __DIR__ . '/partials/bottom.php'; ?>
