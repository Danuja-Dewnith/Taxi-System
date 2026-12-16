<?php
/**
 * Owner Desktop Turn (Trip) History page (/owner/trips).
 *
 * @var callable $e
 * @var callable $url
 * @var callable $asset
 * @var string $csrfToken
 * @var array{type: string, message: string}|null $flash
 * @var string $ownerName
 * @var string $initials
 * @var string $quickPayUrl
 * @var array<int, array<string, mixed>> $vehicles
 * @var array<int, array<string, mixed>> $trips
 * @var array{total: int, completed: int, cancelled: int, revenue: float} $tripStats
 * @var string $status
 * @var DateTimeImmutable $now
 */
$e = $e ?? static fn($v): string => htmlspecialchars((string) $v, ENT_QUOTES, 'UTF-8');
$url = $url ?? static fn(string $path = '/'): string => $path;
$asset = $asset ?? static fn(string $path): string => '/' . ltrim($path, '/');
$csrfToken = $csrfToken ?? '';
$flash = $flash ?? null;
$activeNav = 'trips';
$status = $status ?? '';
$year = (int) $now->format('Y');

$icons = [
    'search' => '<circle cx="11" cy="11" r="7"/><path d="M21 21l-4.3-4.3"/>',
    'route'  => '<circle cx="6" cy="19" r="2"/><circle cx="18" cy="5" r="2"/><path d="M8 19h7a3 3 0 0 0 0-6H9a3 3 0 0 1 0-6h7"/>',
    'check'  => '<circle cx="12" cy="12" r="9"/><path d="M8 12l3 3 5-6"/>',
    'clock'  => '<circle cx="12" cy="12" r="9"/><path d="M12 7v5l3 2"/>',
    'chart'  => '<path d="M4 20V10M10 20V4M16 20v-7M22 20H2"/>',
];
$icon = static function (string $name) use ($icons): string {
    return '<svg class="ic" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">'
        . ($icons[$name] ?? '')
        . '</svg>';
};

$vehiclePlates = [];
foreach ($vehicles as $v) {
    $plate = trim((string) ($v['registration_no'] ?? ''));
    if ($plate !== '') {
        $vehiclePlates[$plate] = $plate;
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title><?= $e($pageTitle ?? 'Turn History · Owner Portal') ?></title>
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
            <h1 class="page-title">Turn (Trip) History</h1>
            <label class="global-search">
                <?= $icon('search') ?>
                <input type="search" data-sync-search="1" placeholder="Search bill ref, destination, vehicle, passenger..." aria-label="Search turns">
            </label>
            <div class="top-actions">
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

            <!-- Turn KPI Stats -->
            <section class="stats">
                <article class="card stat">
                    <div>
                        <small>Total Turns</small>
                        <strong><?= (int) $tripStats['total'] ?></strong>
                        <span class="sub muted">Across your fleet turns</span>
                    </div>
                    <span class="tile tone-blue"><?= $icon('route') ?></span>
                </article>
                <article class="card stat">
                    <div>
                        <small>Completed Turns</small>
                        <strong><?= (int) $tripStats['completed'] ?></strong>
                        <span class="sub green">Billed successfully</span>
                    </div>
                    <span class="tile tone-green"><?= $icon('check') ?></span>
                </article>
                <article class="card stat">
                    <div>
                        <small>Cancelled Turns</small>
                        <strong><?= (int) $tripStats['cancelled'] ?></strong>
                        <span class="sub muted">Marked cancelled</span>
                    </div>
                    <span class="tile tone-orange"><?= $icon('clock') ?></span>
                </article>
                <article class="card stat highlight">
                    <div>
                        <small>Total Turn Fare</small>
                        <strong>LKR <?= number_format((float) $tripStats['revenue'], 2) ?></strong>
                        <span class="sub blue">Completed turn total</span>
                    </div>
                    <span class="tile tone-yellow"><?= $icon('chart') ?></span>
                </article>
            </section>

            <!-- Turn History Table -->
            <section class="card table-card">
                <div class="table-head">
                    <div>
                        <h3>Fleet Turn History</h3>
                        <p>All passenger turn bills recorded for turns linked to your fleet vehicles.</p>
                    </div>
                    <div class="filters">
                        <label class="filter-search">
                            <?= $icon('search') ?>
                            <input type="search" id="billSearch" placeholder="Bill ref, passenger, dest...">
                        </label>
                        <select id="dateFilter" aria-label="Date filter">
                            <option value="">All Dates</option>
                            <option value="<?= $e($now->modify('-30 days')->format('Y-m-d') . '|' . $now->format('Y-m-d')) ?>">Last 30 days</option>
                            <option value="<?= $year ?>-01-01|<?= $year ?>-12-31">This year</option>
                            <option value="<?= $year - 1 ?>-01-01|<?= $year - 1 ?>-12-31">Last year</option>
                        </select>
                        <?php if ($vehiclePlates !== []): ?>
                            <select id="opFilter" aria-label="Vehicle filter">
                                <option value="">All Vehicles</option>
                                <?php foreach ($vehiclePlates as $plate): ?>
                                    <option value="<?= $e($plate) ?>"><?= $e($plate) ?></option>
                                <?php endforeach; ?>
                            </select>
                        <?php endif; ?>
                        <select id="statusFilter" aria-label="Status filter">
                            <option value="">All Statuses</option>
                            <option value="completed" <?= $status === 'completed' ? 'selected' : '' ?>>Completed</option>
                            <option value="cancelled" <?= $status === 'cancelled' ? 'selected' : '' ?>>Cancelled</option>
                        </select>
                    </div>
                </div>

                <?php if ($trips === []): ?>
                    <div class="empty-box">
                        <strong>No turn history recorded yet</strong>
                        Once turns are assigned to your fleet vehicles and PAX bills are issued, every turn will appear here.
                    </div>
                <?php else: ?>
                    <div class="table-wrap">
                        <table id="billTable" data-per-page="10">
                            <thead>
                                <tr>
                                    <th>Bill Ref</th>
                                    <th>Turn</th>
                                    <th>Vehicle &amp; Driver</th>
                                    <th>Destination</th>
                                    <th>Passenger</th>
                                    <th>Date &amp; Time</th>
                                    <th class="r">Fare (LKR)</th>
                                    <th>Status</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php foreach ($trips as $t): ?>
                                    <?php
                                    $st = (string) ($t['status'] ?? 'completed');
                                    $isCancelled = $st === 'cancelled';
                                    $tDate = (string) ($t['trip_date'] ?? '');
                                    $tTime = (string) ($t['trip_time'] ?? '');
                                    $niceDate = $tDate !== '' && strtotime($tDate) !== false ? date('d M Y', strtotime($tDate)) : ($tDate !== '' ? $tDate : '—');
                                    ?>
                                    <tr data-date="<?= $e($tDate) ?>" data-type="<?= $e((string) ($t['vehicle_no'] ?? '')) ?>" data-status="<?= $e($st) ?>">
                                        <td class="mono"><?= $e((string) $t['trip_no']) ?></td>
                                        <td><?= $e((string) ($t['turn_name'] ?? '—')) ?></td>
                                        <td>
                                            <span class="plate-pill"><?= $e((string) ($t['vehicle_no'] ?? '—')) ?></span>
                                            <?php if (!empty($t['driver_name']) && $t['driver_name'] !== '—'): ?>
                                                <br><small class="muted"><?= $e((string) $t['driver_name']) ?></small>
                                            <?php endif; ?>
                                        </td>
                                        <td>
                                            <span class="mono"><?= $e((string) ($t['destination'] ?? '—')) ?></span>
                                            <?php if (!empty($t['bill_type'])): ?>
                                                <br><small class="muted"><?= $e((string) $t['bill_type']) ?><?= !empty($t['actype']) ? ' · ' . $e((string) $t['actype']) : '' ?></small>
                                            <?php endif; ?>
                                        </td>
                                        <td><?= $e((string) ($t['passenger_name'] ?? '—')) ?></td>
                                        <td class="muted"><?= $e($niceDate) ?><?= $tTime !== '' ? '<br><small>' . $e(substr($tTime, 0, 5)) . '</small>' : '' ?></td>
                                        <td class="r amount">LKR <?= number_format((float) ($t['amount'] ?? 0), 2) ?></td>
                                        <td><span class="chip <?= $isCancelled ? 'off' : 'done' ?>"><?= $isCancelled ? 'Cancelled' : 'Completed' ?></span></td>
                                    </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                        <p class="empty" id="billEmpty" hidden>No turns match your filters.</p>
                    </div>
                    <footer class="table-foot">
                        <span id="billCount">Showing 0 records</span>
                        <div class="pager" id="pager"></div>
                    </footer>
                <?php endif; ?>
            </section>
        </main>
    </div>
</div>
<script src="<?= $e($asset('assets/js/operator.js')) ?>" defer></script>
</body>
</html>
