<?php
/**
 * Mobile payment history (/driver/payments).
 *
 * @var callable $e
 * @var callable $url
 * @var array<int, array<string, mixed>> $payments
 * @var array{total: int, success: int, pending: int, paid: float} $stats
 * @var string $status
 * @var DateTimeImmutable $now
 */

use App\Services\MobileUi as UI;

$title = 'Payment History';
$subtitle = 'Track all your vehicle licence payments.';
$barIcon = 'file';
$active = 'payments';
$barAction = '<a class="chip-btn" href="' . $e($url('/pay')) . '">Pay Now</a>';
$year = (int) $now->format('Y');
require __DIR__ . '/partials/top.php';
?>
<div data-list>
  <div class="stats">
    <div><span>Total</span><b><?= (int) $stats['total'] ?></b></div>
    <div><span>Successful</span><b class="green"><?= (int) $stats['success'] ?></b></div>
    <div><span>Pending</span><b class="amber"><?= (int) $stats['pending'] ?></b></div>
  </div>

  <input class="search" type="search" data-search placeholder="Search transaction ID or vehicle…" aria-label="Search transactions">

  <div class="filters">
    <select data-date aria-label="Date">
      <option value="">All Dates</option>
      <option value="<?= $e($now->modify('-30 days')->format('Y-m-d') . '|' . $now->format('Y-m-d')) ?>">Last 30 days</option>
      <option value="<?= $year ?>-01-01|<?= $year ?>-12-31">This year</option>
      <option value="<?= $year - 1 ?>-01-01|<?= $year - 1 ?>-12-31">Last year</option>
    </select>
    <select data-status aria-label="Status">
      <option value="">All Statuses</option>
      <?php foreach (['success' => 'Successful', 'pending' => 'Pending', 'failed' => 'Failed', 'refunded' => 'Refunded'] as $v => $l): ?>
        <option value="<?= $e($v) ?>" <?= $status === $v ? 'selected' : '' ?>><?= $e($l) ?></option>
      <?php endforeach; ?>
    </select>
  </div>

  <?php foreach ($payments as $p): ?>
    <article class="panel item" data-item data-when="<?= $e(substr((string) $p['created_at'], 0, 10)) ?>" data-state="<?= $e($p['status']) ?>"
             data-text="<?= $e($p['reference'] . ' ' . $p['vehicle']) ?>">
      <div class="line"><b class="mono"><?= $e($p['reference']) ?></b><?= UI::statusTag((string) $p['status']) ?></div>
      <div class="line end">
        <div><b class="mono"><?= $e($p['vehicle']) ?></b><br><small><?= $e(UI::niceDate((string) $p['created_at'])) ?> · <?= $e($p['channel']) ?></small></div>
        <div class="amount"><?= $e(UI::lkr($p['total_amount'])) ?>
          <?php if (!empty($p['receipt'])): ?>
            <a href="<?= $e($url('/pay/receipt?ref=' . rawurlencode((string) $p['reference']) . '&print=1')) ?>" aria-label="Receipt for <?= $e($p['reference']) ?>"><?= UI::icon('download') ?></a>
          <?php endif; ?>
        </div>
      </div>
    </article>
  <?php endforeach; ?>
  <p class="empty" data-empty hidden>No payments match.</p>
</div>
<?php require __DIR__ . '/partials/bottom.php'; ?>
