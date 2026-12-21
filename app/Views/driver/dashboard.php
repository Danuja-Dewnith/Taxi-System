<?php
/**
 * Driver Desktop Dashboard (Operator-matched workspace design).
 * Focused scope: Dashboard overview, Trip History, My Profile.
 *
 * @var callable $e
 * @var callable $url
 * @var callable $asset
 * @var string $csrfToken
 * @var array{type: string, message: string}|null $flash
 * @var array<string, mixed> $sessionUser
 * @var array<string, mixed>|null $driver
 * @var array<string, mixed>|null $vehicle
 * @var array<string, mixed>|null $owner
 * @var string $driverName
 * @var string $firstName
 * @var string $initials
 * @var string $greeting
 * @var string $today
 * @var string $time
 * @var array<int, array<string, mixed>> $trips
 * @var array{total: int, completed: int, cancelled: int, revenue: float} $tripStats
 */
$e = $e ?? static fn($v): string => htmlspecialchars((string) $v, ENT_QUOTES, 'UTF-8');
$url = $url ?? static fn(string $path = '/'): string => $path;
$asset = $asset ?? static fn(string $path): string => '/' . ltrim($path, '/');
$csrfToken = $csrfToken ?? '';
$flash = $flash ?? null;
$activeNav = 'dashboard';

$driverId = (int) ($driver['driver_id'] ?? $sessionUser['driver_id'] ?? 0);
$hasVehicle = is_array($vehicle) && !empty($vehicle['registration_no']);
$plate = $hasVehicle ? (string) $vehicle['registration_no'] : 'Unassigned';
$vehicleType = $hasVehicle ? trim((string) ($vehicle['vehicle_type'] ?? 'Taxi')) : '';
$capacity = $hasVehicle ? trim((string) ($vehicle['capacity'] ?? '')) : '';
$turnName = $hasVehicle && !empty($vehicle['turn_name']) ? (string) $vehicle['turn_name'] : 'Not Assigned';
$acType = $hasVehicle ? trim((string) ($vehicle['actype'] ?? '')) : '';
$area = $hasVehicle ? trim((string) ($vehicle['area'] ?? '')) : '';

$expRaw = $hasVehicle ? trim((string) ($vehicle['expiry_date'] ?? '')) : '';
$expTs = $expRaw !== '' ? strtotime($expRaw) : false;
$vehStatus = $hasVehicle ? strtolower(trim((string) ($vehicle['status'] ?? 'active'))) : 'unassigned';
$expired = $expTs !== false && $expTs < time();

if (!$hasVehicle) {
    $statusLabel = 'No Vehicle';
    $statusTone = 'muted';
} elseif ($vehStatus === 'suspended') {
    $statusLabel = 'Suspended';
    $statusTone = 'off';
} elseif ($vehStatus === 'inactive') {
    $statusLabel = 'Inactive';
    $statusTone = 'muted';
} elseif ($expired) {
    $statusLabel = 'Expired';
    $statusTone = 'off';
} else {
    $statusLabel = 'Active';
    $statusTone = 'done';
}

$icons = [
    'cal'   => '<rect x="4" y="5" width="16" height="15" rx="2"/><path d="M8 3v4M16 3v4M4 10h16"/>',
    'clock' => '<circle cx="12" cy="12" r="9"/><path d="M12 7v5l3 2"/>',
    'check' => '<circle cx="12" cy="12" r="9"/><path d="M8 12l3 3 5-6"/>',
    'route' => '<circle cx="6" cy="19" r="2"/><circle cx="18" cy="5" r="2"/><path d="M8 19h7a3 3 0 0 0 0-6H9a3 3 0 0 1 0-6h7"/>',
    'user'  => '<circle cx="12" cy="8" r="4"/><path d="M4 21a8 8 0 0 1 16 0"/>',
    'car'   => '<path d="M5 16l1.5-5a2 2 0 0 1 1.9-1.4h7.2a2 2 0 0 1 1.9 1.4L19 16M3 16h18v3H3zM7 19v1.5M17 19v1.5"/>',
];
$icon = static function (string $name) use ($icons): string {
    return '<svg class="ic" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">'
        . ($icons[$name] ?? '')
        . '</svg>';
};
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title><?= $e($pageTitle ?? 'Driver Portal · AASL Taxi Go') ?></title>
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
            <h1 class="page-title">Driver Dashboard</h1>
            <div class="top-actions">
                <a href="<?= $e($url('/driver/profile')) ?>" class="user-chip">
                    <span class="avatar"><?= $e($initials) ?></span>
                    <div><strong><?= $e($driverName) ?></strong><small>Taxi Driver</small></div>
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
                    <p>Review your assigned vehicle, turn allocation, recent trip history, and driver account details.</p>
                </div>
                <div class="pills">
                    <span class="pill"><?= $icon('cal') ?><?= $e($today) ?></span>
                    <span class="pill"><?= $icon('clock') ?><?= $e($time) ?></span>
                    <span class="pill"><?= $icon('car') ?><?= $e($plate) ?></span>
                </div>
            </section>

            <!-- Quick Actions (Trip History & Profile) -->
            <section class="actions cols-2">
                <article class="action-card yellow">
                    <header><span class="tile"><?= $icon('route') ?></span><span class="tag">Journeys</span></header>
                    <h3>Trip History</h3>
                    <p>View completed and cancelled trips recorded for your assigned vehicle and turn.</p>
                    <a href="<?= $e($url('/driver/trips')) ?>" class="btn btn-yellow">View Trip History <span>→</span></a>
                </article>

                <article class="action-card blue">
                    <header><span class="tile"><?= $icon('user') ?></span><span class="tag">Driver Account</span></header>
                    <h3>My Profile</h3>
                    <p>Check your registered driver details, contact numbers, assigned vehicle, and fleet owner.</p>
                    <a href="<?= $e($url('/driver/profile')) ?>" class="btn btn-blue">Open My Profile <span>→</span></a>
                </article>
            </section>

            <!-- KPI Stats -->
            <section class="stats">
                <article class="card stat">
                    <div>
                        <small>Assigned Vehicle</small>
                        <strong><?= $e($plate) ?></strong>
                        <span class="sub blue">
                            <?php if ($hasVehicle): ?>
                                <?= $e($vehicleType) ?><?= $capacity !== '' ? ' · ' . $e($capacity) : '' ?>
                            <?php else: ?>
                                Awaiting operator assignment
                            <?php endif; ?>
                        </span>
                    </div>
                    <span class="tile tone-blue"><?= $icon('car') ?></span>
                </article>

                <article class="card stat">
                    <div>
                        <small>Vehicle Status</small>
                        <strong><?= $e($statusLabel) ?></strong>
                        <span class="sub <?= $statusTone === 'done' ? 'green' : 'muted' ?>">
                            <?= $expTs !== false ? 'Expires ' . $e(date('d M Y', $expTs)) : ($hasVehicle ? 'No expiry set' : '—') ?>
                        </span>
                    </div>
                    <span class="tile tone-green"><?= $icon('check') ?></span>
                </article>

                <article class="card stat">
                    <div>
                        <small>Monthly Income (<?= $e((string) ($monthlyIncome['month_label'] ?? date('F Y'))) ?>)</small>
                        <strong>LKR <?= number_format((float) ($monthlyIncome['current_total'] ?? 0), 2) ?></strong>
                        <span class="sub <?= !empty($monthlyIncome['cap_reached']) ? 'muted' : 'green' ?>">
                            <?php if (!empty($monthlyIncome['monthly_cap'])): ?>
                                <?php if (!empty($monthlyIncome['cap_reached'])): ?>
                                    Cap Reached · Limit LKR <?= number_format((float) $monthlyIncome['monthly_cap'], 0) ?>
                                <?php else: ?>
                                    Limit: LKR <?= number_format((float) $monthlyIncome['monthly_cap'], 0) ?> · Rem: LKR <?= number_format((float) ($monthlyIncome['remaining_cap'] ?? 0), 0) ?>
                                <?php endif; ?>
                            <?php else: ?>
                                <?= (int) $tripStats['completed'] ?> completed · <?= (int) $tripStats['cancelled'] ?> cancelled
                            <?php endif; ?>
                        </span>
                    </div>
                    <span class="tile tone-yellow"><?= $icon('route') ?></span>
                </article>

                <article class="card stat">
                    <div>
                        <small>Assigned Turn</small>
                        <strong><?= $e($turnName) ?></strong>
                        <span class="sub muted">
                            <?php if ($acType !== '' || $area !== ''): ?>
                                <?= $e($acType !== '' ? $acType : '—') ?><?= $area !== '' ? ' · Area ' . $e($area) : '' ?>
                            <?php else: ?>
                                <?= $driverId > 0 ? 'Driver #' . $driverId : 'Not linked' ?>
                            <?php endif; ?>
                        </span>
                    </div>
                    <span class="tile tone-orange"><?= $icon('clock') ?></span>
                </article>
            </section>

            <!-- Recent Trip History -->
            <section class="card table-card">
                <div class="table-head">
                    <div>
                        <h3>Recent Trip History</h3>
                        <p>Latest trips recorded for your assigned vehicle turn.</p>
                    </div>
                    <a href="<?= $e($url('/driver/trips')) ?>" class="link">View All Trips →</a>
                </div>

                <?php if ($trips === []): ?>
                    <div class="empty-box">
                        <strong>No trips recorded yet</strong>
                        Once trips are billed under your assigned vehicle turn, they will appear here automatically.
                    </div>
                <?php else: ?>
                    <div class="table-wrap">
                        <table>
                            <thead>
                                <tr>
                                    <th>Bill Ref</th>
                                    <th>Turn</th>
                                    <th>Destination</th>
                                    <th>Passenger</th>
                                    <th>Date &amp; Time</th>
                                    <th>Type</th>
                                    <th class="r">Fare (LKR)</th>
                                    <th>Status</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php foreach (array_slice($trips, 0, 8) as $t): ?>
                                    <?php
                                    $isCancelled = ($t['status'] ?? '') === 'cancelled';
                                    $tDate = (string) ($t['trip_date'] ?? '');
                                    $tTime = (string) ($t['trip_time'] ?? '');
                                    $niceDate = $tDate !== '' && strtotime($tDate) !== false ? date('d M Y', strtotime($tDate)) : ($tDate !== '' ? $tDate : '—');
                                    ?>
                                    <tr>
                                        <td class="mono"><?= $e((string) $t['trip_no']) ?></td>
                                        <td><?= $e((string) ($t['turn_name'] ?? '—')) ?></td>
                                        <td class="mono"><?= $e((string) ($t['destination'] ?? '—')) ?></td>
                                        <td><?= $e((string) ($t['passenger_name'] ?? '—')) ?></td>
                                        <td class="muted"><?= $e($niceDate) ?><?= $tTime !== '' ? ' · ' . $e(substr($tTime, 0, 5)) : '' ?></td>
                                        <td class="muted"><?= $e((string) ($t['bill_type'] ?? 'CASH')) ?></td>
                                        <td class="r amount">LKR <?= number_format((float) ($t['amount'] ?? 0), 2) ?></td>
                                        <td><span class="chip <?= $isCancelled ? 'off' : 'done' ?>"><?= $isCancelled ? 'Cancelled' : 'Completed' ?></span></td>
                                    </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                <?php endif; ?>
            </section>
        </main>
    </div>
</div>
<script src="<?= $e($asset('assets/js/operator.js')) ?>" defer></script>
</body>
</html>
