<?php
/**
 * Admin dashboard.
 *
 * @var array<string, mixed> $admin
 * @var string $accessLevel
 * @var int $pendingApprovals
 * @var int $operatorsActive
 * @var int $operatorsInactive
 * @var float|null $monthlyCap
 * @var int $cappedVehicleCount
 * @var array{count: int, total: float} $today
 * @var array<int, array<string, mixed>> $waiting
 * @var array<int, array<string, mixed>> $activity
 * @var callable $url
 * @var callable $asset
 */
require_once __DIR__ . '/partials/Helpers.php';

$pageTitle = 'Admin dashboard';
$active    = 'dashboard';
$heading   = 'Dashboard';
$crumb     = 'Admin / Dashboard';

$hour = (int) date('G');
$greeting = $hour < 12 ? 'Good morning' : ($hour < 17 ? 'Good afternoon' : 'Good evening');
$firstName = explode(' ', trim((string) ($admin['name'] ?? 'Administrator')))[0];
$stepInfo = \App\Services\ShiftSaleService::APPROVAL_STEPS[$accessLevel] ?? null;
$canApproveSomething = $stepInfo !== null;
$inApprovalCount = (int) ($inApprovalCount ?? count($waiting));
$stageSubMap = [
    'closed' => 'Closed shifts',
    'sup_approved' => 'SUP-approved shifts',
    'manager_approved' => 'Manager-approved shifts',
];
$approvalSub = $canApproveSomething
    ? ($stageSubMap[$stepInfo['from']] ?? 'Awaiting approval')
    : 'Pending approval';

$stats = [
    ['Active operators', (string) $operatorsActive, $operatorsInactive . ' inactive', '#5B6678', '#E4F0FB', '#1B5E9B', 'M16 21v-2a4 4 0 0 0-4-4H6a4 4 0 0 0-4 4v2M9 11a4 4 0 1 0 0-8 4 4 0 0 0 0 8'],
    ['Monthly income benchmark', $monthlyCap !== null ? 'LKR ' . money($monthlyCap) : 'Not set', $monthlyCap !== null ? $cappedVehicleCount . ' vehicle(s) at cap' : 'Cap disabled', '#17703A', '#E3F6EA', '#17703A', 'M12 2v20M17 6H9.5a3.5 3.5 0 0 0 0 7h5a3.5 3.5 0 0 1 0 7H6'],
    [$canApproveSomething ? 'Waiting for my approval' : 'Shifts in approval', (string) ($canApproveSomething ? $pendingApprovals : $inApprovalCount), $approvalSub, '#7A5600', '#FFF1C2', '#7A5600', 'M9 12l2 2 4-4M12 3l8 3v6c0 5-3.5 8-8 9-4.5-1-8-4-8-9V6z'],
    ['Bills today', (string) $today['count'], 'LKR ' . money($today['total']), '#1B5E9B', '#E4F0FB', '#1B5E9B', 'M6 3h12v18l-3-2-3 2-3-2-3 2zM9 8h6M9 12h6'],
];

require __DIR__ . '/partials/LayoutStart.php';
?>
      <div>
        <h2 class="page-title"><?= e($greeting) ?>, <?= e($firstName) ?></h2>
        <p class="page-sub">
          <?php if ($canApproveSomething): ?>
            <?= $pendingApprovals === 0 ? 'No shifts are waiting for your approval.' : (int) $pendingApprovals . ' shift' . ($pendingApprovals === 1 ? ' is' : 's are') . ' waiting for your approval.' ?>
          <?php else: ?>
            Read-only oversight of shift approvals and operators.
          <?php endif; ?>
        </p>
      </div>

      <section class="stats">
        <?php foreach ($stats as [$label, $value, $sub, $subColor, $tileBg, $tileFg, $icon]): ?>
          <article class="card stat">
            <div class="stat-body">
              <span class="stat-label"><?= e($label) ?></span>
              <strong class="stat-value"><?= e($value) ?></strong>
              <span class="stat-sub" style="color:<?= e($subColor) ?>"><?= e($sub) ?></span>
            </div>
            <div class="stat-icon" style="background:<?= e($tileBg) ?>">
              <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="<?= e($tileFg) ?>" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="<?= e($icon) ?>"/></svg>
            </div>
          </article>
        <?php endforeach; ?>
      </section>

      <div class="row-wrap">
        <section class="card table-card" style="flex:2 1 520px;min-width:0">
          <div class="card-head">
            <div class="grow">
              <h3 class="card-title"><?= $canApproveSomething ? 'Waiting for my approval' : 'Shifts in approval' ?></h3>
              <span class="card-sub"><?= $canApproveSomething ? 'Shifts at your approval step' : 'Latest shifts awaiting sign-off' ?></span>
            </div>
            <a href="<?= e($url('/admin/sale-approvals')) ?>" style="font-size:13px;font-weight:700">View all</a>
          </div>
          <?php if ($waiting === []): ?>
            <div class="empty"><?= $canApproveSomething ? 'Nothing is waiting for you right now.' : 'No shifts are currently awaiting approval.' ?></div>
          <?php else: ?>
            <div class="scroll-x">
              <table>
                <thead><tr><th>Shift</th><th>Date</th><th>Type</th><th>Operators</th><th class="right">Total (LKR)</th><th class="right">Action</th></tr></thead>
                <tbody>
                  <?php foreach ($waiting as $r):
                      $sType = strtoupper((string) ($r['sale_type'] ?? 'SYSTEM'));
                      $manual = $sType === 'MANUAL';
                      $combined = $sType === 'COMBINED';
                  ?>
                    <tr>
                      <td><strong><?= e(trim(($r['type_code'] ?? '') . ' ' . ($r['type_name'] ?? ''))) ?></strong></td>
                      <td class="muted"><?= e($r['shift_date'] ?? '') ?></td>
                      <td><?= chip($combined ? 'System + Manual' : ($manual ? 'Manual' : 'System'), $combined ? 'purple' : ($manual ? 'yellow' : 'blue')) ?></td>
                      <td><?= $manual ? e($r['entered_by_name'] ?? '—') : count($r['operators'] ?? []) ?></td>
                      <td class="right bold"><?= money($r['total_sales'] ?? 0) ?></td>
                      <td class="right"><a class="btn <?= $canApproveSomething ? 'btn-primary' : 'btn-outline' ?> btn-review" href="<?= e($url('/admin/sale-approvals/' . (int) $r['shift_sale_id'])) ?>"><?= $canApproveSomething ? 'Review' : 'View' ?></a></td>
                    </tr>
                  <?php endforeach; ?>
                </tbody>
              </table>
            </div>
          <?php endif; ?>
        </section>

        <section class="card" style="flex:1 1 300px;min-width:0">
          <h3 class="card-title" style="margin-bottom:4px">Recent activity</h3>
          <span class="card-sub">Latest admin actions</span>
          <div class="activity">
            <?php if ($activity === []): ?>
              <div class="empty">No activity recorded yet.</div>
            <?php endif; ?>
            <?php foreach ($activity as $a): ?>
              <div class="activity-item">
                <span><?= e($a['description'] ?? $a['action_type'] ?? '') ?></span>
                <span><?= e(($a['actor_username'] ?? 'system') . ' · ' . fmt_dt($a['created_at'] ?? '')) ?></span>
              </div>
            <?php endforeach; ?>
          </div>
        </section>
      </div>
<?php require __DIR__ . '/partials/LayoutEnd.php'; ?>
