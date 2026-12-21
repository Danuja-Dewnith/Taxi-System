<?php
/**
 * Owner Desktop Dashboard (Operator-matched workspace design).
 *
 * @var callable $e
 * @var callable $url
 * @var callable $asset
 * @var string $csrfToken
 * @var array{type: string, message: string}|null $flash
 * @var array<string, mixed> $sessionUser
 * @var array<string, mixed>|null $owner
 * @var string $ownerName
 * @var string $firstName
 * @var string $initials
 * @var string $greeting
 * @var string $today
 * @var string $time
 * @var string $ownerNic
 * @var string $quickPayUrl
 * @var array<int, array<string, mixed>> $vehicles
 * @var array<int, array<string, mixed>> $drivers
 * @var array{total: int, active: int, inactive: int, suspended: int} $vehicleStats
 * @var array{total: int, active: int, inactive: int} $driverStats
 * @var array<int, array<string, mixed>> $payments
 * @var array{total: int, success: int, pending: int, paid: float} $paymentStats
 * @var array<int, array<string, mixed>> $trips
 * @var array{total: int, completed: int, cancelled: int, revenue: float} $tripStats
 * @var array<string, mixed> $monthlyIncome
 */
$e = $e ?? static fn($v): string => htmlspecialchars((string) $v, ENT_QUOTES, 'UTF-8');
$url = $url ?? static fn(string $path = '/'): string => $path;
$asset = $asset ?? static fn(string $path): string => '/' . ltrim($path, '/');
$csrfToken = $csrfToken ?? '';
$flash = $flash ?? null;
$activeNav = 'dashboard';
$ownerId = (int) ($owner['owner_id'] ?? $sessionUser['owner_id'] ?? 0);

$icons = [
    'cal'   => '<rect x="4" y="5" width="16" height="15" rx="2"/><path d="M8 3v4M16 3v4M4 10h16"/>',
    'clock' => '<circle cx="12" cy="12" r="9"/><path d="M12 7v5l3 2"/>',
    'check' => '<circle cx="12" cy="12" r="9"/><path d="M8 12l3 3 5-6"/>',
    'card'  => '<rect x="2" y="6" width="20" height="12" rx="2"/><circle cx="12" cy="12" r="2.5"/>',
    'route' => '<circle cx="6" cy="19" r="2"/><circle cx="18" cy="5" r="2"/><path d="M8 19h7a3 3 0 0 0 0-6H9a3 3 0 0 1 0-6h7"/>',
    'bill'  => '<path d="M6 3h12v18l-3-2-3 2-3-2-3 2z"/><path d="M9 8h6M9 12h6"/>',
    'car'   => '<path d="M5 16l1.5-5a2 2 0 0 1 1.9-1.4h7.2a2 2 0 0 1 1.9 1.4L19 16M3 16h18v3H3zM7 19v1.5M17 19v1.5"/>',
    'users' => '<path d="M16 21v-2a4 4 0 0 0-4-4H6a4 4 0 0 0-4 4v2"/><circle cx="9" cy="7" r="4"/><path d="M22 21v-2a4 4 0 0 0-3-3.87M16 3.13a4 4 0 0 1 0 7.75"/>',
    'chart' => '<path d="M4 20V10M10 20V4M16 20v-7M22 20H2"/>',
];
$icon = static function (string $name) use ($icons): string {
    return '<svg class="ic" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">'
        . ($icons[$name] ?? '')
        . '</svg>';
};

$statusChip = static function (string $statusKey): string {
    $k = strtolower($statusKey);
    if ($k === 'active' || $k === 'completed' || $k === 'success') {
        return 'done';
    }
    if ($k === 'pending') {
        return 'pend';
    }
    if ($k === 'suspended' || $k === 'cancelled' || $k === 'failed') {
        return 'off';
    }
    return 'muted';
};

$currentMonthLabel = (string) ($monthlyIncome['current_month_label'] ?? date('F Y'));
$prevMonthLabel = (string) ($monthlyIncome['previous_month_label'] ?? date('F Y', strtotime('-1 month')));
$currentTotal = (float) ($monthlyIncome['current_total'] ?? 0.0);
$prevTotal = (float) ($monthlyIncome['previous_total'] ?? 0.0);
$allTimeTotal = (float) ($monthlyIncome['all_time_total'] ?? 0.0);
$recentMonths = is_array($monthlyIncome['recent_months'] ?? null) ? $monthlyIncome['recent_months'] : [];
$byVehicle = is_array($monthlyIncome['by_vehicle'] ?? null) ? $monthlyIncome['by_vehicle'] : [];
$maxMonthAmt = 0.0;
foreach ($recentMonths as $rm) {
    if ((float) ($rm['amount'] ?? 0) > $maxMonthAmt) {
        $maxMonthAmt = (float) $rm['amount'];
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title><?= $e($pageTitle ?? 'Owner Portal · AASL Taxi Go') ?></title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@400;500;600;700;800&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="<?= $e($asset('assets/css/operator.css')) ?>">
</head>
<body>
<div class="shell">
    <?php require __DIR__ . '/partials/sidebar.php'; ?>

    <div class="main">
        <header class="topbar">
            <button class="menu-btn" id="menuBtn" aria-label="Toggle menu">☰</button>
            <h1 class="page-title">Owner Dashboard</h1>
            <div class="top-actions">
                <a href="<?= $e($url($quickPayUrl)) ?>" class="btn-sm">Make Payment →</a>
                <a href="<?= $e($url('/owner/profile')) ?>" class="user-chip">
                    <span class="avatar"><?= $e($initials) ?></span>
                    <div><strong><?= $e($ownerName) ?></strong><small>Vehicle Owner</small></div>
                </a>
            </div>
        </header>

        <main class="content">
            <?php if (is_array($flash) && !empty($flash['message'])): ?>
                <?php
                $fType = (string) ($flash['type'] ?? 'info');
                $fCls = $fType === 'error' ? 'is-error' : ($fType === 'success' ? 'is-success' : 'is-info');
                ?>
                <div class="flash-bar <?= $fCls ?>" role="status"><?= $e($flash['message']) ?></div>
            <?php endif; ?>

            <!-- Welcome -->
            <section class="card welcome">
                <div>
                    <h2><?= $e($greeting) ?>, <?= $e($firstName) ?>!</h2>
                    <p>Manage your registered vehicles, fleet drivers, monthly income, turn history, and revenue licence payments from one workspace.</p>
                </div>
                <div class="pills">
                    <span class="pill"><?= $icon('cal') ?><?= $e($today) ?></span>
                    <span class="pill"><?= $icon('clock') ?><?= $e($time) ?></span>
                    <span class="pill"><?= $icon('check') ?><?= $ownerId > 0 ? 'Owner #' . $ownerId : 'Verified Owner' ?></span>
                </div>
            </section>

            <!-- Quick Actions -->
            <section class="actions">
                <article class="action-card yellow">
                    <header><span class="tile"><?= $icon('card') ?></span><span class="tag">Licence Payment</span></header>
                    <h3>Make a Payment</h3>
                    <p>Pay monthly vehicle revenue licence fees online for any of your registered vehicles.</p>
                    <?php if ($vehicles !== [] && $ownerNic !== ''): ?>
                        <form method="get" action="<?= $e($url('/pay')) ?>" class="pay-inline">
                            <input type="hidden" name="nic" value="<?= $e($ownerNic) ?>">
                            <select name="vehicle_id" aria-label="Select vehicle to pay for" required>
                                <?php foreach ($vehicles as $v): ?>
                                    <option value="<?= (int) ($v['vehicle_id'] ?? 0) ?>">
                                        <?= $e((string) ($v['registration_no'] ?? 'Vehicle') . ' · ' . (string) ($v['vehicle_type'] ?? 'Taxi')) ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                            <button type="submit" class="btn btn-yellow">Pay <span>→</span></button>
                        </form>
                    <?php else: ?>
                        <a href="<?= $e($url($quickPayUrl)) ?>" class="btn btn-yellow">Make Payment <span>→</span></a>
                    <?php endif; ?>
                </article>

                <article class="action-card blue">
                    <header><span class="tile"><?= $icon('route') ?></span><span class="tag">Fleet Activity</span></header>
                    <h3>Turn History</h3>
                    <p>Review completed and cancelled turns recorded across your fleet vehicles and drivers.</p>
                    <a href="<?= $e($url('/owner/trips')) ?>" class="btn btn-blue">View Turn History <span>→</span></a>
                </article>

                <article class="action-card navy">
                    <header><span class="tile"><?= $icon('bill') ?></span><span class="tag">Billing &amp; Receipts</span></header>
                    <h3>Payment History</h3>
                    <p>Track all fleet licence transactions, status updates, and download payment receipts.</p>
                    <a href="<?= $e($url('/owner/payments')) ?>" class="btn btn-navy">View Payments <span>→</span></a>
                </article>
            </section>

            <!-- KPI Stats (includes Monthly Income Card) -->
            <section class="stats">
                <article class="card stat highlight">
                    <div>
                        <small>Monthly Income (<?= $e($currentMonthLabel) ?>)</small>
                        <strong>LKR <?= number_format($currentTotal, 2) ?></strong>
                        <span class="sub <?= !empty($monthlyIncome['cap_reached']) ? 'muted' : ($currentTotal > 0 ? 'green' : 'muted') ?>">
                            <?php if (!empty($monthlyIncome['monthly_cap'])): ?>
                                <?php if (!empty($monthlyIncome['cap_reached'])): ?>
                                    Cap Reached · Limit LKR <?= number_format((float) $monthlyIncome['monthly_cap'], 0) ?>
                                <?php else: ?>
                                    Limit: LKR <?= number_format((float) $monthlyIncome['monthly_cap'], 0) ?> · Rem: LKR <?= number_format((float) ($monthlyIncome['remaining_cap'] ?? 0), 0) ?>
                                <?php endif; ?>
                            <?php elseif ($prevTotal > 0): ?>
                                Prev: LKR <?= number_format($prevTotal, 2) ?>
                            <?php elseif (!empty($monthlyIncome['has_data'])): ?>
                                All-time: LKR <?= number_format($allTimeTotal, 2) ?>
                            <?php else: ?>
                                No income recorded yet
                            <?php endif; ?>
                        </span>
                    </div>
                    <span class="tile tone-yellow"><?= $icon('chart') ?></span>
                </article>

                <article class="card stat">
                    <div>
                        <small>Fleet Vehicles</small>
                        <strong><?= (int) $vehicleStats['total'] ?></strong>
                        <span class="sub blue">
                            <?= (int) $vehicleStats['active'] ?> active<?php if ((int) $vehicleStats['suspended'] > 0): ?> · <?= (int) $vehicleStats['suspended'] ?> suspended<?php elseif ((int) $vehicleStats['inactive'] > 0): ?> · <?= (int) $vehicleStats['inactive'] ?> inactive<?php endif; ?>
                        </span>
                    </div>
                    <span class="tile tone-blue"><?= $icon('car') ?></span>
                </article>

                <article class="card stat">
                    <div>
                        <small>Registered Drivers</small>
                        <strong><?= (int) $driverStats['total'] ?></strong>
                        <span class="sub green"><?= (int) $driverStats['active'] ?> active · <?= (int) $driverStats['inactive'] ?> inactive</span>
                    </div>
                    <span class="tile tone-green"><?= $icon('users') ?></span>
                </article>

                <article class="card stat">
                    <div>
                        <small>Total Licence Paid</small>
                        <strong>LKR <?= number_format((float) $paymentStats['paid'], 2) ?></strong>
                        <span class="sub muted"><?= (int) $paymentStats['success'] ?> paid · <?= (int) $paymentStats['pending'] ?> pending</span>
                    </div>
                    <span class="tile tone-orange"><?= $icon('bill') ?></span>
                </article>
            </section>

            <!-- My Vehicles (inline on Dashboard — no separate nav link needed) -->
            <section class="card table-card" id="vehicles">
                <div class="table-head">
                    <div>
                        <h3>My Vehicles</h3>
                        <p>Vehicles registered under your owner account with current turn, driver assignment, and licence expiry.</p>
                    </div>
                    <span class="pill"><?= (int) $vehicleStats['total'] ?> total</span>
                </div>

                <?php if ($vehicles === []): ?>
                    <div class="empty-box">
                        <strong>No vehicles registered yet</strong>
                        Once the ASA operator assigns vehicles under your Owner ID, they will appear here with quick payment actions.
                    </div>
                <?php else: ?>
                    <div class="table-wrap">
                        <table>
                            <thead>
                                <tr>
                                    <th>Vehicle No</th>
                                    <th>Type &amp; Capacity</th>
                                    <th>A/C · Area</th>
                                    <th>Assigned Driver</th>
                                    <th>Current Turn</th>
                                    <th>Licence Expiry</th>
                                    <th>Status</th>
                                    <th class="r">Action</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php foreach ($vehicles as $v): ?>
                                    <?php
                                    $vId = (int) ($v['vehicle_id'] ?? 0);
                                    $stKey = (string) ($v['status_key'] ?? 'active');
                                    $payLink = $ownerNic !== ''
                                        ? '/pay?nic=' . rawurlencode($ownerNic) . ($vId > 0 ? '&vehicle_id=' . $vId : '')
                                        : (!empty($v['driver_nic']) ? '/pay?nic=' . rawurlencode((string) $v['driver_nic']) : '/pay');
                                    $typeLabel = trim((string) ($v['vehicle_type'] ?? 'Taxi'));
                                    $capLabel = trim((string) ($v['capacity'] ?? ''));
                                    $acLabel = trim((string) ($v['actype'] ?? '—'));
                                    $areaLabel = trim((string) ($v['area'] ?? ''));
                                    $expiry = trim((string) ($v['expiry_date'] ?? ''));
                                    $expTs = $expiry !== '' ? strtotime($expiry) : false;
                                    ?>
                                    <tr>
                                        <td><span class="plate-pill"><?= $e((string) ($v['registration_no'] ?? '—')) ?></span></td>
                                        <td>
                                            <span class="mono"><?= $e($typeLabel) ?></span>
                                            <?php if ($capLabel !== ''): ?><span class="muted"> · <?= $e($capLabel) ?></span><?php endif; ?>
                                        </td>
                                        <td class="muted"><?= $e($acLabel) ?><?= $areaLabel !== '' ? ' · Area ' . $e($areaLabel) : '' ?></td>
                                        <td>
                                            <?= $e((string) ($v['driver_name'] ?? 'Unassigned')) ?>
                                            <?php if (!empty($v['driver_contact'])): ?><br><small class="muted"><?= $e((string) $v['driver_contact']) ?></small><?php endif; ?>
                                        </td>
                                        <td><?= $e((string) ($v['turn_name'] ?? '—')) ?></td>
                                        <td class="muted"><?= $e($expTs !== false ? date('d M Y', $expTs) : '—') ?></td>
                                        <td><span class="chip <?= $statusChip($stKey) ?>"><?= $e((string) ($v['status_label'] ?? 'Active')) ?></span></td>
                                        <td class="r"><a class="btn-sm" href="<?= $e($url($payLink)) ?>">Pay Licence</a></td>
                                    </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                <?php endif; ?>
            </section>

            <!-- My Drivers (inline on Dashboard — no separate nav link needed) -->
            <section class="card table-card" id="drivers">
                <div class="table-head">
                    <div>
                        <h3>My Drivers</h3>
                        <p>Drivers registered under your fleet and their currently assigned vehicle.</p>
                    </div>
                    <span class="pill"><?= (int) $driverStats['total'] ?> total</span>
                </div>

                <?php if ($drivers === []): ?>
                    <div class="empty-box">
                        <strong>No drivers registered yet</strong>
                        Drivers linked to your Owner account will be listed here.
                    </div>
                <?php else: ?>
                    <div class="table-wrap">
                        <table>
                            <thead>
                                <tr>
                                    <th>Driver ID</th>
                                    <th>Driver Name</th>
                                    <th>NIC Number</th>
                                    <th>Contact</th>
                                    <th>Assigned Vehicle</th>
                                    <th>Current Turn</th>
                                    <th>Status</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php foreach ($drivers as $d): ?>
                                    <?php $dKey = (string) ($d['status_key'] ?? 'active'); ?>
                                    <tr>
                                        <td class="mono">#<?= (int) ($d['driver_id'] ?? 0) ?></td>
                                        <td class="mono"><?= $e((string) ($d['name'] ?? '—')) ?></td>
                                        <td class="muted"><?= $e((string) ($d['nic_number'] ?? '—')) ?></td>
                                        <td>
                                            <?= $e((string) ($d['contact'] ?? '—')) ?>
                                            <?php if (!empty($d['contact2'])): ?><br><small class="muted"><?= $e((string) $d['contact2']) ?></small><?php endif; ?>
                                        </td>
                                        <td>
                                            <?php if (!empty($d['vehicle_no'])): ?>
                                                <span class="plate-pill"><?= $e((string) $d['vehicle_no']) ?></span>
                                            <?php else: ?>
                                                <span class="muted">Unassigned</span>
                                            <?php endif; ?>
                                        </td>
                                        <td><?= $e(!empty($d['turn_name']) ? (string) $d['turn_name'] : '—') ?></td>
                                        <td><span class="chip <?= $statusChip($dKey) ?>"><?= $e((string) ($d['status_label'] ?? 'Active')) ?></span></td>
                                    </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                <?php endif; ?>
            </section>

            <!-- Bottom: Monthly Income Breakdown + Recent Turn History -->
            <section class="bottom">
                <article class="card analytics">
                    <header>
                        <div>
                            <h3>Monthly Income Overview</h3>
                            <p>Recorded fleet earnings by month across your registered vehicles.</p>
                        </div>
                        <span class="live"><?= $e($currentMonthLabel) ?></span>
                    </header>

                    <div class="rev-boxes">
                        <div>
                            <small>This Month</small>
                            <strong>LKR <?= number_format($currentTotal, 2) ?></strong>
                        </div>
                        <div>
                            <small><?= $e($prevMonthLabel) ?></small>
                            <strong>LKR <?= number_format($prevTotal, 2) ?></strong>
                        </div>
                        <div>
                            <small>All-Time Recorded</small>
                            <strong>LKR <?= number_format($allTimeTotal, 2) ?></strong>
                        </div>
                    </div>

                    <?php if ($recentMonths === []): ?>
                        <div class="empty-box">
                            <strong>No monthly income entries yet</strong>
                            Monthly vehicle earnings recorded in the system will appear here as a month-by-month breakdown.
                        </div>
                    <?php else: ?>
                        <ul class="income-list">
                            <?php foreach ($recentMonths as $rm): ?>
                                <?php
                                $amt = (float) ($rm['amount'] ?? 0.0);
                                $pct = $maxMonthAmt > 0 ? max(4, (int) round(($amt / $maxMonthAmt) * 100)) : 0;
                                ?>
                                <li class="income-row">
                                    <div style="flex:1;min-width:0">
                                        <span class="mono"><?= $e((string) ($rm['month_label'] ?? '')) ?></span>
                                        <div class="income-bar-track"><div class="income-bar-fill" style="width:<?= $pct ?>%"></div></div>
                                    </div>
                                    <strong class="amount">LKR <?= number_format($amt, 2) ?></strong>
                                </li>
                            <?php endforeach; ?>
                        </ul>
                    <?php endif; ?>

                    <?php if ($byVehicle !== []): ?>
                        <div style="margin-top:14px;padding-top:12px;border-top:1px solid var(--line)">
                            <small class="muted" style="font-weight:700;display:block;margin-bottom:6px">THIS MONTH BY VEHICLE</small>
                            <ul class="income-list" style="margin-top:0">
                                <?php foreach ($byVehicle as $bv): ?>
                                    <li class="income-row">
                                        <span><span class="plate-pill"><?= $e((string) $bv['vehicle_no']) ?></span> <small class="muted"><?= $e((string) $bv['vehicle_type']) ?></small></span>
                                        <strong class="amount">LKR <?= number_format((float) $bv['amount'], 2) ?></strong>
                                    </li>
                                <?php endforeach; ?>
                            </ul>
                        </div>
                    <?php endif; ?>
                </article>

                <article class="card feed">
                    <header>
                        <h3>Recent Turn History</h3>
                        <a href="<?= $e($url('/owner/trips')) ?>" class="link">View All</a>
                    </header>

                    <?php if ($trips === []): ?>
                        <div class="empty-box">
                            <strong>No turns recorded yet</strong>
                            Completed and cancelled turns for your fleet vehicles will appear here.
                        </div>
                    <?php else: ?>
                        <ul>
                            <?php foreach (array_slice($trips, 0, 5) as $t): ?>
                                <?php $isCancelled = ($t['status'] ?? '') === 'cancelled'; ?>
                                <li>
                                    <i class="d <?= $isCancelled ? 'orange' : 'green' ?>"></i>
                                    <div>
                                        <strong><?= $e((string) $t['trip_no']) ?> · <?= $e((string) $t['destination']) ?></strong>
                                        <small><?= $e((string) $t['vehicle_no']) ?> · <?= $e((string) $t['turn_name']) ?> · <?= $e((string) $t['trip_date']) ?></small>
                                    </div>
                                    <div class="r">
                                        <strong style="display:block;font-size:11.5px">LKR <?= number_format((float) $t['amount'], 2) ?></strong>
                                        <span class="chip <?= $isCancelled ? 'off' : 'done' ?>"><?= $isCancelled ? 'Cancelled' : 'Completed' ?></span>
                                    </div>
                                </li>
                            <?php endforeach; ?>
                        </ul>
                    <?php endif; ?>
                </article>
            </section>
        </main>
    </div>
</div>
<script src="<?= $e($asset('assets/js/operator.js')) ?>" defer></script>
</body>
</html>
