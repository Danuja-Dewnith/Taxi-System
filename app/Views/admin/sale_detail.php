<?php
/**
 * Single shift sale detail + approval action.
 *
 * @var array<string, mixed> $shift
 * @var array<int, array<string, mixed>> $operators
 * @var array<string, mixed>|null $stepConfig
 * @var bool $isOwn
 * @var bool $canApprove
 * @var string $csrfToken
 * @var callable $url
 * @var callable $asset
 */
require_once __DIR__ . '/partials/Helpers.php';

$sid = (int) ($shift['shift_sale_id'] ?? 0);
$saleType = strtoupper((string) ($shift['sale_type'] ?? 'SYSTEM'));
$manual = $saleType === 'MANUAL';
$combined = $saleType === 'COMBINED';
$hasManual = $manual || $combined;
$typeLabel = trim(($shift['type_code'] ?? '') . ' ' . ($shift['type_name'] ?? ''));

$pageTitle = 'Sale detail';
$active    = 'sale-approvals';
$heading   = 'Sale Approvals';
$crumb     = 'Admin / Sale Approvals / Shift #' . $sid;
$mainClass = 'page gap-20';

$totals = [
    ['Total sales', 'LKR ' . money($shift['total_sales'] ?? 0), true],
    ['Bills', (string) (int) ($shift['bill_count'] ?? 0), false],
    ['Cancelled', (string) (int) ($shift['cancelled_count'] ?? 0), false],
    ['Cash', 'LKR ' . money($shift['cash_total'] ?? 0), false],
    ['Card', 'LKR ' . money($shift['card_total'] ?? 0), false],
];

$status = (string) ($shift['status'] ?? '');
$history = [
    [$combined ? 'Shift closed (System + Manual)' : ($manual ? 'Manual entry' : ($status === 'open' ? 'Shift open' : 'Shift closed')),
        $manual
            ? (($shift['entered_by_name'] ?? '—') . ' · ' . fmt_dt($shift['entered_at'] ?? ''))
            : ($status === 'open' ? 'In progress' : (($shift['closed_by_name'] ?? $shift['entered_by_name'] ?? '—') . ' · ' . fmt_dt($shift['ended_at'] ?? ''))),
        $status !== 'open' ? 'done' : 'current'],
    ['ASA SUP approval', !empty($shift['sup_approved_by_name']) ? $shift['sup_approved_by_name'] . ' · ' . fmt_dt($shift['sup_approved_at'] ?? '') : ($status === 'closed' ? 'Waiting' : 'Not yet'), !empty($shift['sup_approved_by']) ? 'done' : ($status === 'closed' ? 'current' : 'pending')],
    ['Duty Manager approval', !empty($shift['mgr_approved_by_name']) ? $shift['mgr_approved_by_name'] . ' · ' . fmt_dt($shift['mgr_approved_at'] ?? '') : ($status === 'sup_approved' ? 'Waiting' : 'Not yet'), !empty($shift['mgr_approved_by']) ? 'done' : ($status === 'sup_approved' ? 'current' : 'pending')],
    ['Sync to ERP', !empty($shift['synced_by_name']) ? $shift['synced_by_name'] . ' · ' . fmt_dt($shift['synced_at'] ?? '') : ($status === 'manager_approved' ? 'Waiting' : 'Not yet'), !empty($shift['synced_by']) ? 'done' : ($status === 'manager_approved' ? 'current' : 'pending')],
];

require __DIR__ . '/partials/LayoutStart.php';
?>
      <a class="back-link" href="<?= e($url('/admin/sale-approvals')) ?>">&larr; Back to sale approvals</a>
      <div class="detail-head">
        <h2 class="page-title" style="margin:0">Shift #<?= $sid ?> · <?= e($typeLabel) ?>, <?= e($shift['shift_date'] ?? '') ?></h2>
        <?= chip($combined ? 'System + Manual' : ($manual ? 'Manual' : 'System'), $combined ? 'purple' : ($manual ? 'yellow' : 'blue')) ?>
        <?= status_chip($status, (string) ($shift['status_label'] ?? '')) ?>
      </div>
      <p class="detail-sub">
        <?= e(fmt_dt($shift['started_at'] ?? '')) ?> to <?= !empty($shift['ended_at']) ? e(fmt_dt($shift['ended_at'])) : 'In progress' ?>
        <?php if ((int) ($shift['duration_hours'] ?? 0) > 0): ?> · <?= (int) $shift['duration_hours'] ?> hours<?php endif; ?>
        <?php if (!empty($shift['closed_by_name'])): ?> · closed by <?= e($shift['closed_by_name']) ?><?php endif; ?>
      </p>

      <?php if (!empty($shift['sent_back_reason'])): ?>
        <div class="flash flash-error" role="alert">
          <strong>Sent back by Duty Manager:</strong> <?= e($shift['sent_back_reason']) ?>
        </div>
      <?php endif; ?>

      <div class="row-wrap">
        <div class="col-main">

          <section class="card">
            <h3 class="card-title" style="margin-bottom:14px">Totals</h3>
            <div class="totals">
              <?php foreach ($totals as [$label, $value, $highlight]): ?>
                <div class="total-box<?= $highlight ? ' highlight' : '' ?>"><span><?= e($label) ?></span><strong><?= e($value) ?></strong></div>
              <?php endforeach; ?>
            </div>
            <div class="bill-range">
              <?php if ($combined): ?>
                <?php if (!empty($shift['opening_bill_no'])): ?>
                  <span><span class="muted">System bills</span> <strong>#<?= (int) $shift['opening_bill_no'] ?> → #<?= (int) ($shift['closing_bill_no'] ?? 0) ?></strong></span>
                <?php endif; ?>
                <span><span class="muted">Paper bills</span> <strong><?= e($shift['manual_opening_no'] ?? '—') ?> → <?= e($shift['manual_closing_no'] ?? '—') ?></strong></span>
                <?php if (!empty($shift['manual_book_no'])): ?><span><span class="muted">Book</span> <strong><?= e($shift['manual_book_no']) ?></strong></span><?php endif; ?>
              <?php elseif ($manual): ?>
                <span><span class="muted">Opening paper bill</span> <strong><?= e($shift['manual_opening_no'] ?? '—') ?></strong></span>
                <span><span class="muted">Closing paper bill</span> <strong><?= e($shift['manual_closing_no'] ?? '—') ?></strong></span>
                <?php if (!empty($shift['manual_book_no'])): ?><span><span class="muted">Book</span> <strong><?= e($shift['manual_book_no']) ?></strong></span><?php endif; ?>
              <?php elseif (!empty($shift['opening_bill_no'])): ?>
                <span><span class="muted">Opening bill</span> <strong>#<?= (int) $shift['opening_bill_no'] ?></strong></span>
                <span><span class="muted">Closing bill</span> <strong>#<?= (int) ($shift['closing_bill_no'] ?? 0) ?></strong></span>
                <span class="muted"><?= (int) ($shift['cancelled_count'] ?? 0) ?> cancelled and left out of the totals</span>
              <?php else: ?>
                <span class="muted">No bills in this shift.</span>
              <?php endif; ?>
            </div>
          </section>

          <?php if ($combined): ?>
            <section class="card table-card">
              <h3 class="card-title" style="margin-bottom:4px">System vs. Manual Breakdown</h3>
              <span class="card-sub">Both system bills and manual downtime book totals recorded for this shift</span>
              <div class="scroll-x" style="margin-top:8px">
                <table>
                  <thead><tr><th>Source</th><th class="right">Bills</th><th class="right">Cancelled</th><th class="right">Cash</th><th class="right">Card</th><th class="right">Total (LKR)</th></tr></thead>
                  <tbody>
                    <tr>
                      <td><?= chip('System', 'blue') ?></td>
                      <td class="right"><?= (int) ($shift['sys_bill_count'] ?? 0) ?></td>
                      <td class="right muted"><?= (int) ($shift['sys_cancelled_count'] ?? 0) ?></td>
                      <td class="right"><?= money($shift['sys_cash_total'] ?? 0) ?></td>
                      <td class="right"><?= money($shift['sys_card_total'] ?? 0) ?></td>
                      <td class="right bold"><?= money($shift['sys_total_sales'] ?? 0) ?></td>
                    </tr>
                    <tr>
                      <td><?= chip('Manual', 'yellow') ?></td>
                      <td class="right"><?= (int) ($shift['man_bill_count'] ?? 0) ?></td>
                      <td class="right muted"><?= (int) ($shift['man_cancelled_count'] ?? 0) ?></td>
                      <td class="right"><?= money($shift['man_cash_total'] ?? 0) ?></td>
                      <td class="right"><?= money($shift['man_card_total'] ?? 0) ?></td>
                      <td class="right bold"><?= money($shift['man_total_sales'] ?? 0) ?></td>
                    </tr>
                  </tbody>
                </table>
              </div>
            </section>
          <?php endif; ?>

          <?php if ($hasManual): ?>
            <section class="note-yellow">
              <strong><?= $combined ? 'Manual downtime portion:' : 'Manual shift:' ?></strong> <?= e($shift['manual_reason'] ?? '—') ?><br>
              <?php if (!empty($shift['downtime_from']) || !empty($shift['downtime_to'])): ?>
                <span class="mono">System downtime: <?= e(fmt_dt($shift['downtime_from'] ?? '')) ?> → <?= e(fmt_dt($shift['downtime_to'] ?? '')) ?></span><br>
              <?php endif; ?>
              Typed in by <strong><?= e($shift['entered_by_name'] ?? '—') ?></strong>. Check the manual totals against the paper bills.
            </section>
          <?php endif; ?>

          <?php if (!$manual): ?>
            <section class="card table-card">
              <h3 class="card-title" style="margin-bottom:4px">Operators on this shift</h3>
              <span class="card-sub">Added automatically when they issued their first bill</span>
              <?php if ($operators === []): ?>
                <div class="empty">No operators recorded.</div>
              <?php else: ?>
                <div class="scroll-x" style="margin-top:8px">
                  <table>
                    <thead><tr><th>Operator</th><th>Joined</th><th>Left</th></tr></thead>
                    <tbody>
                      <?php foreach ($operators as $op): ?>
                        <tr>
                          <td><strong><?= e($op['name'] ?? '') ?></strong> <span class="muted"><?= e($op['username'] ?? '') ?></span></td>
                          <td class="muted"><?= e(fmt_dt($op['joined_at'] ?? '')) ?></td>
                          <td class="muted"><?= e(fmt_dt($op['left_at'] ?? '')) ?></td>
                        </tr>
                      <?php endforeach; ?>
                    </tbody>
                  </table>
                </div>
              <?php endif; ?>
            </section>
          <?php endif; ?>

          <?php if (!empty($shift['remark'])): ?>
            <section class="card">
              <h3 class="card-title" style="margin-bottom:8px">Remarks</h3>
              <p class="card-sub" style="white-space:pre-line"><?= e($shift['remark']) ?></p>
            </section>
          <?php endif; ?>
        </div>

        <div class="col-side">
          <section class="card" style="display:flex;flex-direction:column;gap:12px">
            <h3 class="card-title">Your approval</h3>
            <?php if ($stepConfig === null): ?>
              <p class="card-sub">Your role has read-only oversight. Approvals are done by ASA Supervisor, Duty Manager and Sync Officer.</p>
            <?php elseif ($canApprove): ?>
              <p class="card-sub">Check the totals and bill range, then approve.</p>
              <form action="<?= e($url('/admin/sales/' . $sid . '/approve')) ?>" method="post" style="display:flex;flex-direction:column;gap:12px">
                <input type="hidden" name="_token" value="<?= e($csrfToken) ?>">
                <label for="rm" style="font-size:13px;font-weight:600">Remark <span class="muted" style="font-weight:500">(optional)</span></label>
                <textarea class="textarea" id="rm" name="remark" rows="3" maxlength="1000" placeholder="Add a remark..."></textarea>
                <button type="submit" class="btn btn-primary btn-block"><?= e($stepConfig['action_label']) ?></button>
              </form>
            <?php elseif ($isOwn): ?>
              <p class="card-sub">Separation of duties: you cannot approve a shift you closed, entered, or previously approved.</p>
            <?php else: ?>
              <p class="card-sub">This shift is not waiting for <?= e($stepConfig['label']) ?>.</p>
            <?php endif; ?>
          </section>

          <section class="card">
            <h3 class="card-title" style="margin-bottom:14px">Approval history</h3>
            <div>
              <?php foreach ($history as [$title, $meta, $state]):
                  $dotBg = $state === 'done' ? '#17703A' : ($state === 'current' ? '#FFC107' : '#FFFFFF');
                  $dotRing = $state === 'done' ? '#17703A' : ($state === 'current' ? '#14213D' : '#8A94A6');
              ?>
                <div class="timeline-item">
                  <div class="timeline-mark"><span class="pt" style="background:<?= $dotBg ?>;border-color:<?= $dotRing ?>"></span><span class="ln"></span></div>
                  <div class="timeline-text"><strong><?= e($title) ?></strong><span><?= e($meta) ?></span></div>
                </div>
              <?php endforeach; ?>
            </div>
          </section>
        </div>
      </div>
<?php require __DIR__ . '/partials/LayoutEnd.php'; ?>
