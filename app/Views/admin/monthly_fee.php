<?php
/**
 * Owner Monthly Fee management page (`owner.monthly_fee`, ADMIN & ASA_SUP only).
 *
 * @var array{
 *     current_fee: float|null,
 *     total_owners: int,
 *     configured_owners: int,
 *     unset_owners: int,
 *     distinct_fees: array<int, float>
 * } $feeSummary
 * @var array<int, array<string, mixed>> $history
 * @var string|null $dbError
 * @var string $csrfToken
 * @var callable $url
 * @var callable $asset
 */
require_once __DIR__ . '/partials/Helpers.php';

$pageTitle = 'Monthly Fee';
$active    = 'monthly-fee';
$heading   = 'Monthly Fee';
$crumb     = 'Admin / Monthly Fee';

$currentFee       = $feeSummary['current_fee'] ?? null;
$totalOwners      = (int) ($feeSummary['total_owners'] ?? 0);
$configuredOwners = (int) ($feeSummary['configured_owners'] ?? 0);
$unsetOwners      = (int) ($feeSummary['unset_owners'] ?? 0);
$distinctFees     = is_array($feeSummary['distinct_fees'] ?? null) ? $feeSummary['distinct_fees'] : [];
$hasMixedFees     = count($distinctFees) > 1;

require __DIR__ . '/partials/LayoutStart.php';
?>
      <div>
        <h2 class="page-title">Owner monthly licence fee</h2>
        <p class="page-sub">Manage the monthly revenue licence fee stored on the owner table. Saving a new amount fills the <code>monthly_fee</code> column for all registered owners and is enforced for both online and manual counter payments.</p>
      </div>

      <?php if (!empty($dbError)): ?>
        <div class="flash flash-error" role="alert"><?= e($dbError) ?></div>
      <?php endif; ?>

      <div class="row-wrap">
        <section class="card benchmark-current" style="flex:1 1 280px;min-width:0">
          <span class="card-sub">Current monthly fee</span>
          <strong class="benchmark-amount"><?= $currentFee !== null ? 'LKR ' . e(money($currentFee)) : 'Not set' ?></strong>
          <?php if ($currentFee === null): ?>
            <?= chip('Payments blocked', 'red') ?>
          <?php elseif ($unsetOwners > 0 || $hasMixedFees): ?>
            <?= chip('Needs sync', 'yellow') ?>
          <?php else: ?>
            <?= chip('In effect', 'green') ?>
          <?php endif; ?>
          <div class="benchmark-meta">
            <span><?= $configuredOwners ?> of <?= $totalOwners ?> owner(s) have a monthly fee set</span>
            <?php if ($unsetOwners > 0): ?>
              <span><?= $unsetOwners ?> owner(s) have no fee set (payments are blocked until updated)</span>
            <?php endif; ?>
            <?php if ($hasMixedFees): ?>
              <span>Multiple amounts currently exist across owners — save below to unify all owners</span>
            <?php endif; ?>
          </div>
        </section>

        <section class="card" style="flex:2 1 420px;min-width:0;padding:22px">
          <h3 class="card-title" style="margin-bottom:4px">Set monthly fee for all owners</h3>
          <p class="card-sub" style="margin-bottom:16px">Enter the amount in LKR (0.01 – 9,999,999.99). Saving updates every owner's <code>monthly_fee</code> column immediately.</p>
          <form action="<?= e($url('/admin/monthly-fee')) ?>" method="post">
            <input type="hidden" name="_token" value="<?= e($csrfToken) ?>">
            <div class="form-grid">
              <div class="field">
                <label for="monthly_fee">Monthly Fee (LKR) <span class="req">*</span></label>
                <input class="input" id="monthly_fee" name="monthly_fee" type="text" inputmode="decimal" required
                       placeholder="e.g. 4000.00"
                       value="<?= e($currentFee !== null ? number_format($currentFee, 2, '.', '') : '') ?>">
              </div>
            </div>
            <div class="actions" style="margin-top:18px">
              <button type="submit" class="btn btn-primary">Save &amp; apply to all owners</button>
              <a class="btn btn-outline" href="<?= e($url('/admin/monthly-fee')) ?>">Cancel</a>
            </div>
          </form>
        </section>
      </div>

      <section class="card table-card">
        <h3 class="card-title" style="margin-bottom:4px">Change history</h3>
        <span class="card-sub">Latest updates to owner monthly fee</span>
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
