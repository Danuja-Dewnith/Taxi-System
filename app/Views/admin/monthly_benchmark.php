<?php
/**
 * Monthly income benchmark page (table `monthlyincome`).
 *
 * @var float|null $monthlyCap
 * @var int $cappedVehicleCount
 * @var array<int, array<string, mixed>> $history
 * @var bool $canEdit
 * @var string|null $dbError
 * @var string $csrfToken
 * @var callable $url
 * @var callable $asset
 */
require_once __DIR__ . '/partials/Helpers.php';

$pageTitle = 'Monthly Income Benchmark';
$active    = 'monthly-benchmark';
$heading   = 'Monthly Income Benchmark';
$crumb     = 'Admin / Monthly Income Benchmark';

require __DIR__ . '/partials/LayoutStart.php';
?>
      <div>
        <h2 class="page-title">Monthly income benchmark</h2>
        <p class="page-sub">The maximum a single vehicle may earn in one calendar month. Set it to 0.00 to turn the cap off. Every change is written to the activity log.</p>
      </div>

      <?php if (!empty($dbError)): ?>
        <div class="flash flash-error" role="alert"><?= e($dbError) ?></div>
      <?php endif; ?>

      <div class="row-wrap">
        <section class="card benchmark-current" style="flex:1 1 280px;min-width:0">
          <span class="card-sub">Current benchmark</span>
          <strong class="benchmark-amount"><?= $monthlyCap !== null ? 'LKR ' . e(money($monthlyCap)) : 'Not set' ?></strong>
          <?= $monthlyCap !== null ? chip('In effect', 'green') : chip('Cap disabled', 'grey') ?>
          <div class="benchmark-meta"><span><?= (int) $cappedVehicleCount ?> active vehicle(s) have reached the cap this month</span></div>
        </section>

        <section class="card" style="flex:2 1 420px;min-width:0;padding:22px">
          <h3 class="card-title" style="margin-bottom:4px">Set a new benchmark</h3>
          <?php if (!$canEdit): ?>
            <p class="card-sub">Only System Admin can change this value.</p>
          <?php else: ?>
            <p class="card-sub" style="margin-bottom:16px">Enter the amount in LKR (0.00 – 999,999,999.99).</p>
            <form action="<?= e($url('/admin/monthly-benchmark')) ?>" method="post">
              <input type="hidden" name="_token" value="<?= e($csrfToken) ?>">
              <div class="form-grid">
                <div class="field">
                  <label for="monthly_limit">Amount (LKR) <span class="req">*</span></label>
                  <input class="input" id="monthly_limit" name="monthly_limit" type="text" inputmode="decimal" required
                         value="<?= e($monthlyCap !== null ? number_format($monthlyCap, 2, '.', '') : '0.00') ?>">
                </div>
              </div>
              <div class="actions" style="margin-top:18px">
                <button type="submit" class="btn btn-primary">Save benchmark</button>
                <a class="btn btn-outline" href="<?= e($url('/admin/monthly-benchmark')) ?>">Cancel</a>
              </div>
            </form>
          <?php endif; ?>
        </section>
      </div>

      <section class="card table-card">
        <h3 class="card-title" style="margin-bottom:4px">Change history</h3>
        <span class="card-sub">Latest changes to the benchmark</span>
        <?php if ($history === []): ?>
          <div class="empty">No changes have been recorded yet.</div>
        <?php else: ?>
          <div class="scroll-x" style="margin-top:8px">
            <table>
              <thead><tr><th>When</th><th>Change</th><th>Set by</th></tr></thead>
              <tbody>
                <?php foreach ($history as $h): ?>
                  <tr>
                    <td class="muted nowrap"><?= e(fmt_dt($h['created_at'] ?? '')) ?></td>
                    <td><?= e($h['description'] ?? '') ?></td>
                    <td><?= e($h['actor_username'] ?? '') ?></td>
                  </tr>
                <?php endforeach; ?>
              </tbody>
            </table>
          </div>
        <?php endif; ?>
      </section>
<?php require __DIR__ . '/partials/LayoutEnd.php'; ?>
