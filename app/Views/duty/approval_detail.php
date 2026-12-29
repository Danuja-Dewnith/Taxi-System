<?php
/**
 * Duty Manager — Single Shift Sale Approval Detail (Step 2).
 *
 * Expected variables (provided by DutyManagerController):
 *   @var array<string, mixed> $sale
 *   @var array<int, array<string, mixed>> $operators
 *   @var bool   $isOwn
 *   @var bool   $canAct
 *   @var string $csrfToken
 *   @var callable $e
 *   @var callable $url
 */

require __DIR__ . '/_helpers.php';

$url       = $url ?? static fn(string $path = '/'): string => $path;
$sale      = is_array($sale ?? null) ? $sale : [];
$operators = is_array($operators ?? null) ? $operators : [];
$isOwn     = (bool) ($isOwn ?? false);
$canAct    = (bool) ($canAct ?? false);
$csrfToken = (string) ($csrfToken ?? '');

$sid        = (int) ($sale['shift_sale_id'] ?? 0);
$saleType   = (string) ($sale['sale_type'] ?? 'SYSTEM');
$normType   = strtoupper(trim($saleType));
$isManual   = $normType === 'MANUAL';
$isCombined = $normType === 'COMBINED';
$hasManual  = $isManual || $isCombined;
$status     = (string) ($sale['status'] ?? '');
$statusLbl  = (string) ($sale['status_label'] ?? '');
$typeLabel  = trim((string) ($sale['type_code'] ?? '') . ' ' . (string) ($sale['type_name'] ?? 'Shift'));
$duration   = (int) ($sale['duration_hours'] ?? 0);
$opCount    = count($operators);
$remarkText = trim((string) ($sale['remark'] ?? ''));

$shiftDateRaw = trim((string) ($sale['shift_date'] ?? ''));
$shiftDateFmt = ($shiftDateRaw !== '' && ($ts = strtotime($shiftDateRaw)) !== false)
    ? date('d M Y', $ts)
    : ($shiftDateRaw !== '' ? $shiftDateRaw : '—');

$step = match ($status) {
    'sup_approved'     => 2,
    'manager_approved' => 3,
    'synced'           => 4,
    default            => 1,
};

$totals = [
    ['Total sales', 'LKR ' . $money($sale['total_sales'] ?? 0),   true],
    ['Bills',       (string) (int) ($sale['bill_count'] ?? 0),    false],
    ['Cancelled',   (string) (int) ($sale['cancelled_count'] ?? 0), false],
    ['Cash',        'LKR ' . $money($sale['cash_total'] ?? 0),    false],
    ['Card',        'LKR ' . $money($sale['card_total'] ?? 0),    false],
];

$enteredBy = trim((string) ($sale['entered_by_name'] ?? ''));
$closedBy  = trim((string) ($sale['closed_by_name'] ?? ''));
$supBy     = trim((string) ($sale['sup_approved_by_name'] ?? ''));
$mgrBy     = trim((string) ($sale['mgr_approved_by_name'] ?? ''));
$syncBy    = trim((string) ($sale['synced_by_name'] ?? ''));

$history = [
    [
        $isCombined ? 'Shift closed (System + Manual)' : ($isManual ? 'Manual entry' : 'Shift closed'),
        $isManual
            ? (($enteredBy !== '' ? $enteredBy : '—') . ' · ' . $fmtDt($sale['entered_at'] ?? ''))
            : ($status === 'open'
                ? 'In progress'
                : (($closedBy !== '' ? $closedBy : '—') . ' · ' . $fmtDt($sale['ended_at'] ?? ''))),
        $status !== 'open' ? 'done' : 'current',
    ],
    [
        'ASA SUP approved',
        $supBy !== ''
            ? ($supBy . ' · ' . $fmtDt($sale['sup_approved_at'] ?? ''))
            : ($status === 'closed' ? 'Waiting for ASA SUP' : 'Not yet'),
        ($supBy !== '' || in_array($status, ['sup_approved', 'manager_approved', 'synced'], true))
            ? 'done'
            : ($status === 'closed' ? 'current' : 'pending'),
    ],
    [
        'Duty Manager approval',
        $mgrBy !== ''
            ? ($mgrBy . ' · ' . $fmtDt($sale['mgr_approved_at'] ?? ''))
            : ($status === 'sup_approved' ? 'Waiting for you' : 'Not yet'),
        ($mgrBy !== '' || in_array($status, ['manager_approved', 'synced'], true))
            ? 'done'
            : ($status === 'sup_approved' ? 'current' : 'pending'),
    ],
    [
        'Sync to ERP',
        $syncBy !== ''
            ? ($syncBy . ' · ' . $fmtDt($sale['synced_at'] ?? ''))
            : ($status === 'manager_approved' ? 'Waiting for Sync officer' : 'Not yet'),
        ($syncBy !== '' || $status === 'synced')
            ? 'done'
            : ($status === 'manager_approved' ? 'current' : 'pending'),
    ],
];
?>

<div class="detail-nav">
    <a class="back-link" href="<?= $e($url('/duty/approvals')) ?>">&larr; Back to approvals</a>
</div>

<header class="detail-header">
    <div class="detail-title-row">
        <h2 class="duty-h2">Shift #<?= $sid ?> &middot; <?= $e($typeLabel) ?>, <?= $e($shiftDateFmt) ?></h2>
        <div class="detail-chips">
            <?= $typeChip($saleType) ?>
            <?= $statusChip($status, $statusLbl) ?>
        </div>
    </div>
    <p class="duty-sub detail-meta">
        <?= $e($fmtDt($sale['started_at'] ?? '')) ?>
        &rarr;
        <?= !empty($sale['ended_at']) ? $e($fmtDt($sale['ended_at'])) : 'In progress' ?>
        <?php if ($duration > 0): ?>
            &middot; <?= $duration ?> <?= $duration === 1 ? 'hour' : 'hours' ?>
        <?php endif; ?>
        <?php if ($isCombined): ?>
            &middot; System + Manual<?= $enteredBy !== '' ? ' (manual by ' . $e($enteredBy) . ')' : '' ?>
        <?php elseif ($isManual): ?>
            &middot; Manual entry<?= $enteredBy !== '' ? ' by ' . $e($enteredBy) : '' ?>
        <?php else: ?>
            &middot; <?= $opCount ?> <?= $opCount === 1 ? 'operator' : 'operators' ?>
        <?php endif; ?>
    </p>
</header>

<?= $chain($step) ?>

<div class="duty-detail-grid">
    <div class="duty-col-main">

        <section class="card duty-card">
            <div class="card-section-head">
                <h3>Totals</h3>
                <span class="muted">Verified figures recorded for this shift</span>
            </div>

            <div class="totals-grid">
                <?php foreach ($totals as [$label, $value, $highlight]): ?>
                    <div class="total-tile<?= $highlight ? ' is-highlight' : '' ?>">
                        <span><?= $e($label) ?></span>
                        <strong><?= $e($value) ?></strong>
                    </div>
                <?php endforeach; ?>
            </div>

            <div class="bill-footer">
                <?php if (!$isManual && !empty($sale['opening_bill_no'])): ?>
                    <div class="bill-range-row"<?= $isCombined ? ' style="margin-bottom:12px"' : '' ?>>
                        <span><span class="muted">System bill range</span> <strong>#<?= (int) $sale['opening_bill_no'] ?> &rarr; #<?= (int) ($sale['closing_bill_no'] ?? $sale['opening_bill_no']) ?></strong></span>
                        <span class="muted">
                            <?= (int) ($sale['sys_bill_count'] ?? $sale['bill_count'] ?? 0) ?> system bills
                            &middot;
                            <?= (int) ($sale['sys_cancelled_count'] ?? $sale['cancelled_count'] ?? 0) ?> cancelled
                        </span>
                    </div>
                <?php elseif (!$hasManual): ?>
                    <p class="muted">No bills recorded in this shift.</p>
                <?php endif; ?>

                <?php if ($hasManual): ?>
                    <div class="manual-box">
                        <div class="manual-box-grid">
                            <div>
                                <small>Paper bill range</small>
                                <strong>
                                    <?= $e($sale['manual_opening_no'] ?? '—') ?>
                                    &rarr;
                                    <?= $e($sale['manual_closing_no'] ?? '—') ?>
                                </strong>
                            </div>
                            <?php if (!empty($sale['manual_book_no'])): ?>
                                <div>
                                    <small>Receipt book</small>
                                    <strong><?= $e($sale['manual_book_no']) ?></strong>
                                </div>
                            <?php endif; ?>
                            <div>
                                <small>Entered by</small>
                                <strong><?= $e($enteredBy !== '' ? $enteredBy : '—') ?></strong>
                            </div>
                            <?php if (!empty($sale['downtime_from']) || !empty($sale['downtime_to'])): ?>
                                <div>
                                    <small>System downtime</small>
                                    <strong>
                                        <?= $e($fmtDt($sale['downtime_from'] ?? '')) ?>
                                        &rarr;
                                        <?= $e($fmtDt($sale['downtime_to'] ?? '')) ?>
                                    </strong>
                                </div>
                            <?php endif; ?>
                        </div>
                        <div class="manual-reason">
                            <small>Reason for manual entry</small>
                            <p><?= $e(trim((string) ($sale['manual_reason'] ?? '')) ?: '—') ?></p>
                        </div>
                    </div>
                <?php endif; ?>
            </div>
        </section>

        <?php if ($isCombined): ?>
            <section class="card duty-card duty-table-compact">
                <div class="card-section-head">
                    <h3>System vs. Manual Breakdown</h3>
                    <span class="muted">Separate verification totals combined into this shift</span>
                </div>
                <div class="table-wrap">
                    <table>
                        <thead>
                            <tr>
                                <th>Source</th>
                                <th class="r">Bills</th>
                                <th class="r">Cash</th>
                                <th class="r">Card</th>
                                <th class="r">Total (LKR)</th>
                            </tr>
                        </thead>
                        <tbody>
                            <tr>
                                <td><span class="chip chip-system">System</span></td>
                                <td class="r mono"><?= (int) ($sale['sys_bill_count'] ?? 0) ?></td>
                                <td class="r mono"><?= $e($money($sale['sys_cash_total'] ?? 0)) ?></td>
                                <td class="r mono"><?= $e($money($sale['sys_card_total'] ?? 0)) ?></td>
                                <td class="r amount nowrap"><?= $e($money($sale['sys_total_sales'] ?? 0)) ?></td>
                            </tr>
                            <tr>
                                <td><span class="chip chip-manual">Manual</span></td>
                                <td class="r mono"><?= (int) ($sale['man_bill_count'] ?? 0) ?></td>
                                <td class="r mono"><?= $e($money($sale['man_cash_total'] ?? 0)) ?></td>
                                <td class="r mono"><?= $e($money($sale['man_card_total'] ?? 0)) ?></td>
                                <td class="r amount nowrap"><?= $e($money($sale['man_total_sales'] ?? 0)) ?></td>
                            </tr>
                        </tbody>
                    </table>
                </div>
            </section>
        <?php endif; ?>

        <?php if (!$isManual): ?>
            <section class="card duty-card duty-table-compact">
                <div class="card-section-head">
                    <h3>Operators on this shift</h3>
                    <span class="muted">Per-operator bill volume and sales breakdown</span>
                </div>

                <?php if ($operators === []): ?>
                    <div class="empty-box">
                        <strong>No operators recorded</strong>
                        <span>No counter operators were linked to this shift.</span>
                    </div>
                <?php else: ?>
                    <div class="table-wrap">
                        <table>
                            <thead>
                                <tr>
                                    <th>Operator</th>
                                    <th>Joined</th>
                                    <th class="r">Bills</th>
                                    <th class="r">Sales (LKR)</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php foreach ($operators as $op):
                                    $opName = trim((string) ($op['name'] ?? ''));
                                    $opUser = trim((string) ($op['username'] ?? ''));
                                ?>
                                    <tr>
                                        <td>
                                            <div class="cell-primary">
                                                <strong><?= $e($opName !== '' ? $opName : ($opUser !== '' ? $opUser : 'Operator')) ?></strong>
                                                <?php if ($opUser !== ''): ?>
                                                    <span class="cell-sub"><?= $e($opUser) ?></span>
                                                <?php endif; ?>
                                            </div>
                                        </td>
                                        <td class="muted nowrap"><?= $e($fmtDt($op['joined_at'] ?? '')) ?></td>
                                        <td class="r mono"><?= (int) ($op['bill_count'] ?? 0) ?></td>
                                        <td class="r amount nowrap"><?= $e($money($op['total_sales'] ?? 0)) ?></td>
                                    </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                <?php endif; ?>
            </section>
        <?php endif; ?>

        <?php if ($remarkText !== ''): ?>
            <section class="card duty-card">
                <div class="card-section-head">
                    <h3>Remarks</h3>
                </div>
                <p class="remark-body"><?= $e($remarkText) ?></p>
            </section>
        <?php endif; ?>

    </div>

    <div class="duty-col-side">

        <section class="card duty-card">
            <div class="card-section-head">
                <h3>Your approval</h3>
            </div>

            <?php if ($canAct): ?>
                <p class="muted action-intro">Verify the totals, bill range, and ASA SUP sign-off before approving or sending back.</p>

                <form method="post" action="<?= $e($url('/duty/approvals/approve')) ?>" class="duty-form">
                    <input type="hidden" name="_token" value="<?= $e($csrfToken) ?>">
                    <input type="hidden" name="id" value="<?= $sid ?>">
                    <div class="duty-field">
                        <label for="approveRemark">Remark <span class="opt">(optional)</span></label>
                        <textarea id="approveRemark"
                                  name="remark"
                                  class="duty-textarea"
                                  rows="3"
                                  maxlength="1000"
                                  placeholder="Optional note for Sync / audit trail..."></textarea>
                    </div>
                    <button type="submit" class="duty-btn duty-btn-primary duty-btn-block">Approve (step 2)</button>
                </form>

                <hr class="duty-sep">

                <form method="post" action="<?= $e($url('/duty/approvals/send-back')) ?>" class="duty-form">
                    <input type="hidden" name="_token" value="<?= $e($csrfToken) ?>">
                    <input type="hidden" name="id" value="<?= $sid ?>">
                    <div class="duty-field">
                        <label for="sendBackReason">Send back reason <span class="req">*</span></label>
                        <textarea id="sendBackReason"
                                  name="reason"
                                  class="duty-textarea"
                                  rows="2"
                                  maxlength="255"
                                  required
                                  placeholder="Describe what ASA SUP should verify or correct..."></textarea>
                    </div>
                    <button type="submit" class="duty-btn duty-btn-danger duty-btn-block">Send back to ASA SUP</button>
                </form>

            <?php elseif ($status === 'sup_approved' && $isOwn): ?>
                <div class="duty-notice is-warn" role="status">
                    <strong>Separation of duties</strong>
                    <p>You cannot approve or send back a shift that you closed, entered, or previously approved. Another Duty Manager must review this shift.</p>
                </div>

            <?php elseif ($status === 'manager_approved'): ?>
                <div class="duty-notice is-info" role="status">
                    <strong>Already approved</strong>
                    <p>
                        Approved by <?= $e($mgrBy !== '' ? $mgrBy : 'Duty Manager') ?>
                        <?php if (!empty($sale['mgr_approved_at'])): ?>
                            on <?= $e($fmtDt($sale['mgr_approved_at'])) ?>
                        <?php endif; ?>.
                        Waiting for the ERP Sync officer (Step 3).
                    </p>
                </div>

            <?php elseif ($status === 'synced'): ?>
                <div class="duty-notice is-success" role="status">
                    <strong>Synced to ERP</strong>
                    <p>
                        Completed by <?= $e($syncBy !== '' ? $syncBy : 'Sync officer') ?>
                        <?php if (!empty($sale['synced_at'])): ?>
                            on <?= $e($fmtDt($sale['synced_at'])) ?>
                        <?php endif; ?>.
                    </p>
                </div>

            <?php else: ?>
                <div class="duty-notice" role="status">
                    <strong>No action required</strong>
                    <p>This shift is currently <strong><?= $e($statusLbl !== '' ? $statusLbl : $status) ?></strong> and is not waiting for Duty Manager approval.</p>
                </div>
            <?php endif; ?>
        </section>

        <section class="card duty-card">
            <div class="card-section-head">
                <h3>Approval history</h3>
            </div>
            <ol class="duty-timeline">
                <?php foreach ($history as [$stepTitle, $stepMeta, $stepState]): ?>
                    <li class="timeline-step is-<?= $e($stepState) ?>">
                        <span class="tl-marker" aria-hidden="true">
                            <span class="tl-dot"></span>
                            <span class="tl-line"></span>
                        </span>
                        <div class="tl-body">
                            <strong><?= $e($stepTitle) ?></strong>
                            <span><?= $e($stepMeta) ?></span>
                        </div>
                    </li>
                <?php endforeach; ?>
            </ol>
        </section>

    </div>
</div>
