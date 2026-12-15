<?php
/**
 * Owner Desktop Payment History & Make Payment page (/owner/payments).
 *
 * @var callable $e
 * @var callable $url
 * @var callable $asset
 * @var string $csrfToken
 * @var array{type: string, message: string}|null $flash
 * @var string $ownerName
 * @var string $initials
 * @var string $ownerNic
 * @var string $quickPayUrl
 * @var array<int, array<string, mixed>> $vehicles
 * @var array<int, array<string, mixed>> $payments
 * @var array{total: int, success: int, pending: int, paid: float} $paymentStats
 * @var string $status
 * @var DateTimeImmutable $now
 */
$e = $e ?? static fn($v): string => htmlspecialchars((string) $v, ENT_QUOTES, 'UTF-8');
$url = $url ?? static fn(string $path = '/'): string => $path;
$asset = $asset ?? static fn(string $path): string => '/' . ltrim($path, '/');
$csrfToken = $csrfToken ?? '';
$flash = $flash ?? null;
$activeNav = 'payments';
$status = $status ?? '';
$year = (int) $now->format('Y');

$icons = [
    'search' => '<circle cx="11" cy="11" r="7"/><path d="M21 21l-4.3-4.3"/>',
    'card'   => '<rect x="2" y="6" width="20" height="12" rx="2"/><circle cx="12" cy="12" r="2.5"/>',
    'bill'   => '<path d="M6 3h12v18l-3-2-3 2-3-2-3 2z"/><path d="M9 8h6M9 12h6"/>',
    'check'  => '<circle cx="12" cy="12" r="9"/><path d="M8 12l3 3 5-6"/>',
    'clock'  => '<circle cx="12" cy="12" r="9"/><path d="M12 7v5l3 2"/>',
];
$icon = static function (string $name) use ($icons): string {
    return '<svg class="ic" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">'
        . ($icons[$name] ?? '')
        . '</svg>';
};

$payChip = static function (string $st): array {
    return match ($st) {
        'success' => ['done', 'Successful'],
        'pending' => ['pend', 'Pending'],
        'failed'  => ['off', 'Failed'],
        default   => ['muted', ucfirst($st)],
    };
};
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title><?= $e($pageTitle ?? 'Payment History · Owner Portal') ?></title>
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
            <h1 class="page-title">Payment History</h1>
            <label class="global-search">
                <?= $icon('search') ?>
                <input type="search" data-sync-search="1" placeholder="Search reference, vehicle, or driver..." aria-label="Search payments">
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

            <!-- Make Payment Banner -->
            <section class="card welcome" style="background:#fffdf4;border-color:var(--yellow);box-shadow:0 0 0 1px var(--yellow) inset">
                <div>
                    <h2>Pay Fleet Revenue Licence</h2>
                    <p>Select a vehicle under your account to pay its monthly licence fee and download an instant receipt.</p>
                </div>
                <?php if ($vehicles !== [] && $ownerNic !== ''): ?>
                    <form method="get" action="<?= $e($url('/pay')) ?>" class="pay-inline" style="min-width:min(380px,100%)">
                        <input type="hidden" name="nic" value="<?= $e($ownerNic) ?>">
                        <select name="vehicle_id" aria-label="Select vehicle to pay for" required>
                            <?php foreach ($vehicles as $v): ?>
                                <option value="<?= (int) ($v['vehicle_id'] ?? 0) ?>">
                                    <?= $e((string) ($v['registration_no'] ?? 'Vehicle') . ' — ' . (string) ($v['vehicle_type'] ?? 'Taxi') . (!empty($v['driver_name']) ? ' (' . (string) $v['driver_name'] . ')' : '')) ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                        <button type="submit" class="btn btn-yellow">Make Payment →</button>
                    </form>
                <?php else: ?>
                    <a href="<?= $e($url($quickPayUrl)) ?>" class="btn btn-yellow" style="padding:0 18px;margin-top:0">Open Payment Portal →</a>
                <?php endif; ?>
            </section>

            <!-- Payment KPI Stats -->
            <section class="stats">
                <article class="card stat">
                    <div>
                        <small>Total Transactions</small>
                        <strong><?= (int) $paymentStats['total'] ?></strong>
                        <span class="sub muted">All recorded fleet payments</span>
                    </div>
                    <span class="tile tone-blue"><?= $icon('bill') ?></span>
                </article>
                <article class="card stat">
                    <div>
                        <small>Successful Payments</small>
                        <strong><?= (int) $paymentStats['success'] ?></strong>
                        <span class="sub green">Completed &amp; verified</span>
                    </div>
                    <span class="tile tone-green"><?= $icon('check') ?></span>
                </article>
                <article class="card stat">
                    <div>
                        <small>Pending Payments</small>
                        <strong><?= (int) $paymentStats['pending'] ?></strong>
                        <span class="sub muted">Awaiting confirmation</span>
                    </div>
                    <span class="tile tone-orange"><?= $icon('clock') ?></span>
                </article>
                <article class="card stat">
                    <div>
                        <small>Total Paid</small>
                        <strong>LKR <?= number_format((float) $paymentStats['paid'], 2) ?></strong>
                        <span class="sub blue">Successful licence fees</span>
                    </div>
                    <span class="tile tone-yellow"><?= $icon('card') ?></span>
                </article>
            </section>

            <!-- Payment History Table -->
            <section class="card table-card">
                <div class="table-head">
                    <div>
                        <h3>Fleet Payment History</h3>
                        <p>Search and filter every licence payment made across your vehicles and drivers.</p>
                    </div>
                    <div class="filters">
                        <label class="filter-search">
                            <?= $icon('search') ?>
                            <input type="search" id="billSearch" placeholder="Reference, vehicle, driver...">
                        </label>
                        <select id="dateFilter" aria-label="Date range filter">
                            <option value="">All Dates</option>
                            <option value="<?= $e($now->modify('-30 days')->format('Y-m-d') . '|' . $now->format('Y-m-d')) ?>">Last 30 days</option>
                            <option value="<?= $year ?>-01-01|<?= $year ?>-12-31">This year</option>
                            <option value="<?= $year - 1 ?>-01-01|<?= $year - 1 ?>-12-31">Last year</option>
                        </select>
                        <select id="statusFilter" aria-label="Status filter">
                            <option value="">All Statuses</option>
                            <option value="success" <?= $status === 'success' ? 'selected' : '' ?>>Successful</option>
                            <option value="pending" <?= $status === 'pending' ? 'selected' : '' ?>>Pending</option>
                            <option value="failed" <?= $status === 'failed' ? 'selected' : '' ?>>Failed</option>
                        </select>
                    </div>
                </div>

                <?php if ($payments === []): ?>
                    <div class="empty-box">
                        <strong>No payments recorded yet</strong>
                        Once you make a vehicle revenue licence payment, your transaction history and receipts will appear here.
                    </div>
                <?php else: ?>
                    <div class="table-wrap">
                        <table id="billTable" data-per-page="10">
                            <thead>
                                <tr>
                                    <th>Reference</th>
                                    <th>Vehicle</th>
                                    <th>Payer / Driver</th>
                                    <th>Valid Period</th>
                                    <th>Date &amp; Channel</th>
                                    <th class="r">Amount (LKR)</th>
                                    <th>Status</th>
                                    <th class="r">Receipt</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php foreach ($payments as $p): ?>
                                    <?php
                                    $st = (string) ($p['status'] ?? 'pending');
                                    [$chipCls, $chipLabel] = $payChip($st);
                                    $createdIso = substr((string) ($p['created_at'] ?? ''), 0, 10);
                                    $createdTs = strtotime((string) ($p['created_at'] ?? ''));
                                    $createdNice = $createdTs !== false ? date('d M Y, g:i A', $createdTs) : $createdIso;
                                    $vf = (string) ($p['valid_from'] ?? '');
                                    $vu = (string) ($p['valid_until'] ?? '');
                                    $vfTs = $vf !== '' ? strtotime($vf) : false;
                                    $vuTs = $vu !== '' ? strtotime($vu) : false;
                                    $period = ($vfTs !== false && $vuTs !== false)
                                        ? date('d M Y', $vfTs) . ' – ' . date('d M Y', $vuTs)
                                        : '—';
                                    ?>
                                    <tr data-date="<?= $e($createdIso) ?>" data-status="<?= $e($st) ?>">
                                        <td class="mono"><?= $e((string) $p['reference']) ?></td>
                                        <td><span class="plate-pill"><?= $e((string) ($p['vehicle'] ?? '—')) ?></span></td>
                                        <td><?= $e((string) ($p['driver_name'] ?? '—')) ?></td>
                                        <td class="muted"><?= $e($period) ?></td>
                                        <td class="muted"><?= $e($createdNice) ?><br><small><?= $e((string) ($p['channel'] ?? 'Online')) ?></small></td>
                                        <td class="r amount">LKR <?= number_format((float) ($p['total_amount'] ?? 0), 2) ?></td>
                                        <td><span class="chip <?= $chipCls ?>"><?= $e($chipLabel) ?></span></td>
                                        <td class="r">
                                            <?php if (!empty($p['receipt'])): ?>
                                                <a class="link" href="<?= $e($url('/pay/receipt?ref=' . rawurlencode((string) $p['reference']) . '&print=1')) ?>">Receipt</a>
                                            <?php else: ?>
                                                <span class="muted">—</span>
                                            <?php endif; ?>
                                        </td>
                                    </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                        <p class="empty" id="billEmpty" hidden>No payments match your filters.</p>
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
