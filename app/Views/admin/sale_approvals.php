<?php
/**
 * Sale approvals list (tabs) + first-shift bootstrap.
 *
 * @var string $accessLevel
 * @var array<string, mixed>|null $stepConfig
 * @var array<string, array{0: string, 1: array<int, string>}> $tabs
 * @var string $tab
 * @var array<string, int> $tabCounts
 * @var array<int, array<string, mixed>> $rows
 * @var bool $canStartFirst
 * @var array<int, array<string, mixed>> $shiftTypes
 * @var array<string, mixed>|null $suggestedFirstType
 * @var string|null $dbError
 * @var string $csrfToken
 * @var callable $url
 * @var callable $asset
 */
require_once __DIR__ . '/partials/Helpers.php';

$pageTitle = 'Sale approvals';
$active    = 'sale-approvals';
$heading   = 'Sale Approvals';
$crumb     = 'Admin / Sale Approvals';
$mainClass = 'page gap-20';

$chain = ['ASA_SUP' => ['1', 'ASA SUP'], 'DUTY_MANAGER' => ['2', 'Duty Manager'], 'SYNC' => ['3', 'Sync']];
$suggestedId = (int) ($suggestedFirstType['shift_type_id'] ?? 0);

require __DIR__ . '/partials/LayoutStart.php';
?>
      <div>
        <h2 class="page-title">Sale approvals</h2>
        <p class="page-sub">
          Each closed shift needs three approvals in order: ASA SUP, Duty Manager, then Sync.
          <?= $stepConfig === null ? 'Your role (' . e($accessLevel) . ') has read-only oversight.' : 'You are the ' . e($stepConfig['label']) . ' step.' ?>
        </p>
      </div>

      <?php if (!empty($dbError)): ?>
        <div class="flash flash-error" role="alert"><?= e($dbError) ?></div>
      <?php endif; ?>

      <?php if ($canStartFirst && empty($dbError)): ?>
        <section class="note-yellow" style="display:flex;flex-wrap:wrap;gap:14px;align-items:center;justify-content:space-between">
          <div>
            <strong>First-time setup:</strong> no shift has been opened yet, so counter PAX billing is blocked. Start the first shift once — later shifts open automatically on Sale End.
          </div>
          <form method="post" action="<?= e($url('/admin/sales/start')) ?>" class="actions">
            <input type="hidden" name="_token" value="<?= e($csrfToken) ?>">
            <select name="shift_type_id" class="select" required>
              <?php foreach ($shiftTypes as $st): $tid = (int) ($st['shift_type_id'] ?? 0); ?>
                <option value="<?= $tid ?>"<?= $tid === $suggestedId ? ' selected' : '' ?>>
                  <?= e(($st['code'] ?? '') . ' — ' . ($st['name'] ?? '') . ' (' . substr((string) ($st['start_time'] ?? ''), 0, 5) . '–' . substr((string) ($st['end_time'] ?? ''), 0, 5) . ', ' . (int) ($st['duration_hours'] ?? 0) . 'h)') ?>
                </option>
              <?php endforeach; ?>
            </select>
            <button type="submit" class="btn btn-primary">Start first shift</button>
          </form>
        </section>
      <?php endif; ?>

      <section class="card steps" aria-label="Approval steps">
        <?php $i = 0; foreach ($chain as $lvl => [$num, $name]): $i++; $mine = $lvl === $accessLevel; ?>
          <div class="step <?= $mine ? 'current' : 'next' ?>"><span class="dot"><?= e($num) ?></span><span class="name"><?= e($name) ?></span><?php if ($mine): ?><span class="note">You</span><?php endif; ?></div>
          <?php if ($i < count($chain)): ?><div class="step-line"></div><?php endif; ?>
        <?php endforeach; ?>
        <div class="step-line"></div>
        <span class="card-sub">Then sent to ERP</span>
      </section>

      <section class="card table-card">
        <div class="tabs">
          <?php foreach ($tabs as $key => [$label, $statuses]): ?>
            <a href="<?= e($url('/admin/sale-approvals?tab=' . $key)) ?>" class="tab<?= $tab === $key ? ' active' : '' ?>"><?= e($label) ?> <span><?= (int) ($tabCounts[$key] ?? 0) ?></span></a>
          <?php endforeach; ?>
        </div>
        <?php if ($rows === []): ?>
          <div class="empty">No shifts in this list.</div>
        <?php else: ?>
          <div class="scroll-x">
            <table>
              <thead><tr><th>Shift</th><th>Date</th><th>Type</th><th>Operators</th><th class="right">Bills</th><th class="right">Total (LKR)</th><th>Status</th><th class="right">Action</th></tr></thead>
              <tbody>
                <?php foreach ($rows as $r):
                    $sType = strtoupper((string) ($r['sale_type'] ?? 'SYSTEM'));
                    $manual = $sType === 'MANUAL';
                    $combined = $sType === 'COMBINED';
                    $sid = (int) ($r['shift_sale_id'] ?? 0);
                    $mineToApprove = $stepConfig !== null && ($r['status'] ?? '') === $stepConfig['from'];
                ?>
                  <tr>
                    <td><strong>#<?= $sid ?> <?= e(trim(($r['type_code'] ?? '') . ' ' . ($r['type_name'] ?? ''))) ?></strong></td>
                    <td class="muted"><?= e($r['shift_date'] ?? '') ?></td>
                    <td><?= chip($combined ? 'System + Manual' : ($manual ? 'Manual' : 'System'), $combined ? 'purple' : ($manual ? 'yellow' : 'blue')) ?></td>
                    <td><?= $manual ? e($r['entered_by_name'] ?? '—') : count($r['operators'] ?? []) ?></td>
                    <td class="right"><?= (int) ($r['bill_count'] ?? 0) ?></td>
                    <td class="right bold"><?= money($r['total_sales'] ?? 0) ?></td>
                    <td>
                      <?= status_chip((string) ($r['status'] ?? ''), (string) ($r['status_label'] ?? '')) ?>
                      <?php if (!empty($r['sent_back_reason'])): ?>
                        <?= chip('Sent back', 'red') ?>
                      <?php endif; ?>
                    </td>
                    <td class="right"><a class="btn <?= $mineToApprove ? 'btn-primary' : 'btn-outline' ?> btn-review" href="<?= e($url('/admin/sale-approvals/' . $sid)) ?>"><?= $mineToApprove ? 'Review' : 'View' ?></a></td>
                  </tr>
                <?php endforeach; ?>
              </tbody>
            </table>
          </div>
        <?php endif; ?>
      </section>
<?php require __DIR__ . '/partials/LayoutEnd.php'; ?>
