<?php
/**
 * Duty Manager — Shift Sale Approvals Queue (Step 2).
 *
 * Expected variables (provided by DutyManagerController):
 *   @var string $tab                           'waiting' | 'mine' | 'all'
 *   @var array<int, array<string, mixed>> $rows
 *   @var array{waiting: int, mine: int, all: int} $counts
 *   @var float  $waitingTotal
 *   @var int    $approvedToday
 *   @var int    $sentToSync
 *   @var callable $e
 *   @var callable $url
 */

require __DIR__ . '/_helpers.php';

$url           = $url ?? static fn(string $path = '/'): string => $path;
$tab           = in_array((string) ($tab ?? 'waiting'), ['waiting', 'mine', 'all'], true) ? (string) $tab : 'waiting';
$rows          = is_array($rows ?? null) ? $rows : [];
$counts        = is_array($counts ?? null) ? $counts : [];
$waitingCount  = (int) ($counts['waiting'] ?? 0);
$mineCount     = (int) ($counts['mine'] ?? 0);
$allCount      = (int) ($counts['all'] ?? 0);
$waitingTotal  = (float) ($waitingTotal ?? 0.0);
$approvedToday = (int) ($approvedToday ?? 0);
$sentToSync    = (int) ($sentToSync ?? 0);

$tabs = [
    'waiting' => ['Waiting for me', $waitingCount],
    'mine'    => ['Approved by me', $mineCount],
    'all'     => ['All shifts',     $allCount],
];

$fmtDate = static function ($raw): string {
    $raw = trim((string) $raw);
    if ($raw === '') {
        return '—';
    }
    $ts = strtotime($raw);
    return $ts !== false ? date('d M Y', $ts) : $raw;
};

$emptyMessages = [
    'waiting' => ['All caught up', 'No shifts are currently waiting for Duty Manager approval.'],
    'mine'    => ['No approvals yet', 'Shifts you approve as Duty Manager will appear here.'],
    'all'     => ['No shifts found', 'There are no ASA SUP–approved or later shifts to display yet.'],
];
[$emptyTitle, $emptySub] = $emptyMessages[$tab];

$kpiIcons = [
    'clock' => '<circle cx="12" cy="12" r="9"/><path d="M12 7v5l3 2"/>',
    'check' => '<circle cx="12" cy="12" r="9"/><path d="M8 12l3 3 5-6"/>',
    'send'  => '<path d="M22 2L11 13"/><path d="M22 2l-7 20-4-9-9-4 20-7z"/>',
    'cash'  => '<rect x="3" y="6" width="18" height="12" rx="2"/><circle cx="12" cy="12" r="2.5"/>',
];
$kpiIcon = static fn(string $k): string =>
    '<svg class="ic" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">'
    . ($kpiIcons[$k] ?? '') . '</svg>';
?>

<div class="duty-head">
    <div>
        <h2 class="duty-h2">Shift sale approvals</h2>
        <p class="duty-sub">Review shifts signed off by ASA Supervisor, then approve to forward to Sync or send back for revision.</p>
    </div>
</div>

<?= $chain(2) ?>

<section class="stats duty-kpis" aria-label="Approval summary">
    <article class="card stat<?= $waitingCount > 0 ? ' highlight' : '' ?>">
        <div>
            <small>Waiting for your approval</small>
            <strong><?= $waitingCount ?></strong>
            <span class="sub <?= $waitingCount > 0 ? 'warn' : 'muted' ?>">
                <?= $waitingCount === 1 ? '1 shift ready for review' : ($waitingCount > 1 ? $waitingCount . ' shifts ready for review' : 'Queue clear') ?>
            </span>
        </div>
        <span class="tile tone-yellow"><?= $kpiIcon('clock') ?></span>
    </article>

    <article class="card stat">
        <div>
            <small>Approved by you today</small>
            <strong><?= $approvedToday ?></strong>
            <span class="sub green">Step 2 sign-offs today</span>
        </div>
        <span class="tile tone-green"><?= $kpiIcon('check') ?></span>
    </article>

    <article class="card stat">
        <div>
            <small>Sent on to Sync</small>
            <strong><?= $sentToSync ?></strong>
            <span class="sub blue">Completed ERP sync</span>
        </div>
        <span class="tile tone-blue"><?= $kpiIcon('send') ?></span>
    </article>

    <article class="card stat">
        <div>
            <small>Sales waiting (LKR)</small>
            <strong class="kpi-money"><?= $e($money($waitingTotal)) ?></strong>
            <span class="sub muted">Total pending sign-off</span>
        </div>
        <span class="tile tone-orange"><?= $kpiIcon('cash') ?></span>
    </article>
</section>

<section class="card table-card duty-table">
    <div class="duty-tabs" role="tablist" aria-label="Approval queues">
        <?php foreach ($tabs as $key => [$label, $count]): ?>
            <a href="<?= $e($url('/duty/approvals?tab=' . $key)) ?>"
               role="tab"
               aria-selected="<?= $tab === $key ? 'true' : 'false' ?>"
               class="duty-tab<?= $tab === $key ? ' is-active' : '' ?>">
                <span><?= $e($label) ?></span>
                <span class="duty-tab-count"><?= $count ?></span>
            </a>
        <?php endforeach; ?>
    </div>

    <?php if ($rows === []): ?>
        <div class="empty-box">
            <strong><?= $e($emptyTitle) ?></strong>
            <span><?= $e($emptySub) ?></span>
        </div>
    <?php else: ?>
        <div class="table-wrap">
            <table>
                <thead>
                    <tr>
                        <th>Shift</th>
                        <th>Date</th>
                        <th>Type</th>
                        <th class="r">Bills</th>
                        <th class="r">Total (LKR)</th>
                        <th>ASA SUP approved</th>
                        <th>Status</th>
                        <th class="r">Action</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($rows as $r):
                        $sid        = (int) ($r['shift_sale_id'] ?? 0);
                        $saleType   = (string) ($r['sale_type'] ?? 'SYSTEM');
                        $normType   = strtoupper(trim($saleType));
                        $isManual   = $normType === 'MANUAL';
                        $isCombined = $normType === 'COMBINED';
                        $status     = (string) ($r['status'] ?? '');
                        $statusLbl  = (string) ($r['status_label'] ?? '');
                        $canReview  = $status === 'sup_approved';
                        $shiftTitle = trim((string) ($r['type_code'] ?? '') . ' ' . (string) ($r['type_name'] ?? 'Shift'));
                        $bills      = (int) ($r['bill_count'] ?? 0);
                        $cancelled  = (int) ($r['cancelled_count'] ?? 0);

                        if ($isCombined) {
                            $closedBy = trim((string) ($r['closed_by_name'] ?? ''));
                            $reason = trim((string) ($r['manual_reason'] ?? ''));
                            $subline = trim(($closedBy !== '' ? 'Closed by ' . $closedBy : 'System + Manual') . ($reason !== '' ? ' · ' . $reason : ''));
                        } elseif ($isManual) {
                            $reason = trim((string) ($r['manual_reason'] ?? ''));
                            $enteredBy = trim((string) ($r['entered_by_name'] ?? ''));
                            $subline = $reason !== ''
                                ? $reason
                                : ($enteredBy !== '' ? 'Entered by ' . $enteredBy : 'Manual shift entry');
                        } else {
                            $closedBy = trim((string) ($r['closed_by_name'] ?? ''));
                            $subline = $closedBy !== '' ? 'Closed by ' . $closedBy : 'System shift';
                        }

                        $supBy = trim((string) ($r['sup_approved_by_name'] ?? ''));
                        $supAt = $fmtDt($r['sup_approved_at'] ?? '');
                    ?>
                        <tr>
                            <td>
                                <div class="cell-primary">
                                    <strong>#<?= $sid ?> <?= $e($shiftTitle) ?></strong>
                                    <span class="cell-sub"><?= $e($subline) ?></span>
                                </div>
                            </td>
                            <td class="nowrap muted"><?= $e($fmtDate($r['shift_date'] ?? '')) ?></td>
                            <td><?= $typeChip($saleType) ?></td>
                            <td class="r">
                                <span class="mono"><?= $bills ?></span>
                                <?php if ($cancelled > 0): ?>
                                    <span class="cell-sub"><?= $cancelled ?> cancelled</span>
                                <?php endif; ?>
                            </td>
                            <td class="r amount nowrap"><?= $e($money($r['total_sales'] ?? 0)) ?></td>
                            <td>
                                <?php if ($supBy !== ''): ?>
                                    <div class="cell-primary">
                                        <span><?= $e($supBy) ?></span>
                                        <span class="cell-sub"><?= $e($supAt) ?></span>
                                    </div>
                                <?php else: ?>
                                    <span class="muted">—</span>
                                <?php endif; ?>
                            </td>
                            <td><?= $statusChip($status, $statusLbl) ?></td>
                            <td class="r">
                                <a class="duty-btn duty-btn-sm <?= $canReview ? 'duty-btn-primary' : 'duty-btn-outline' ?>"
                                   href="<?= $e($url('/duty/approvals/show?id=' . $sid)) ?>">
                                    <?= $canReview ? 'Review' : 'View' ?>
                                </a>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    <?php endif; ?>
</section>
