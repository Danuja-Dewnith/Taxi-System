<?php
/**
 * Operator: Sale End — Current Shift Summary, Unified Tabbed Close Shift (System + Manual Downtime), & Shift History.
 *
 * @var string $title, $name, $initials, $role, $activeNav, $today, $csrfToken
 * @var int $unread
 * @var array<string, mixed>|null $openShift
 * @var array<string, mixed>|null $liveSummary
 * @var bool $hasAnyShift
 * @var array<int, array<string, mixed>> $shiftTypes
 * @var array<string, mixed>|null $suggestedFirstType
 * @var array<string, mixed>|null $suggestedNextType
 * @var array<int, array<string, mixed>> $recentShifts
 * @var string|null $dbError
 * @var array{type: string, message: string}|null $flash
 * @var callable $e, $url, $asset
 */
$e = $e ?? static fn($v): string => htmlspecialchars((string) $v, ENT_QUOTES, 'UTF-8');
$url = $url ?? static fn(string $path = '/'): string => $path;
$asset = $asset ?? static fn(string $path): string => '/' . ltrim($path, '/');
$csrfToken = $csrfToken ?? '';
$flash = $flash ?? null;
$title = $title ?? 'Sale End';
$name = $name ?? 'Operator';
$initials = $initials ?? 'OP';
$role = $role ?? 'ASA Operator';
$unread = (int) ($unread ?? 0);
$activeNav = $activeNav ?? 'sale';
$openShift = is_array($openShift ?? null) ? $openShift : null;
$liveSummary = is_array($liveSummary ?? null) ? $liveSummary : null;
$hasAnyShift = !empty($hasAnyShift);
$shiftTypes = $shiftTypes ?? [];
$suggestedFirstType = is_array($suggestedFirstType ?? null) ? $suggestedFirstType : null;
$suggestedNextType = is_array($suggestedNextType ?? null) ? $suggestedNextType : null;
$recentShifts = $recentShifts ?? [];
$today = $today ?? date('Y-m-d');
$dbError = $dbError ?? null;

$icons = [
    'bell'   => '<path d="M6 16V11a6 6 0 0 1 12 0v5l2 2H4zM10 21h4"/>',
    'help'   => '<circle cx="12" cy="12" r="9"/><path d="M9.5 9a2.5 2.5 0 1 1 3.5 2.3c-.7.4-1 1-1 1.7M12 17h.01"/>',
    'plus'   => '<path d="M12 5v14M5 12h14"/>',
    'cash'   => '<rect x="2" y="6" width="20" height="12" rx="2"/><circle cx="12" cy="12" r="2.5"/>',
    'bill'   => '<path d="M6 3h12v18l-3-2-3 2-3-2-3 2z"/><path d="M9 8h6M9 12h6"/>',
    'cancel' => '<circle cx="12" cy="12" r="9"/><path d="M8 8l8 8M16 8l-8 8"/>',
    'clock'  => '<circle cx="12" cy="12" r="9"/><path d="M12 7v5l3 2"/>',
    'check'  => '<circle cx="12" cy="12" r="9"/><path d="M8 12l3 3 5-6"/>',
    'search' => '<circle cx="11" cy="11" r="7"/><path d="M21 21l-4.3-4.3"/>',
];
$icon = static function (string $name) use ($icons): string {
    return '<svg class="ic" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">'
        . ($icons[$name] ?? '')
        . '</svg>';
};
$money = static fn($v): string => number_format((float) $v, 2);
$fmtDt = static function (?string $raw): string {
    if ($raw === null || trim($raw) === '') {
        return '—';
    }
    $ts = strtotime($raw);
    return $ts !== false ? date('d M Y, g:i A', $ts) : $raw;
};
$statusChipClass = static function (string $st): string {
    return match ($st) {
        'open'             => 'pax',
        'closed'           => 'pend',
        'sup_approved'     => 'reg',
        'manager_approved' => 'sale',
        'synced'           => 'done',
        default            => 'off',
    };
};

$suggestedFirstId = (int) ($suggestedFirstType['shift_type_id'] ?? 0);
$suggestedNextId = (int) ($suggestedNextType['shift_type_id'] ?? 0);
$openShiftId = (int) ($openShift['shift_sale_id'] ?? 0);
$liveOps = is_array($liveSummary['operators'] ?? null) ? $liveSummary['operators'] : [];
$liveSysTotal = (float) ($liveSummary['total_sales'] ?? 0);
$liveHasSysBills = $liveSummary !== null && (
    $liveSummary['opening_bill_no'] !== null
    || (int) ($liveSummary['bill_count'] ?? 0) > 0
    || (int) ($liveSummary['cancelled_count'] ?? 0) > 0
);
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
</head>
<body>
<div class="shell">

    <?php require __DIR__ . '/partials/sidebar.php'; ?>

    <div class="main">
        <header class="topbar no-search">
            <button class="menu-btn" id="menuBtn" aria-label="Toggle menu">☰</button>
            <div class="title-block">
                <h1>Sale End &amp; Shift Sales</h1>
                <small>Dashboard / Sale End</small>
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
                    <h2>Shift Handover &amp; Sale End</h2>
                    <p>Monitor the live shift and press Close Shift (Sale End) to finalize system sales (plus optional manual downtime sales in the Manual Sale tab) and automatically open the next shift.</p>
                </div>
                <div style="display:flex;gap:10px;flex-wrap:wrap">
                    <?php if ($openShift !== null): ?>
                        <button type="button" class="btn-confirm-yellow" id="btnOpenCloseModal">
                            <?= $icon('check') ?>Close Shift (Sale End)
                        </button>
                    <?php endif; ?>
                </div>
            </div>

            <?php if (!$hasAnyShift && $dbError === null): ?>
                <!-- One-time Bootstrap Card: Start Very First Shift -->
                <section class="card" style="padding:22px;border:1.5px solid #f4ce74;background:#fffdf4">
                    <div style="display:flex;justify-content:space-between;align-items:center;gap:18px;flex-wrap:wrap">
                        <div>
                            <span class="pill-tag" style="margin-bottom:8px;display:inline-block">First-Time Setup</span>
                            <h3 style="margin:0 0 6px;font-size:17px;color:#0b2d4d">Start the Very First Shift</h3>
                            <p class="muted" style="margin:0;font-size:13px;max-width:600px">
                                No shift has been opened yet, so PAX billing is currently paused. Start the first shift below to begin issuing bills — every subsequent shift will open automatically when Sale End is pressed.
                            </p>
                        </div>
                        <form method="post" action="<?= $e($url('/operator/sale-end/start')) ?>" style="display:flex;align-items:flex-end;gap:10px;flex-wrap:wrap">
                            <input type="hidden" name="_token" value="<?= $e($csrfToken) ?>">
                            <label class="field" style="min-width:220px">
                                <span class="lbl">Starting Shift Type</span>
                                <select name="shift_type_id" required>
                                    <?php foreach ($shiftTypes as $st): ?>
                                        <?php $tid = (int) ($st['shift_type_id'] ?? 0); ?>
                                        <option value="<?= $tid ?>"<?= $tid === $suggestedFirstId ? ' selected' : '' ?>>
                                            <?= $e((string) ($st['code'] ?? '')) ?> — <?= $e((string) ($st['name'] ?? '')) ?> (<?= $e(substr((string) ($st['start_time'] ?? ''), 0, 5)) ?>–<?= $e(substr((string) ($st['end_time'] ?? ''), 0, 5)) ?>, <?= (int) ($st['duration_hours'] ?? 0) ?>h)
                                        </option>
                                    <?php endforeach; ?>
                                </select>
                            </label>
                            <button type="submit" class="btn-confirm-yellow" style="height:38px">
                                <?= $icon('check') ?>Start First Shift
                            </button>
                        </form>
                    </div>
                </section>
            <?php elseif ($openShift !== null && $liveSummary !== null): ?>
                <!-- Active Open Shift Banner -->
                <section class="card" style="padding:18px 20px;border:1.5px solid #bddcf4;background:#f4faff">
                    <div style="display:flex;justify-content:space-between;align-items:flex-start;gap:16px;flex-wrap:wrap">
                        <div>
                            <div style="display:flex;align-items:center;gap:8px;flex-wrap:wrap;margin-bottom:6px">
                                <span class="pill-tag mono">Shift #<?= $openShiftId ?></span>
                                <strong style="font-size:16px;color:#0b2d4d">
                                    <?= $e((string) ($openShift['type_code'] ?? '')) ?> · <?= $e((string) ($openShift['type_name'] ?? 'Shift')) ?>
                                </strong>
                                <span class="chip pax">Open · <?= (int) ($openShift['duration_hours'] ?? 0) ?>h</span>
                            </div>
                            <div class="muted" style="font-size:12.5px">
                                Started: <strong class="mono" style="color:#0f172a"><?= $e($fmtDt((string) ($openShift['started_at'] ?? ''))) ?></strong>
                                &nbsp;·&nbsp;
                                Schedule: <span class="mono"><?= $e(substr((string) ($openShift['start_time'] ?? ''), 0, 5)) ?>–<?= $e(substr((string) ($openShift['end_time'] ?? ''), 0, 5)) ?></span>
                                &nbsp;·&nbsp;
                                Bill Range:
                                <strong class="mono" style="color:#0f172a">
                                    <?= $liveSummary['opening_bill_no'] !== null
                                        ? ('#' . (int) $liveSummary['opening_bill_no'] . ' → #' . (int) $liveSummary['closing_bill_no'])
                                        : 'No bills yet' ?>
                                </strong>
                            </div>
                        </div>
                        <div style="text-align:right">
                            <div class="muted" style="font-size:11px;font-weight:700;text-transform:uppercase;letter-spacing:.04em;margin-bottom:4px">Operators on This Shift</div>
                            <div style="display:flex;gap:6px;flex-wrap:wrap;justify-content:flex-end">
                                <?php if ($liveOps === []): ?>
                                    <span class="chip off">Added automatically on first bill</span>
                                <?php else: ?>
                                    <?php foreach ($liveOps as $op): ?>
                                        <span class="chip reg"><?= $e((string) ($op['name'] ?? $op['username'] ?? 'Operator')) ?></span>
                                    <?php endforeach; ?>
                                <?php endif; ?>
                            </div>
                        </div>
                    </div>
                </section>

                <!-- Live Shift KPI Stat Cards -->
                <section class="stats">
                    <article class="card stat highlight">
                        <div>
                            <small>Running System Sales</small>
                            <strong>LKR <?= $e($money($liveSummary['total_sales'] ?? 0)) ?></strong>
                            <span class="sub muted">
                                Cash <?= $e($money($liveSummary['cash_total'] ?? 0)) ?> · Card <?= $e($money($liveSummary['card_total'] ?? 0)) ?>
                            </span>
                        </div>
                        <span class="tile tone-yellow"><?= $icon('cash') ?></span>
                    </article>
                    <article class="card stat">
                        <div>
                            <small>Issued Bills</small>
                            <strong><?= (int) ($liveSummary['bill_count'] ?? 0) ?></strong>
                            <span class="sub blue">Excluding cancelled</span>
                        </div>
                        <span class="tile tone-blue"><?= $icon('bill') ?></span>
                    </article>
                    <article class="card stat">
                        <div>
                            <small>Cancelled Bills</small>
                            <strong><?= (int) ($liveSummary['cancelled_count'] ?? 0) ?></strong>
                            <span class="sub muted">Excluded from totals</span>
                        </div>
                        <span class="tile tone-orange"><?= $icon('cancel') ?></span>
                    </article>
                    <article class="card stat">
                        <div>
                            <small>Next Shift on Close</small>
                            <strong><?= $e($suggestedNextType !== null ? (((string) ($suggestedNextType['code'] ?? '')) . ' · ' . ((string) ($suggestedNextType['name'] ?? ''))) : '—') ?></strong>
                            <span class="sub green">Auto-opens at closing time</span>
                        </div>
                        <span class="tile tone-green"><?= $icon('clock') ?></span>
                    </article>
                </section>
            <?php elseif ($dbError === null): ?>
                <div class="flash-bar is-error" role="alert">
                    No active SYSTEM shift is currently open. Contact an administrator if the previous shift closed without opening the next one.
                </div>
            <?php endif; ?>

            <!-- Recent Shifts History Table -->
            <section class="card table-card">
                <div class="table-head">
                    <div>
                        <h3>Recent Shifts &amp; Manual Sales</h3>
                        <p>Approval flow: <strong>Closed → ASA SUP → Duty Manager → Sync → Synced</strong>. Cancelled bills are excluded from sales totals.</p>
                    </div>
                    <div class="filters">
                        <label class="filter-search">
                            <?= $icon('search') ?>
                            <input type="search" id="shiftSearch" placeholder="Search shift #, type, operator, reason...">
                        </label>
                        <select id="shiftStatusFilter" aria-label="Status filter">
                            <option value="">All Statuses</option>
                            <option value="open">Open</option>
                            <option value="closed">Closed</option>
                            <option value="sup_approved">SUP Approved</option>
                            <option value="manager_approved">Manager Approved</option>
                            <option value="synced">Synced</option>
                        </select>
                    </div>
                </div>

                <div class="table-wrap">
                    <table id="shiftsTable">
                        <thead>
                            <tr>
                                <th>Shift</th>
                                <th>Type &amp; Date</th>
                                <th>Window</th>
                                <th>Bill / Book Range</th>
                                <th>Operators / Source</th>
                                <th>Bills</th>
                                <th>Cash / Card</th>
                                <th class="r">Total (LKR)</th>
                                <th>Status</th>
                            </tr>
                        </thead>
                        <tbody>
                        <?php foreach ($recentShifts as $s): ?>
                            <?php
                            $sid = (int) ($s['shift_sale_id'] ?? 0);
                            $saleType = strtoupper((string) ($s['sale_type'] ?? 'SYSTEM'));
                            $isManual = $saleType === 'MANUAL';
                            $isCombined = $saleType === 'COMBINED';
                            $stKey = (string) ($s['status'] ?? 'open');
                            $ops = is_array($s['operators'] ?? null) ? $s['operators'] : [];
                            $opNames = array_map(static fn(array $o): string => (string) ($o['name'] ?? $o['username'] ?? ''), $ops);
                            $searchBlob = strtolower(implode(' ', [
                                '#' . $sid,
                                $saleType,
                                $isCombined ? 'system manual combined' : '',
                                (string) ($s['type_code'] ?? ''),
                                (string) ($s['type_name'] ?? ''),
                                (string) ($s['shift_date'] ?? ''),
                                (string) ($s['manual_book_no'] ?? ''),
                                (string) ($s['manual_opening_no'] ?? ''),
                                (string) ($s['manual_closing_no'] ?? ''),
                                (string) ($s['manual_reason'] ?? ''),
                                (string) ($s['closed_by_name'] ?? ''),
                                (string) ($s['entered_by_name'] ?? ''),
                                implode(' ', $opNames),
                            ]));
                            $chipClass = $isCombined ? 'comb' : ($isManual ? 'susp' : 'reg');
                            $chipLabel = $isCombined ? 'SYS + MAN' : ($isManual ? 'MANUAL' : 'SYSTEM');
                            ?>
                            <tr data-status="<?= $e($stKey) ?>" data-search="<?= $e($searchBlob) ?>">
                                <td>
                                    <strong class="mono">#<?= $sid ?></strong>
                                    <div style="margin-top:3px">
                                        <span class="chip <?= $chipClass ?>"><?= $chipLabel ?></span>
                                    </div>
                                </td>
                                <td>
                                    <strong><?= $e((string) ($s['type_code'] ?? '')) ?> · <?= $e((string) ($s['type_name'] ?? '')) ?></strong>
                                    <div class="muted mono" style="font-size:11px"><?= $e((string) ($s['shift_date'] ?? '—')) ?></div>
                                </td>
                                <td class="muted" style="font-size:11.5px">
                                    <div class="mono"><?= $e($fmtDt((string) ($s['started_at'] ?? ''))) ?></div>
                                    <div class="mono">→ <?= $s['ended_at'] !== null ? $e($fmtDt((string) $s['ended_at'])) : 'Running' ?></div>
                                </td>
                                <td>
                                    <?php if ($isCombined): ?>
                                        <?php if (!empty($s['opening_bill_no'])): ?>
                                            <div><span class="muted" style="font-size:11px">Sys:</span> <strong class="mono">#<?= (int) $s['opening_bill_no'] ?> → #<?= (int) $s['closing_bill_no'] ?></strong></div>
                                        <?php endif; ?>
                                        <div><span class="muted" style="font-size:11px">Man:</span> <strong class="mono"><?= $e((string) ($s['manual_opening_no'] ?? '—')) ?> → <?= $e((string) ($s['manual_closing_no'] ?? '—')) ?></strong></div>
                                        <?php if (!empty($s['manual_book_no'])): ?>
                                            <div class="muted" style="font-size:11px">Book: <?= $e((string) $s['manual_book_no']) ?></div>
                                        <?php endif; ?>
                                        <?php if (!empty($s['manual_reason'])): ?>
                                            <div class="muted" style="font-size:11px;max-width:200px;white-space:normal"><?= $e((string) $s['manual_reason']) ?></div>
                                        <?php endif; ?>
                                    <?php elseif ($isManual): ?>
                                        <strong class="mono"><?= $e((string) ($s['manual_opening_no'] ?? '—')) ?> → <?= $e((string) ($s['manual_closing_no'] ?? '—')) ?></strong>
                                        <?php if (!empty($s['manual_book_no'])): ?>
                                            <div class="muted" style="font-size:11px">Book: <?= $e((string) $s['manual_book_no']) ?></div>
                                        <?php endif; ?>
                                        <?php if (!empty($s['manual_reason'])): ?>
                                            <div class="muted" style="font-size:11px;max-width:200px;white-space:normal"><?= $e((string) $s['manual_reason']) ?></div>
                                        <?php endif; ?>
                                    <?php elseif (!empty($s['opening_bill_no'])): ?>
                                        <strong class="mono">#<?= (int) $s['opening_bill_no'] ?> → #<?= (int) $s['closing_bill_no'] ?></strong>
                                    <?php else: ?>
                                        <span class="muted">—</span>
                                    <?php endif; ?>
                                </td>
                                <td style="font-size:12px">
                                    <?php if ($isCombined): ?>
                                        <?php if ($opNames !== []): ?>
                                            <div><?= $e(implode(', ', $opNames)) ?></div>
                                        <?php endif; ?>
                                        <div class="muted" style="font-size:11px">Manual by <strong><?= $e((string) ($s['entered_by_name'] ?? '—')) ?></strong></div>
                                    <?php elseif ($isManual): ?>
                                        <span class="muted">Entered by <strong><?= $e((string) ($s['entered_by_name'] ?? '—')) ?></strong></span>
                                    <?php elseif ($opNames !== []): ?>
                                        <?= $e(implode(', ', $opNames)) ?>
                                    <?php else: ?>
                                        <span class="muted">—</span>
                                    <?php endif; ?>
                                </td>
                                <td class="mono">
                                    <strong><?= (int) ($s['bill_count'] ?? 0) ?></strong>
                                    <?php if ($isCombined): ?>
                                        <div class="muted" style="font-size:10.5px">S:<?= (int) ($s['sys_bill_count'] ?? 0) ?> + M:<?= (int) ($s['man_bill_count'] ?? 0) ?></div>
                                    <?php endif; ?>
                                    <?php if ((int) ($s['cancelled_count'] ?? 0) > 0): ?>
                                        <div class="muted" style="font-size:11px"><?= (int) $s['cancelled_count'] ?> cancelled</div>
                                    <?php endif; ?>
                                </td>
                                <td class="muted mono" style="font-size:11.5px">
                                    C: <?= $e($money($s['cash_total'] ?? 0)) ?><br>
                                    D: <?= $e($money($s['card_total'] ?? 0)) ?>
                                </td>
                                <td class="r amount mono">
                                    <strong><?= $e($money($s['total_sales'] ?? 0)) ?></strong>
                                    <?php if ($isCombined): ?>
                                        <div class="muted" style="font-size:10.5px;font-weight:500">
                                            S: <?= $e($money($s['sys_total_sales'] ?? 0)) ?><br>
                                            M: <?= $e($money($s['man_total_sales'] ?? 0)) ?>
                                        </div>
                                    <?php endif; ?>
                                </td>
                                <td>
                                    <span class="chip <?= $statusChipClass($stKey) ?>"><?= $e((string) ($s['status_label'] ?? ucfirst($stKey))) ?></span>
                                    <?php if (!empty($s['closed_by_name'])): ?>
                                        <div class="muted" style="font-size:10.5px;margin-top:3px">Closed: <?= $e((string) $s['closed_by_name']) ?></div>
                                    <?php endif; ?>
                                    <?php if (!empty($s['sup_approved_by_name'])): ?>
                                        <div class="muted" style="font-size:10.5px">SUP: <?= $e((string) $s['sup_approved_by_name']) ?></div>
                                    <?php endif; ?>
                                    <?php if (!empty($s['mgr_approved_by_name'])): ?>
                                        <div class="muted" style="font-size:10.5px">Mgr: <?= $e((string) $s['mgr_approved_by_name']) ?></div>
                                    <?php endif; ?>
                                    <?php if (!empty($s['synced_by_name'])): ?>
                                        <div class="muted" style="font-size:10.5px">Sync: <?= $e((string) $s['synced_by_name']) ?></div>
                                    <?php endif; ?>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                        </tbody>
                    </table>
                    <p class="empty-msg" id="shiftEmpty"<?= $recentShifts !== [] ? ' hidden' : '' ?>>
                        <?= $recentShifts === [] ? 'No shifts recorded yet.' : 'No shifts match your search or filter.' ?>
                    </p>
                </div>
            </section>
        </main>
    </div>
</div>

<!-- ==================== UNIFIED TABBED SALE END MODAL (SYSTEM + MANUAL) ==================== -->
<?php if ($openShift !== null && $liveSummary !== null): ?>
<div class="modal-backdrop" id="closeShiftModal" role="dialog" aria-modal="true" aria-labelledby="closeShiftTitle" hidden>
    <div class="modal modal-lg"
         id="saleEndModalBox"
         data-sys-total="<?= $e(number_format($liveSysTotal, 2, '.', '')) ?>"
         data-has-sys-bills="<?= $liveHasSysBills ? '1' : '0' ?>">
        <header class="modal-head">
            <div>
                <h2 id="closeShiftTitle">Confirm Sale End — Shift #<?= $openShiftId ?></h2>
                <p>Close <strong><?= $e((string) ($openShift['type_code'] ?? '')) ?> · <?= $e((string) ($openShift['type_name'] ?? 'Shift')) ?></strong> (<?= $e((string) ($openShift['shift_date'] ?? $today)) ?>) with System totals, Manual downtime totals, or both combined.</p>
            </div>
            <button type="button" class="modal-close" data-close-modal aria-label="Close popup">&times;</button>
        </header>

        <form method="post" action="<?= $e($url('/operator/sale-end/close')) ?>" id="closeShiftForm" novalidate>
            <input type="hidden" name="_token" value="<?= $e($csrfToken) ?>">
            <input type="hidden" name="shift_sale_id" value="<?= $openShiftId ?>">

            <!-- Modal Tab Bar -->
            <div class="se-tabs" role="tablist" aria-label="Sale End sections">
                <button type="button"
                        class="se-tab is-active"
                        id="seTabBtnSystem"
                        role="tab"
                        aria-selected="true"
                        aria-controls="sePanelSystem"
                        data-se-tab="system">
                    <span>1. System Sale</span>
                    <span class="se-tab-badge mono">LKR <?= $e($money($liveSysTotal)) ?></span>
                </button>
                <button type="button"
                        class="se-tab"
                        id="seTabBtnManual"
                        role="tab"
                        aria-selected="false"
                        aria-controls="sePanelManual"
                        data-se-tab="manual">
                    <span>2. Manual Sale (Downtime)</span>
                    <span class="se-tab-badge mono" id="seManualTabBadge">Optional</span>
                </button>
            </div>

            <div class="modal-body">
                <div class="se-modal-err" id="seModalError" role="alert" hidden></div>

                <!-- TAB 1: SYSTEM SALE -->
                <div id="sePanelSystem" role="tabpanel" aria-labelledby="seTabBtnSystem" style="display:flex;flex-direction:column;gap:14px">
                    <section class="form-card">
                        <div class="confirm-row"><span>Closing Shift</span><strong>#<?= $openShiftId ?> · <?= $e((string) ($openShift['type_code'] ?? '')) ?> <?= $e((string) ($openShift['type_name'] ?? '')) ?> (<?= $e((string) ($openShift['shift_date'] ?? $today)) ?>)</strong></div>
                        <div class="confirm-row"><span>System Bill Range</span><strong class="mono"><?= $liveSummary['opening_bill_no'] !== null ? ('#' . (int) $liveSummary['opening_bill_no'] . ' → #' . (int) $liveSummary['closing_bill_no']) : 'No system bills' ?></strong></div>
                        <div class="confirm-row"><span>System Issued / Cancelled Bills</span><strong class="mono"><?= (int) ($liveSummary['bill_count'] ?? 0) ?> issued · <?= (int) ($liveSummary['cancelled_count'] ?? 0) ?> cancelled</strong></div>
                        <div class="confirm-row"><span>System Cash / Card</span><strong class="mono">LKR <?= $e($money($liveSummary['cash_total'] ?? 0)) ?> / <?= $e($money($liveSummary['card_total'] ?? 0)) ?></strong></div>
                        <div class="confirm-row total"><span>System Sales Subtotal</span><strong class="mono">LKR <?= $e($money($liveSysTotal)) ?></strong></div>
                    </section>

                    <p class="se-tip">
                        Was the system down during part or all of this shift? Open the <strong>2. Manual Sale (Downtime)</strong> tab above to attach paper-book sales to <strong>Shift #<?= $openShiftId ?></strong> before closing.
                    </p>

                    <section class="form-card">
                        <div class="grid2">
                            <label class="field span2">
                                <span class="lbl">Next Shift to Open Automatically <span class="req">*</span></span>
                                <select name="next_shift_type_id" id="seNextShiftType" required>
                                    <?php foreach ($shiftTypes as $st): ?>
                                        <?php $tid = (int) ($st['shift_type_id'] ?? 0); ?>
                                        <option value="<?= $tid ?>"<?= $tid === $suggestedNextId ? ' selected' : '' ?>>
                                            <?= $e((string) ($st['code'] ?? '')) ?> — <?= $e((string) ($st['name'] ?? '')) ?> (<?= $e(substr((string) ($st['start_time'] ?? ''), 0, 5)) ?>–<?= $e(substr((string) ($st['end_time'] ?? ''), 0, 5)) ?>, <?= (int) ($st['duration_hours'] ?? 0) ?>h)
                                        </option>
                                    <?php endforeach; ?>
                                </select>
                            </label>
                            <label class="field span2">
                                <span class="lbl">Closing Remark <span class="opt">(Optional)</span></span>
                                <textarea name="remark" rows="2" maxlength="1000" placeholder="Handover notes, drawer variance notes..."></textarea>
                            </label>
                        </div>
                    </section>
                </div>

                <!-- TAB 2: MANUAL SALE (DOWNTIME) -->
                <div id="sePanelManual" role="tabpanel" aria-labelledby="seTabBtnManual" hidden style="display:flex;flex-direction:column;gap:14px">
                    <label class="se-manual-toggle" id="seManualToggleBox" for="seIncludeManual">
                        <input type="checkbox" name="include_manual" id="seIncludeManual" value="1">
                        <span>
                            <strong>Include Manual Downtime Sales for Shift #<?= $openShiftId ?> (<?= $e((string) ($openShift['type_code'] ?? '')) ?> · <?= $e((string) ($openShift['shift_date'] ?? $today)) ?>)</strong>
                            <small>Check this when paper bills were written during system downtime in this shift. Both System and Manual figures will be saved together under this shift for single-step approval.</small>
                        </span>
                    </label>

                    <div id="seManualFieldsWrap" class="se-manual-fields is-dim" style="display:flex;flex-direction:column;gap:14px">
                        <section class="form-card">
                            <header>
                                <span class="step">01</span>
                                <div class="grow"><h3>Manual Book &amp; Downtime Details</h3></div>
                                <span class="req-note"><span class="req">*</span> Required when included</span>
                            </header>
                            <div class="grid2">
                                <label class="field mono-in">
                                    <span class="lbl">Manual Book No <span class="opt">(Optional)</span></span>
                                    <input type="text" name="manual_book_no" id="msBookNo" maxlength="30" placeholder="e.g. MB-2026-04">
                                </label>
                                <div class="field"></div>
                                <label class="field mono-in">
                                    <span class="lbl">Manual Opening Bill No <span class="req">*</span></span>
                                    <input type="text" name="manual_opening_no" id="msOpenNo" maxlength="30" placeholder="e.g. M00401">
                                </label>
                                <label class="field mono-in">
                                    <span class="lbl">Manual Closing Bill No <span class="req">*</span></span>
                                    <input type="text" name="manual_closing_no" id="msCloseNo" maxlength="30" placeholder="e.g. M00425">
                                </label>
                                <label class="field">
                                    <span class="lbl">Downtime From <span class="opt">(Optional)</span></span>
                                    <input type="datetime-local" name="downtime_from" id="msDownFrom">
                                </label>
                                <label class="field">
                                    <span class="lbl">Downtime To <span class="opt">(Optional)</span></span>
                                    <input type="datetime-local" name="downtime_to" id="msDownTo">
                                </label>
                                <label class="field span2">
                                    <span class="lbl">Downtime / Manual Reason <span class="req">*</span></span>
                                    <input type="text" name="manual_reason" id="msReason" minlength="3" maxlength="255" placeholder="e.g. Power outage / network downtime at Arrival Counter">
                                </label>
                            </div>
                        </section>

                        <section class="form-card">
                            <header>
                                <span class="step">02</span>
                                <div class="grow"><h3>Manual Counts &amp; Sales Totals (LKR)</h3></div>
                            </header>
                            <div class="grid2">
                                <label class="field">
                                    <span class="lbl">Manual Issued Bill Count <span class="req">*</span></span>
                                    <input type="number" name="manual_bill_count" id="msBillCount" min="0" step="1" value="0">
                                </label>
                                <label class="field">
                                    <span class="lbl">Manual Cancelled Bill Count</span>
                                    <input type="number" name="manual_cancelled_count" id="msCancelCount" min="0" step="1" value="0">
                                </label>
                                <label class="field mono-in">
                                    <span class="lbl">Manual Cash Total (LKR) <span class="req">*</span></span>
                                    <input type="number" name="manual_cash_total" id="msCash" min="0" step="0.01" value="0.00">
                                </label>
                                <label class="field mono-in">
                                    <span class="lbl">Manual Card Total (LKR) <span class="req">*</span></span>
                                    <input type="number" name="manual_card_total" id="msCard" min="0" step="0.01" value="0.00">
                                </label>
                                <label class="field span2 mono-in">
                                    <span class="lbl">Manual Subtotal (Auto-Calculated)</span>
                                    <input type="text" id="msTotalDisplay" class="turn-code-display" value="LKR 0.00" readonly>
                                </label>
                            </div>
                        </section>
                    </div>
                </div>
            </div>

            <!-- Combined Grand Total Strip (always visible across both tabs) -->
            <div class="se-grand-bar">
                <div class="se-grand-parts">
                    <span>System: <strong class="mono">LKR <?= $e($money($liveSysTotal)) ?></strong></span>
                    <span>+</span>
                    <span>Manual: <strong class="mono" id="seGrandManual">Not included</strong></span>
                </div>
                <div class="se-grand-total">
                    <span class="chip reg" id="seModeChip">SYSTEM ONLY</span>
                    <span>Total:</span>
                    <strong class="mono" id="seGrandTotal">LKR <?= $e($money($liveSysTotal)) ?></strong>
                </div>
            </div>

            <footer class="modal-foot">
                <button type="button" class="btn-line pill" data-close-modal>Cancel</button>
                <button type="submit" class="btn-confirm-yellow push" id="seSubmitBtn">Confirm Close &amp; Open Next Shift</button>
            </footer>
        </form>
    </div>
</div>
<?php endif; ?>

<script src="<?= $e($asset('assets/js/operator.js')) ?>" defer></script>
<script src="<?= $e($asset('assets/js/operator-sale-end.js')) ?>" defer></script>
</body>
</html>
