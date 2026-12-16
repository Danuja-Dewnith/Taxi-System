<?php
/**
 * Mobile owner fleet payments & quick pay selector (/owner/payments).
 *
 * @var callable $e
 * @var callable $url
 * @var array<int, array<string, mixed>> $vehicles
 * @var array<int, array<string, mixed>> $drivers
 * @var array<int, array<string, mixed>> $payments
 * @var array{total: int, success: int, pending: int, paid: float} $paymentStats
 * @var string $status
 * @var DateTimeImmutable $now
 */

use App\Services\MobileUi as UI;

$title = 'Fleet Payments';
$subtitle = 'Pay licence fees & track receipts.';
$barIcon = 'file';
$active = 'payments';
$ownerNic = (string) ($owner['nic_number'] ?? $sessionUser['nic'] ?? '');
$barAction = '<a class="chip-btn" href="' . $e($url($ownerNic !== '' ? '/pay?nic=' . rawurlencode($ownerNic) : '/pay')) . '">Pay Now</a>';
$year = (int) $now->format('Y');

require __DIR__ . '/partials/top.php';
?>
<section class="cta">
    <h3>Pay Licence Fee for a Vehicle</h3>
    <p>Choose one of your vehicles to activate a 1-month eligibility cycle starting today.</p>
    <?php if ($vehicles !== [] && $ownerNic !== ''): ?>
        <form method="get" action="<?= $e($url('/pay')) ?>" class="pay-picker">
            <input type="hidden" name="nic" value="<?= $e($ownerNic) ?>">
            <select name="vehicle_id" aria-label="Select vehicle to pay for" required>
                <?php foreach ($vehicles as $v): ?>
                    <option value="<?= (int) ($v['vehicle_id'] ?? 0) ?>">
                        <?= $e(($v['registration_no'] ?? 'Vehicle') . ' — ' . ($v['vehicle_type'] ?? 'Taxi') . (!empty($v['driver_name']) ? ' (' . $v['driver_name'] . ')' : '')) ?>
                    </option>
                <?php endforeach; ?>
            </select>
            <button type="submit" class="btn yellow">Pay &rarr;</button>
        </form>
    <?php else: ?>
        <a class="btn yellow" href="<?= $e($url($ownerNic !== '' ? '/pay?nic=' . rawurlencode($ownerNic) : '/pay')) ?>">Open Payment Portal &rarr;</a>
    <?php endif; ?>
</section>

<div data-list>
    <div class="stats">
        <div><span>Total</span><b><?= (int) $paymentStats['total'] ?></b></div>
        <div><span>Successful</span><b class="green"><?= (int) $paymentStats['success'] ?></b></div>
        <div><span>Pending</span><b class="amber"><?= (int) $paymentStats['pending'] ?></b></div>
    </div>

    <input class="search" type="search" data-search placeholder="Search transaction ID, vehicle or driver…" aria-label="Search payments">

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
        <article class="panel item" data-item data-when="<?= $e(substr((string) $p['created_at'], 0, 10)) ?>" data-state="<?= $e((string) $p['status']) ?>"
                 data-text="<?= $e((string) ($p['reference'] . ' ' . $p['vehicle'] . ' ' . ($p['driver_name'] ?? ''))) ?>">
            <div class="line">
                <b class="mono"><?= $e((string) $p['reference']) ?></b>
                <?= UI::statusTag((string) $p['status']) ?>
            </div>
            <div class="line end">
                <div>
                    <b class="mono"><?= $e((string) $p['vehicle']) ?></b>
                    <?php if (!empty($p['driver_name'])): ?>
                        <small> · <?= $e((string) $p['driver_name']) ?></small>
                    <?php endif; ?>
                    <br>
                    <small><?= $e(UI::niceDate((string) $p['created_at'])) ?> · <?= $e((string) $p['channel']) ?></small>
                </div>
                <div class="amount"><?= $e(UI::lkr($p['total_amount'])) ?>
                    <?php if (!empty($p['receipt'])): ?>
                        <a href="<?= $e($url('/pay/receipt?ref=' . rawurlencode((string) $p['reference']) . '&print=1')) ?>" aria-label="Receipt for <?= $e((string) $p['reference']) ?>"><?= UI::icon('download') ?></a>
                    <?php endif; ?>
                </div>
            </div>
        </article>
    <?php endforeach; ?>
    <p class="empty" data-empty <?= $payments === [] ? '' : 'hidden' ?>>
        <?= $payments === [] ? 'No payments recorded yet.' : 'No payments match your filters.' ?>
    </p>
</div>
<?php require __DIR__ . '/partials/bottom.php'; ?>
