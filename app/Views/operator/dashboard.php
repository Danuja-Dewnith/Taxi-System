<?php
/**
 * Operator Dashboard view.
 *
 * @var array $stats, $bills, $chart, $activity, $revenue
 * @var array<int, string> $dateOptions
 * @var string $csrfToken
 * @var array{type: string, message: string}|null $flash
 * @var callable $e
 * @var callable $url
 * @var callable $asset
 */
$e = $e ?? static fn($v): string => htmlspecialchars((string) $v, ENT_QUOTES, 'UTF-8');
$url = $url ?? static fn(string $path = '/'): string => $path;
$asset = $asset ?? static fn(string $path): string => '/' . ltrim($path, '/');
$csrfToken = $csrfToken ?? '';
$flash = $flash ?? null;
$dateOptions = $dateOptions ?? [];

$icons = [
    'file'  => '<path d="M14 3H7a2 2 0 0 0-2 2v14a2 2 0 0 0 2 2h10a2 2 0 0 0 2-2V8z"/><path d="M14 3v5h5M9 13h6M9 17h6"/>',
    'cal'   => '<rect x="4" y="5" width="16" height="15" rx="2"/><path d="M8 3v4M16 3v4M4 10h16"/>',
    'clip'  => '<rect x="6" y="4" width="12" height="17" rx="2"/><path d="M9 4V3h6v1M9 11h6M9 15h4"/>',
    'cash'  => '<rect x="3" y="6" width="18" height="12" rx="2"/><circle cx="12" cy="12" r="2.5"/>',
    'bill'  => '<path d="M6 3h12v18l-3-2-3 2-3-2-3 2z"/><path d="M9 8h6M9 12h6"/>',
    'reg'   => '<rect x="5" y="3" width="14" height="18" rx="2"/><path d="M9 8h6M9 12h6M9 16h3"/>',
    'sale'  => '<path d="M3 21h18M5 21V9l7-5 7 5v12M9 21v-6h6v6"/>',
    'car'   => '<path d="M5 16l1.5-5A2 2 0 0 1 8.4 9.6h7.2a2 2 0 0 1 1.9 1.4L19 16M3 16h18v3H3zM7 19v1.5M17 19v1.5"/>',
    'dash'  => '<rect x="3" y="3" width="7" height="9" rx="1"/><rect x="14" y="3" width="7" height="5" rx="1"/><rect x="14" y="12" width="7" height="9" rx="1"/><rect x="3" y="16" width="7" height="5" rx="1"/>',
    'hist'  => '<path d="M3 12a9 9 0 1 0 3-6.7L3 8"/><path d="M3 3v5h5M12 7v5l3 2"/>',
    'chart' => '<path d="M4 20V10M10 20V4M16 20v-7M22 20H2"/>',
    'bell'  => '<path d="M6 16V11a6 6 0 0 1 12 0v5l2 2H4zM10 21h4"/>',
    'help'  => '<circle cx="12" cy="12" r="9"/><path d="M9.5 9a2.5 2.5 0 1 1 3.5 2.3c-.7.4-1 1-1 1.7M12 17h.01"/>',
    'user'  => '<circle cx="12" cy="8" r="4"/><path d="M4 21a8 8 0 0 1 16 0"/>',
    'out'   => '<path d="M9 21H5a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h4M16 17l5-5-5-5M21 12H9"/>',
    'search'=> '<circle cx="11" cy="11" r="7"/><path d="M21 21l-4.3-4.3"/>',
    'check' => '<circle cx="12" cy="12" r="9"/><path d="M8 12l3 3 5-6"/>',
    'clock' => '<circle cx="12" cy="12" r="9"/><path d="M12 7v5l3 2"/>',
    'plus'  => '<path d="M12 5v14M5 12h14"/>',
];
$icon = static function (string $name) use ($icons): string {
    return '<svg class="ic" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">' . ($icons[$name] ?? '') . '</svg>';
};
$typeClass   = ['PAX Bill' => 'pax', 'Registration' => 'reg', 'Sale End' => 'sale'];
$statusClass = ['Completed' => 'done', 'Pending' => 'pend', 'Recorded' => 'rec'];
$activeNav   = 'dashboard';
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
</head>
<body>
<div class="shell">

    <!-- Sidebar -->
    <?php require __DIR__ . '/partials/sidebar.php'; ?>

    <div class="main">
        <!-- Top bar -->
        <header class="topbar">
            <button class="menu-btn" id="menuBtn" aria-label="Toggle menu">☰</button>
            <h1 class="page-title"><?= $e($title) ?></h1>
            <label class="global-search">
                <?= $icon('search') ?>
                <input type="search" placeholder="Search bill ID, PAX reference, or operation..." aria-label="Global search">
            </label>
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
                <div class="flash-bar <?= ($flash['type'] ?? '') === 'error' ? 'is-error' : 'is-info' ?>" role="status">
                    <?= $e($flash['message']) ?>
                </div>
            <?php endif; ?>
            <!-- Welcome -->
            <section class="card welcome">
                <div>
                    <h2><?= $e($greeting) ?>, <?= $e($firstName) ?>!</h2>
                    <p>Welcome to your AASL Taxi Go operations workspace. Manage passenger billing, registrations and sale-end activities from one place.</p>
                </div>
                <div class="pills">
                    <span class="pill"><?= $icon('cal') ?><?= $e($today) ?></span>
                    <span class="pill"><?= $icon('clock') ?><?= $e($time) ?></span>
                    <span class="pill"><?= $icon('check') ?><?= $e($role) ?></span>
                </div>
            </section>

            <!-- Live Turn & Special Turn Card (removable) -->
            <?php require __DIR__ . '/partials/live_turn_card.php'; ?>

            <!-- Quick actions -->
            <section class="actions">
                <article class="action-card yellow">
                    <header><span class="tile"><?= $icon('bill') ?></span><span class="tag">Primary Billing</span></header>
                    <h3>Issue Bill to PAX</h3>
                    <p>Create and issue a bill for a passenger quickly and accurately.</p>
                    <a href="<?= $e($url('/operator/pax-bill/create')) ?>" class="btn btn-yellow">Create PAX Bill <span>→</span></a>
                </article>
                <article class="action-card blue">
                    <header><span class="tile"><?= $icon('reg') ?></span><span class="tag">Operations</span></header>
                    <h3>Vehicle Registration</h3>
                    <p>Register, view, and edit owners, drivers, and vehicles in one place.</p>
                    <a href="<?= $e($url('/operator/vehicle-reg')) ?>" class="btn btn-blue">Open Registration <span>→</span></a>
                </article>
                <article class="action-card navy">
                    <header><span class="tile"><?= $icon('sale') ?></span><span class="tag">Settlement</span></header>
                    <h3>Sale End</h3>
                    <p>Manage sale-end operations and complete the relevant billing process.</p>
                    <a href="<?= $e($url('/operator/sale-end')) ?>" class="btn btn-navy">Open Sale End <span>→</span></a>
                </article>
            </section>

            <!-- Stats -->
            <section class="stats">
                <?php foreach ($stats as $s): ?>
                    <article class="card stat">
                        <div>
                            <small><?= $e($s['label']) ?></small>
                            <strong><?= $e($s['value']) ?></strong>
                            <span class="sub <?= $e($s['subTone']) ?>"><?= $e($s['sub']) ?></span>
                        </div>
                        <span class="tile tone-<?= $e($s['tone']) ?>"><?= $icon($s['icon']) ?></span>
                    </article>
                <?php endforeach; ?>
            </section>

            <!-- Recent billing -->
            <section class="card table-card">
                <div class="table-head">
                    <div>
                        <h3>Recent Billing Activities</h3>
                        <p>Monitor PAX bills, registration billing, and sale-end transactions.</p>
                    </div>
                    <div class="filters">
                        <label class="filter-search"><?= $icon('search') ?><input type="search" id="billSearch" placeholder="Search Bill ID or PAX..."></label>
                        <select id="dateFilter" aria-label="Date filter">
                            <option value="">All Dates</option>
                            <?php foreach ($dateOptions as $optDate): ?>
                                <option value="<?= $e($optDate) ?>"><?= $e($optDate) ?></option>
                            <?php endforeach; ?>
                        </select>
                        <select id="opFilter" aria-label="Operation filter"><option value="">All Operations</option><option>PAX Bill</option><option>Registration</option><option>Sale End</option></select>
                        <select id="statusFilter" aria-label="Status filter"><option value="">All Statuses</option><option>Completed</option><option>Pending</option></select>
                        <a href="<?= $e($url('/operator/bills')) ?>" class="link">View All</a>
                    </div>
                </div>

                <div class="table-wrap">
                    <table id="billTable">
                        <thead>
                            <tr><th>Bill ID</th><th>PAX / Customer Reference</th><th>Operation Type</th><th>Date &amp; Time</th><th class="r">Amount (LKR)</th><th>Status</th><th class="r">Action</th></tr>
                        </thead>
                        <tbody>
                        <?php foreach ($bills as [$id, $ref, $type, $when, $amount, $status]): ?>
                            <tr data-type="<?= $e($type) ?>" data-status="<?= $e($status) ?>" data-date="<?= $e(substr($when, 0, 11)) ?>">
                                <td class="mono"><?= $e($id) ?></td>
                                <td><?= $e($ref) ?></td>
                                <td><span class="chip <?= $typeClass[$type] ?? '' ?>"><?= $e($type) ?></span></td>
                                <td class="muted"><?= $e($when) ?></td>
                                <td class="r amount">LKR <?= number_format((float)$amount, 2) ?></td>
                                <td><span class="chip <?= $statusClass[$status] ?? '' ?>"><?= $e($status) ?></span></td>
                                <td class="r"><a class="link" href="<?= $e($url('/operator/bills/' . $id)) ?>">View Details</a></td>
                            </tr>
                        <?php endforeach; ?>
                        </tbody>
                    </table>
                    <p class="empty" id="billEmpty" hidden>No bills match your filters. Clear a filter to see more.</p>
                </div>

                <footer class="table-foot">
                    <span id="billCount">Showing 1–5 of <?= count($bills) ?> records</span>
                    <div class="pager" id="pager"></div>
                </footer>
            </section>

            <!-- Analytics + activity -->
            <section class="bottom">
                <article class="card analytics">
                    <header>
                        <div><h3>Revenue Analytics</h3><p>Daily billing performance across PAX Bills, Registration, and Sale End.</p></div>
                        <ul class="legend"><li><i class="d yellow"></i>PAX Billing</li><li><i class="d blue"></i>Registration &amp; Sale End</li></ul>
                    </header>
                    <div class="rev-boxes">
                        <div><small>Today's Revenue</small><strong><?= $e($revenue['today']) ?></strong></div>
                        <div><small>Weekly Revenue</small><strong><?= $e($revenue['week']) ?></strong></div>
                        <div><small>Monthly Revenue</small><strong><?= $e($revenue['month']) ?></strong></div>
                    </div>
                    <div class="bars" role="img" aria-label="Daily revenue bar chart">
                        <?php foreach ($chart as [$day, $a, $b]): ?>
                            <div class="bar-group">
                                <div class="pair">
                                    <span class="bar yellow" style="height:<?= (int)$a ?>%" title="PAX Billing"></span>
                                    <span class="bar blue" style="height:<?= (int)$b ?>%" title="Registration &amp; Sale End"></span>
                                </div>
                                <small class="<?= $day === 'Today' ? 'now' : '' ?>"><?= $e($day) ?></small>
                            </div>
                        <?php endforeach; ?>
                    </div>
                </article>

                <article class="card feed">
                    <header><h3>Activity Feed</h3><span class="live">Live</span></header>
                    <ul>
                        <?php foreach ($activity as [$text, $when, $status, $color]): ?>
                            <li>
                                <i class="d <?= $e($color) ?>"></i>
                                <div><strong><?= $e($text) ?></strong><small><?= $e($when) ?></small></div>
                                <span class="chip <?= $statusClass[$status] ?? '' ?>"><?= $e($status) ?></span>
                            </li>
                        <?php endforeach; ?>
                    </ul>
                </article>
            </section>
        </main>
    </div>
</div>
<script src="<?= $e($asset('assets/js/operator.js')) ?>" defer></script>
</body>
</html>