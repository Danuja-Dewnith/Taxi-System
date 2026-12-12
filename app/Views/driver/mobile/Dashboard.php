<?php
/**
 * Mobile driver dashboard (served on /driver/dashboard for phones).
 *
 * @var callable $e
 * @var callable $url
 * @var array<string, mixed> $sessionUser
 * @var array<string, mixed>|null $driver
 * @var array<string, mixed>|null $vehicle
 * @var array<int, array<string, mixed>> $payments
 * @var array<int, array<string, mixed>> $trips
 * @var array{total: int, success: int, pending: int, paid: float} $stats
 * @var DateTimeImmutable $now
 */

use App\Models\DriverPayment;
use App\Services\MobileUi as UI;

$title = 'Dashboard';
$active = 'dashboard';
$mode = 'home';

$fullName = (string) ($driver['name'] ?? $sessionUser['name'] ?? 'Driver');
$firstName = explode(' ', trim($fullName))[0] ?: 'Driver';
$plate = (string) ($vehicle['registration_no'] ?? $sessionUser['vehicle_no'] ?? '') ?: 'Unassigned';
$vehicleType = (string) ($vehicle['vehicle_type'] ?? $sessionUser['vehicle_type'] ?? '') ?: 'Taxi';
$expRaw = (string) ($vehicle['expiry_date'] ?? '');
$expTs = $expRaw !== '' ? strtotime($expRaw) : false;
$suspended = (int) ($vehicle['is_suspended'] ?? 0) === 1 || (int) ($vehicle['is_active'] ?? 1) === 0;
$expired = $expTs !== false && $expTs < time();
$licenceLabel = $suspended ? 'Inactive' : ($expired ? 'Expired' : 'Active');
$licenceClass = $suspended || $expired ? 'danger' : 'success';

$compact = static function (float $n): string {
    return $n >= 1000 ? rtrim(rtrim(number_format($n / 1000, 1), '0'), '.') . 'k' : number_format($n);
};
$dueDay = (int) $now->format('t');
$dueDate = $now->modify('last day of this month')->format('d M y');

require __DIR__ . '/partials/top.php';
?>
<section class="greet">
    <h1><?= $e(UI::greeting((int) $now->format('G'))) ?>, <?= $e($firstName) ?>!</h1>
    <p>Welcome back to your MeterGo account.</p>
    <span class="date-chip"><?= UI::icon('calendar') ?> <?= $e($now->format('d M')) ?></span>
</section>

<section class="panel vehicle">
    <div class="v-top">
        <span class="plate"><?= $e($plate) ?></span>
        <span class="tag <?= $licenceClass ?>"><?= $licenceClass === 'success' ? '✓ ' : '' ?><?= $e(strtoupper($licenceLabel)) ?></span>
        <a class="link" href="<?= $e($url('/driver/profile')) ?>">Manage</a>
    </div>
    <div class="v-body">
        <div>
            <h3><?= $e($vehicleType) ?></h3>
            <p>Revenue Licence</p>
            <small>Expires: <?= $e($expTs !== false ? date('d F Y', $expTs) : '—') ?></small>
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
    <div><span>Licence</span><b class="<?= $licenceClass === 'success' ? 'green' : 'red' ?>"><?= $e($licenceLabel) ?></b><small><?= $e($expTs !== false ? date('M Y', $expTs) : '—') ?></small></div>
    <div><span>Next Due</span><b><?= $e($compact(DriverPayment::MONTHLY_FEE)) ?></b><small><?= $e($dueDate) ?></small></div>
    <div><span>Total Paid</span><b><?= $e($compact($stats['paid'])) ?></b><small><?= (int) $stats['total'] ?> txns</small></div>
</section>

<section class="cta">
    <h3>Keep your vehicle on the road.</h3>
    <p>Renew your vehicle revenue licence easily online.</p>
    <a class="btn yellow" href="<?= $e($url('/pay')) ?>">Pay Now &rarr;</a>
</section>

<section class="panel block">
    <div class="block-head"><h3>Recent Trips</h3><a class="link" href="<?= $e($url('/driver/trips')) ?>">View All</a></div>
    <?php foreach (array_slice($trips, 0, 2) as $t): ?>
        <div class="row-item">
            <div class="grow">
                <b class="mono"><?= $e($t['trip_no']) ?></b> <small><?= $e(UI::niceDate((string) $t['trip_date'])) ?></small>
                <p><?= $e($t['origin']) ?> &rarr; <?= $e($t['destination']) ?></p>
            </div>
            <?= UI::statusTag((string) $t['status']) ?>
        </div>
    <?php endforeach; ?>
</section>

<section class="panel block">
    <div class="block-head"><h3>Recent Payments</h3><a class="link" href="<?= $e($url('/driver/payments')) ?>">View All</a></div>
    <?php foreach (array_slice($payments, 0, 2) as $p): ?>
        <div class="row-item">
            <div class="grow">
                <b class="mono"><?= $e($p['reference']) ?></b>
                <p><small><?= $e(UI::niceDate((string) $p['created_at'])) ?></small></p>
            </div>
            <div class="end"><b><?= $e(UI::lkr($p['total_amount'])) ?></b><?= UI::statusTag((string) $p['status']) ?></div>
        </div>
    <?php endforeach; ?>
</section>
<?php require __DIR__ . '/partials/bottom.php'; ?>
