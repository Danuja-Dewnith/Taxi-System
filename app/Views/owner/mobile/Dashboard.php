<?php
/**
 * Mobile owner dashboard (served on /owner/dashboard for phones).
 *
 * @var callable $e
 * @var callable $url
 * @var array<string, mixed> $sessionUser
 * @var array<string, mixed>|null $owner
 * @var string $quickPayUrl
 * @var string $ownerNic
 * @var array<int, array<string, mixed>> $vehicles
 * @var array<int, array<string, mixed>> $drivers
 * @var array{total: int, active: int, inactive: int, suspended: int} $vehicleStats
 * @var array{total: int, active: int, inactive: int} $driverStats
 * @var array<int, array<string, mixed>> $payments
 * @var array{total: int, success: int, pending: int, paid: float} $paymentStats
 * @var array<int, array<string, mixed>> $trips
 * @var array{total: int, completed: int, cancelled: int, revenue: float} $tripStats
 * @var array<string, mixed> $monthlyIncome
 * @var DateTimeImmutable $now
 */

use App\Services\MobileUi as UI;

$title = 'Owner Dashboard';
$active = 'dashboard';
$mode = 'home';

$fullName = (string) ($owner['name'] ?? $sessionUser['name'] ?? 'Owner');
$firstName = explode(' ', trim($fullName))[0] ?: 'Owner';
$ownerNic = $ownerNic ?? (string) ($owner['nic_number'] ?? $sessionUser['nic'] ?? '');
$quickPayHref = $quickPayUrl ?? ($ownerNic !== '' ? '/pay?nic=' . rawurlencode($ownerNic) : '/pay');

$compact = static function (float $n): string {
    return $n >= 1000 ? rtrim(rtrim(number_format($n / 1000, 1), '0'), '.') . 'k' : number_format($n);
};

$currentMonthLabel = (string) ($monthlyIncome['current_month_label'] ?? date('F Y'));
$currentTotal = (float) ($monthlyIncome['current_total'] ?? 0.0);
$prevMonthLabel = (string) ($monthlyIncome['previous_month_label'] ?? date('F Y', strtotime('-1 month')));
$prevTotal = (float) ($monthlyIncome['previous_total'] ?? 0.0);
$allTimeTotal = (float) ($monthlyIncome['all_time_total'] ?? 0.0);

require __DIR__ . '/partials/top.php';
?>
<section class="greet">
    <h1><?= $e(UI::greeting((int) $now->format('G'))) ?>, <?= $e($firstName) ?>!</h1>
    <p>Track monthly income, turns, fleet vehicles, drivers, and payments.</p>
    <span class="date-chip"><?= UI::icon('calendar') ?> <?= $e($now->format('d M Y')) ?></span>
</section>

<!-- Monthly Income Highlight Card -->
<section class="income-card" aria-label="Monthly income">
    <div class="inc-head">
        <small>Monthly Income · <?= $e($currentMonthLabel) ?></small>
        <?php if (!empty($monthlyIncome['cap_reached'])): ?>
            <span class="tag danger">Cap Reached</span>
        <?php else: ?>
            <span class="tag <?= $currentTotal > 0 ? 'success' : 'muted' ?>"><?= $currentTotal > 0 ? 'Recorded' : 'No Entries' ?></span>
        <?php endif; ?>
    </div>
    <b class="inc-val">LKR <?= number_format($currentTotal, 2) ?></b>
    <div class="inc-meta">
        <?php if (!empty($monthlyIncome['monthly_cap'])): ?>
            <span>Limit: <b>LKR <?= number_format((float) $monthlyIncome['monthly_cap'], 0) ?></b></span>
            <span>Remaining: <b>LKR <?= number_format((float) ($monthlyIncome['remaining_cap'] ?? 0), 0) ?></b></span>
        <?php else: ?>
            <span><?= $e($prevMonthLabel) ?>: <b>LKR <?= number_format($prevTotal, 2) ?></b></span>
            <span>All-time: <b>LKR <?= number_format($allTimeTotal, 2) ?></b></span>
        <?php endif; ?>
    </div>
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

<nav class="quick-nav cols-4" aria-label="Owner shortcuts">
    <a href="<?= $e($url($quickPayHref)) ?>"><?= UI::icon('card') ?><span>Pay</span></a>
    <a href="<?= $e($url('/owner/payments')) ?>"><?= UI::icon('file') ?><span>Payments</span></a>
    <a href="<?= $e($url('/owner/trips')) ?>"><?= UI::icon('route') ?><span>Turns</span></a>
    <a href="<?= $e($url('/owner/profile')) ?>"><?= UI::icon('user') ?><span>Profile</span></a>
</nav>

<section class="cta">
    <h3>Make a Licence Payment</h3>
    <p>Pay monthly revenue licence fees online for any of your registered vehicles.</p>
    <?php if ($vehicles !== [] && $ownerNic !== ''): ?>
        <form method="get" action="<?= $e($url('/pay')) ?>" class="pay-picker">
            <input type="hidden" name="nic" value="<?= $e($ownerNic) ?>">
            <select name="vehicle_id" aria-label="Select vehicle to pay for" required>
                <?php foreach ($vehicles as $v): ?>
                    <option value="<?= (int) ($v['vehicle_id'] ?? 0) ?>">
                        <?= $e((string) ($v['registration_no'] ?? 'Vehicle') . ' · ' . (string) ($v['vehicle_type'] ?? 'Taxi')) ?>
                    </option>
                <?php endforeach; ?>
            </select>
            <button type="submit" class="btn yellow">Pay &rarr;</button>
        </form>
    <?php else: ?>
        <a class="btn yellow" href="<?= $e($url($quickPayHref)) ?>">Make a Payment &rarr;</a>
    <?php endif; ?>
</section>

<section class="panel block" id="vehicles">
    <div class="block-head">
        <h3>My Vehicles</h3>
        <span class="tag info"><?= (int) $vehicleStats['total'] ?></span>
    </div>
    <?php if ($vehicles === []): ?>
        <p class="empty" style="padding:12px 0">No vehicles registered under your account yet.</p>
    <?php else: ?>
        <?php foreach ($vehicles as $v): ?>
            <?php
            $stKey = (string) ($v['status_key'] ?? 'active');
            $tagCls = $stKey === 'active' ? 'success' : ($stKey === 'suspended' ? 'danger' : 'muted');
            $vId = (int) ($v['vehicle_id'] ?? 0);
            $payLink = $ownerNic !== ''
                ? '/pay?nic=' . rawurlencode($ownerNic) . ($vId > 0 ? '&vehicle_id=' . $vId : '')
                : (!empty($v['driver_nic']) ? '/pay?nic=' . rawurlencode((string) $v['driver_nic']) : '/pay');
            $capStr = !empty($v['capacity']) ? ' · ' . (string) $v['capacity'] : '';
            ?>
            <div class="row-item">
                <div class="grow">
                    <div style="display:flex;align-items:center;gap:6px;flex-wrap:wrap">
                        <span class="plate"><?= $e((string) ($v['registration_no'] ?? 'Unassigned')) ?></span>
                        <span class="tag <?= $tagCls ?>"><?= $e((string) ($v['status_label'] ?? 'Active')) ?></span>
                    </div>
                    <p><?= $e((string) ($v['vehicle_type'] ?? 'Taxi') . $capStr) ?> · <?= $e((string) ($v['turn_name'] ?? '—')) ?></p>
                    <small>Driver: <?= $e((string) ($v['driver_name'] ?? 'Unassigned')) ?></small>
                </div>
                <div class="end">
                    <a class="pill-pay" href="<?= $e($url($payLink)) ?>">Pay</a>
                </div>
            </div>
        <?php endforeach; ?>
    <?php endif; ?>
</section>

<section class="panel block" id="drivers">
    <div class="block-head">
        <h3>My Drivers</h3>
        <span class="tag info"><?= (int) $driverStats['total'] ?></span>
    </div>
    <?php if ($drivers === []): ?>
        <p class="empty" style="padding:12px 0">No drivers registered under your account yet.</p>
    <?php else: ?>
        <?php foreach ($drivers as $d): ?>
            <?php
            $dKey = (string) ($d['status_key'] ?? 'active');
            $dTag = $dKey === 'active' ? 'success' : ($dKey === 'suspended' ? 'danger' : 'muted');
            $dName = (string) ($d['name'] ?? 'Driver');
            ?>
            <div class="row-item">
                <span class="avatar dark"><?= $e(UI::initials($dName)) ?></span>
                <div class="grow">
                    <b><?= $e($dName) ?></b>
                    <p><small class="mono"><?= $e((string) ($d['nic_number'] ?? '—')) ?></small></p>
                    <small><?= $e(!empty($d['vehicle_no']) ? 'Vehicle: ' . (string) $d['vehicle_no'] : 'No vehicle assigned') ?></small>
                </div>
                <span class="tag <?= $dTag ?>"><?= $e((string) ($d['status_label'] ?? 'Active')) ?></span>
            </div>
        <?php endforeach; ?>
    <?php endif; ?>
</section>

<section class="panel block">
    <div class="block-head">
        <h3>Recent Turn History</h3>
        <a class="link" href="<?= $e($url('/owner/trips')) ?>">View All</a>
    </div>
    <?php if ($trips === []): ?>
        <p class="empty" style="padding:12px 0">No turns recorded yet.</p>
    <?php else: ?>
        <?php foreach (array_slice($trips, 0, 3) as $t): ?>
            <div class="row-item">
                <div class="grow">
                    <b class="mono"><?= $e((string) $t['trip_no']) ?></b>
                    <p><?= $e((string) $t['destination']) ?></p>
                    <small><?= $e((string) $t['vehicle_no']) ?> · <?= $e((string) $t['turn_name']) ?> · <?= $e(UI::niceDate((string) $t['trip_date'])) ?></small>
                </div>
                <div class="end">
                    <b><?= $e(UI::lkr($t['amount'])) ?></b>
                    <?= UI::statusTag((string) $t['status']) ?>
                </div>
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
        <p class="empty" style="padding:12px 0">No payments recorded yet.</p>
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
