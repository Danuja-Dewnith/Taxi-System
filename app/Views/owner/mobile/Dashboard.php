<?php
/**
 * Mobile owner dashboard (served on /owner/dashboard for phones).
 *
 * @var callable $e
 * @var callable $url
 * @var array<string, mixed> $sessionUser
 * @var array<string, mixed>|null $owner
 * @var array<int, array<string, mixed>> $vehicles
 * @var array<int, array<string, mixed>> $drivers
 * @var array{total: int, active: int, inactive: int, suspended: int} $vehicleStats
 * @var array{total: int, active: int, inactive: int} $driverStats
 * @var array<int, array<string, mixed>> $payments
 * @var array{total: int, success: int, pending: int, paid: float} $paymentStats
 * @var DateTimeImmutable $now
 */

use App\Services\MobileUi as UI;

$title = 'Owner Dashboard';
$active = 'dashboard';
$mode = 'home';

$fullName = (string) ($owner['name'] ?? $sessionUser['name'] ?? 'Owner');
$firstName = explode(' ', trim($fullName))[0] ?: 'Owner';
$ownerNic = (string) ($owner['nic_number'] ?? $sessionUser['nic'] ?? '');
$compact = static function (float $n): string {
    return $n >= 1000 ? rtrim(rtrim(number_format($n / 1000, 1), '0'), '.') . 'k' : number_format($n);
};

$quickPayHref = $ownerNic !== ''
    ? '/pay?nic=' . rawurlencode($ownerNic)
    : '/owner/payments';

require __DIR__ . '/partials/top.php';
?>
<section class="greet">
    <h1><?= $e(UI::greeting((int) $now->format('G'))) ?>, <?= $e($firstName) ?>!</h1>
    <p>Manage your vehicles, drivers, and fleet licence payments.</p>
    <span class="date-chip"><?= UI::icon('calendar') ?> <?= $e($now->format('d M')) ?></span>
</section>

<section class="tiles">
    <div>
        <span>Vehicles</span>
        <b><?= (int) $vehicleStats['total'] ?></b>
        <small class="green"><?= (int) $vehicleStats['active'] ?> active</small>
    </div>
    <div>
        <span>Drivers</span>
        <b><?= (int) $driverStats['total'] ?></b>
        <small class="green"><?= (int) $driverStats['active'] ?> active</small>
    </div>
    <div>
        <span>Total Paid</span>
        <b><?= $e($compact((float) $paymentStats['paid'])) ?></b>
        <small><?= (int) $paymentStats['total'] ?> txns</small>
    </div>
</section>

<nav class="quick-nav" aria-label="Owner shortcuts">
    <a href="<?= $e($url('/owner/vehicles')) ?>"><?= UI::icon('car') ?><span>Vehicles</span></a>
    <a href="<?= $e($url('/owner/drivers')) ?>"><?= UI::icon('users') ?><span>Drivers</span></a>
    <a href="<?= $e($url('/owner/payments')) ?>"><?= UI::icon('file') ?><span>Payments</span></a>
</nav>

<section class="cta">
    <h3>Keep your fleet on the road.</h3>
    <p>Pay monthly vehicle revenue licence fees for any of your registered vehicles online.</p>
    <a class="btn yellow" href="<?= $e($url($quickPayHref)) ?>">Make a Payment &rarr;</a>
</section>

<section class="panel block">
    <div class="block-head">
        <h3>My Vehicles</h3>
        <a class="link" href="<?= $e($url('/owner/vehicles')) ?>">View All</a>
    </div>
    <?php if ($vehicles === []): ?>
        <p class="empty" style="padding:12px 0">No vehicles registered under your account yet.</p>
    <?php else: ?>
        <?php foreach (array_slice($vehicles, 0, 3) as $v): ?>
            <?php
            $stKey = (string) ($v['status_key'] ?? 'active');
            $tagCls = $stKey === 'active' ? 'success' : 'danger';
            $vId = (int) ($v['vehicle_id'] ?? 0);
            $payLink = $ownerNic !== ''
                ? '/pay?nic=' . rawurlencode($ownerNic) . ($vId > 0 ? '&vehicle_id=' . $vId : '')
                : (!empty($v['driver_nic']) ? '/pay?nic=' . rawurlencode((string) $v['driver_nic']) : '/pay');
            ?>
            <div class="row-item">
                <div class="grow">
                    <div style="display:flex;align-items:center;gap:6px;flex-wrap:wrap">
                        <span class="plate"><?= $e((string) ($v['registration_no'] ?? 'Unassigned')) ?></span>
                        <span class="tag <?= $tagCls ?>"><?= $e((string) ($v['status_label'] ?? 'Active')) ?></span>
                    </div>
                    <p><?= $e((string) ($v['vehicle_type'] ?? 'Taxi')) ?> · <?= $e((string) ($v['turn_name'] ?? '—')) ?></p>
                    <small>Driver: <?= $e((string) ($v['driver_name'] ?? 'Unassigned')) ?></small>
                </div>
                <div class="end">
                    <a class="pill-pay" href="<?= $e($url($payLink)) ?>">Pay</a>
                </div>
            </div>
        <?php endforeach; ?>
    <?php endif; ?>
</section>

<section class="panel block">
    <div class="block-head">
        <h3>My Drivers</h3>
        <a class="link" href="<?= $e($url('/owner/drivers')) ?>">View All</a>
    </div>
    <?php if ($drivers === []): ?>
        <p class="empty" style="padding:12px 0">No drivers registered under your account yet.</p>
    <?php else: ?>
        <?php foreach (array_slice($drivers, 0, 3) as $d): ?>
            <?php
            $dActive = ($d['status_key'] ?? 'active') === 'active';
            $dName = (string) ($d['name'] ?? 'Driver');
            ?>
            <div class="row-item">
                <span class="avatar dark"><?= $e(UI::initials($dName)) ?></span>
                <div class="grow">
                    <b><?= $e($dName) ?></b>
                    <p><small class="mono"><?= $e((string) ($d['nic_number'] ?? '—')) ?></small></p>
                    <small><?= $e(!empty($d['vehicle_no']) ? 'Vehicle: ' . $d['vehicle_no'] : 'No vehicle assigned') ?></small>
                </div>
                <span class="tag <?= $dActive ? 'success' : 'danger' ?>"><?= $dActive ? 'Active' : 'Inactive' ?></span>
            </div>
        <?php endforeach; ?>
    <?php endif; ?>
</section>

<section class="panel block">
    <div class="block-head">
        <h3>Recent Payments</h3>
        <a class="link" href="<?= $e($url('/owner/payments')) ?>">View All</a>
    </div>
    <?php if ($payments === []): ?>
        <p class="empty" style="padding:12px 0">No fleet payments recorded yet.</p>
    <?php else: ?>
        <?php foreach (array_slice($payments, 0, 2) as $p): ?>
            <div class="row-item">
                <div class="grow">
                    <b class="mono"><?= $e((string) $p['reference']) ?></b>
                    <p><small><?= $e((string) $p['vehicle']) ?> · <?= $e(UI::niceDate((string) $p['created_at'])) ?></small></p>
                </div>
                <div class="end">
                    <b><?= $e(UI::lkr($p['total_amount'])) ?></b>
                    <?= UI::statusTag((string) $p['status']) ?>
                </div>
            </div>
        <?php endforeach; ?>
    <?php endif; ?>
</section>
<?php require __DIR__ . '/partials/bottom.php'; ?>
