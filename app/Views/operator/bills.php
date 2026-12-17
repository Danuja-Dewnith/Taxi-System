<?php
/**
 * Operator: Bill History (/operator/bills).
 *
 * @var string $title, $name, $initials, $role, $activeNav
 * @var int $unread, $totalCount
 * @var array<int, array<string, mixed>> $bills
 * @var array<int, array<int, array<string, mixed>>> $passengersByRef
 * @var array<string, string> $destNames
 * @var array<int, string> $turnLabels
 * @var array<int, string> $dateOptions
 * @var array{total: int, issued: int, cancelled: int, revenue: float} $stats
 * @var string|null $dbError
 * @var string $csrfToken
 * @var array{type: string, message: string}|null $flash
 * @var callable $e, $url, $asset
 */
$e = $e ?? static fn($v): string => htmlspecialchars((string) $v, ENT_QUOTES, 'UTF-8');
$url = $url ?? static fn(string $path = '/'): string => $path;
$asset = $asset ?? static fn(string $path): string => '/' . ltrim($path, '/');
$csrfToken = $csrfToken ?? '';
$flash = $flash ?? null;
$title = $title ?? 'Bill History';
$name = $name ?? 'Operator';
$initials = $initials ?? 'OP';
$role = $role ?? 'ASA Operator';
$unread = (int) ($unread ?? 0);
$activeNav = $activeNav ?? 'bills';
$bills = $bills ?? [];
$totalCount = (int) ($totalCount ?? count($bills));
$passengersByRef = $passengersByRef ?? [];
$destNames = $destNames ?? [];
$turnLabels = $turnLabels ?? [];
$dateOptions = $dateOptions ?? [];
$stats = $stats ?? ['total' => 0, 'issued' => 0, 'cancelled' => 0, 'revenue' => 0.0];
$dbError = $dbError ?? null;

$icons = [
    'bell'   => '<path d="M6 16V11a6 6 0 0 1 12 0v5l2 2H4zM10 21h4"/>',
    'help'   => '<circle cx="12" cy="12" r="9"/><path d="M9.5 9a2.5 2.5 0 1 1 3.5 2.3c-.7.4-1 1-1 1.7M12 17h.01"/>',
    'plus'   => '<path d="M12 5v14M5 12h14"/>',
    'bill'   => '<path d="M6 3h12v18l-3-2-3 2-3-2-3 2z"/><path d="M9 8h6M9 12h6"/>',
    'check'  => '<circle cx="12" cy="12" r="9"/><path d="M8 12l3 3 5-6"/>',
    'cancel' => '<circle cx="12" cy="12" r="9"/><path d="M8 8l8 8M16 8l-8 8"/>',
    'cash'   => '<rect x="2" y="6" width="20" height="12" rx="2"/><circle cx="12" cy="12" r="2.5"/>',
    'search' => '<circle cx="11" cy="11" r="7"/><path d="M21 21l-4.3-4.3"/>',
];
$icon = static function (string $name) use ($icons): string {
    return '<svg class="ic" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">'
        . ($icons[$name] ?? '')
        . '</svg>';
};
$money = static fn($v): string => number_format((float) $v, 2);
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title><?= $e($title) ?> | AASL Taxi Go</title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@400;500;600;700;800&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="<?= $e($asset('assets/css/operator.css')) ?>">
    <link rel="stylesheet" href="<?= $e($asset('assets/css/operator-forms.css')) ?>">
    <link rel="stylesheet" href="<?= $e($asset('assets/css/operator-pax-bill.css')) ?>">
</head>
<body>
<div class="shell">

    <?php require __DIR__ . '/partials/sidebar.php'; ?>

    <div class="main">
        <header class="topbar no-search">
            <button class="menu-btn" id="menuBtn" aria-label="Toggle menu">☰</button>
            <div class="title-block">
                <h1><?= $e($title) ?></h1>
                <small>Dashboard / Bill History</small>
            </div>
            <div class="top-actions">
                <a href="<?= $e($url('/operator/notifications')) ?>" class="round-btn<?= $unread > 0 ? ' has-dot' : '' ?>" aria-label="Notifications"><?= $icon('bell') ?></a>
                <a href="<?= $e($url('/operator/help')) ?>" class="round-btn" aria-label="Help"><?= $icon('help') ?></a>
                <div class="user-chip">
                    <span class="avatar"><?= $e($initials) ?></span>
                    <div><strong><?= $e($name) ?></strong><small><?= $e($role) ?></small></div>
                </div>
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
            <?php if ($dbError !== null): ?>
                <div class="flash-bar is-error" role="alert"><?= $e($dbError) ?></div>
            <?php endif; ?>

            <div class="page-head">
                <div>
                    <h2>Bill History</h2>
                    <p>Browse and filter issued and cancelled passenger bills. Open any bill to view or print it.</p>
                </div>
                <a href="<?= $e($url('/operator/pax-bill/create')) ?>" class="btn-confirm-yellow">
                    <?= $icon('plus') ?><span>Create PAX Bill</span>
                </a>
            </div>

            <section class="stats">
                <article class="card stat">
                    <div><small>Total Bills</small><strong><?= number_format($totalCount) ?></strong><span class="sub blue">Showing latest <?= count($bills) ?></span></div>
                    <span class="tile tone-blue"><?= $icon('bill') ?></span>
                </article>
                <article class="card stat">
                    <div><small>Issued</small><strong><?= (int) $stats['issued'] ?></strong><span class="sub green">Active bills loaded</span></div>
                    <span class="tile tone-green"><?= $icon('check') ?></span>
                </article>
                <article class="card stat">
                    <div><small>Cancelled</small><strong><?= (int) $stats['cancelled'] ?></strong><span class="sub muted">In loaded bills</span></div>
                    <span class="tile tone-blue"><?= $icon('cancel') ?></span>
                </article>
                <article class="card stat">
                    <div><small>Revenue</small><strong>LKR <?= $e($money($stats['revenue'])) ?></strong><span class="sub green">Excluding cancelled</span></div>
                    <span class="tile tone-green"><?= $icon('cash') ?></span>
                </article>
            </section>

            <section class="card table-card">
                <div class="table-head">
                    <div>
                        <h3>All PAX Bills</h3>
                        <p>
                            <?php if ($totalCount > count($bills)): ?>
                                Latest <?= count($bills) ?> of <?= number_format($totalCount) ?> bills.
                            <?php else: ?>
                                <?= count($bills) ?> <?= count($bills) === 1 ? 'bill' : 'bills' ?> recorded.
                            <?php endif; ?>
                        </p>
                    </div>
                    <div class="filters">
                        <label class="filter-search">
                            <?= $icon('search') ?>
                            <input type="search" id="billSearch" placeholder="Search bill, passenger, turn..." aria-label="Search bills">
                        </label>
                        <select id="dateFilter" aria-label="Date filter">
                            <option value="">All Dates</option>
                            <?php foreach ($dateOptions as $optDate): ?>
                                <option value="<?= $e($optDate) ?>"><?= $e($optDate) ?></option>
                            <?php endforeach; ?>
                        </select>
                        <select id="opFilter" aria-label="Payment filter">
                            <option value="">All Payments</option>
                            <option value="CASH">Cash</option>
                            <option value="CARD">Card</option>
                            <option value="VOUCHER">Voucher</option>
                        </select>
                        <select id="statusFilter" aria-label="Status filter">
                            <option value="">All Statuses</option>
                            <option value="Issued">Issued</option>
                            <option value="Cancelled">Cancelled</option>
                        </select>
                    </div>
                </div>

                <?php if ($bills === []): ?>
                    <div class="empty-box">
                        <strong>No bills yet</strong>
                        Click <b>Create PAX Bill</b> above to issue the first one.
                    </div>
                <?php else: ?>
                    <div class="table-wrap">
                        <table id="billTable" data-per-page="15">
                            <thead>
                                <tr>
                                    <th>Bill No</th>
                                    <th>Date &amp; Time</th>
                                    <th>Turn</th>
                                    <th>Destination</th>
                                    <th>Taxi</th>
                                    <th>Passengers</th>
                                    <th>Payment</th>
                                    <th class="r">Amount (LKR)</th>
                                    <th>Status</th>
                                    <th class="r">Bill</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php foreach ($bills as $b): ?>
                                    <?php
                                    $ref = (int) ($b['refNo'] ?? 0);
                                    $code = (string) ($b['DesNO'] ?? '');
                                    $destName = $destNames[$code] ?? $code;
                                    $tId = (int) ($b['turn_id'] ?? 0);
                                    $turnLabel = $tId > 0 ? ($turnLabels[$tId] ?? ('#' . $tId)) : '—';
                                    $pax = $passengersByRef[$ref] ?? [];
                                    $paxNames = array_map(static fn(array $p): string => (string) ($p['passenger_name'] ?? ''), $pax);
                                    $billType = strtoupper(trim((string) ($b['BillType'] ?? '')));
                                    $cancelled = strtoupper(trim((string) ($b['CancelState'] ?? 'N'))) === 'Y';
                                    $statusLabel = $cancelled ? 'Cancelled' : 'Issued';
                                    $dateRaw = trim((string) ($b['bdate'] ?? ''));
                                    $timeRaw = substr(trim((string) ($b['btime'] ?? '')), 0, 5);
                                    $ts = $dateRaw !== '' ? strtotime($dateRaw . ' ' . ($timeRaw !== '' ? $timeRaw : '00:00')) : false;
                                    $dateKey = $ts !== false ? date('d M Y', $ts) : $dateRaw;
                                    ?>
                                    <tr data-date="<?= $e($dateKey) ?>" data-type="<?= $e($billType) ?>" data-status="<?= $e($statusLabel) ?>">
                                        <td class="mono">#<?= $e($ref) ?></td>
                                        <td class="muted"><?= $e($ts !== false ? date('d M Y, g:i A', $ts) : $dateRaw) ?></td>
                                        <td class="mono"><?= $e($turnLabel) ?></td>
                                        <td><strong><?= $e($destName) ?></strong></td>
                                        <td>
                                            <span class="chip reg"><?= $e(trim((string) ($b['actype'] ?? ''))) ?></span>
                                            <span class="chip muted"><?= $e((string) ($b['capacity'] ?? '')) ?></span>
                                        </td>
                                        <td>
                                            <span class="pb-count"><?= (int) ($b['NoOfPassenger'] ?? count($pax)) ?></span>
                                            <span class="pb-names"><?= $e($paxNames === [] ? '—' : implode(', ', array_slice($paxNames, 0, 3)) . (count($paxNames) > 3 ? ' +' . (count($paxNames) - 3) : '')) ?></span>
                                        </td>
                                        <td><span class="chip pax"><?= $e($billType) ?></span></td>
                                        <td class="r amount"><?= $e($money($b['price'] ?? 0)) ?></td>
                                        <td><span class="chip <?= $cancelled ? 'off' : 'done' ?>"><?= $e($statusLabel) ?></span></td>
                                        <td class="r"><a class="btn-sm" href="<?= $e($url('/operator/bills/' . $ref)) ?>">View</a></td>
                                    </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                        <p class="empty" id="billEmpty" hidden>No bills match your filters.</p>
                    </div>

                    <footer class="table-foot">
                        <span id="billCount">Showing 1–<?= min(15, count($bills)) ?> of <?= count($bills) ?> records</span>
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
