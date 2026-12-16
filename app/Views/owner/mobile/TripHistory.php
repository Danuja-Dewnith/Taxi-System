<?php
/**
 * Mobile owner turn (trip) history (/owner/trips).
 *
 * @var callable $e
 * @var callable $url
 * @var array<int, array<string, mixed>> $trips
 * @var array{total: int, completed: int, cancelled: int, revenue: float} $tripStats
 * @var string $status
 * @var DateTimeImmutable $now
 */

use App\Services\MobileUi as UI;

$title = 'Turn History';
$subtitle = 'Fleet turn bills & completed trips.';
$barIcon = 'route';
$active = 'trips';
$status = $status ?? '';
$barAction = '<span class="tag info">' . (int) $tripStats['total'] . ' turns</span>';
$year = (int) $now->format('Y');

$compact = static function (float $n): string {
    return $n >= 1000 ? rtrim(rtrim(number_format($n / 1000, 1), '0'), '.') . 'k' : number_format($n);
};

require __DIR__ . '/partials/top.php';
?>
<div data-list>
    <div class="stats">
        <div><span>Total</span><b><?= (int) $tripStats['total'] ?></b></div>
        <div><span>Completed</span><b class="green"><?= (int) $tripStats['completed'] ?></b></div>
        <div><span>Fare (LKR)</span><b><?= $e($compact((float) $tripStats['revenue'])) ?></b></div>
    </div>

    <input class="search" type="search" data-search placeholder="Search bill ref, vehicle, turn, destination…" aria-label="Search turns">

    <div class="filters">
        <select data-date aria-label="Date">
            <option value="">All Dates</option>
            <option value="<?= $e($now->modify('-30 days')->format('Y-m-d') . '|' . $now->format('Y-m-d')) ?>">Last 30 days</option>
            <option value="<?= $year ?>-01-01|<?= $year ?>-12-31">This year</option>
            <option value="<?= $year - 1 ?>-01-01|<?= $year - 1 ?>-12-31">Last year</option>
        </select>
        <select data-status aria-label="Status">
            <option value="">All Statuses</option>
            <option value="completed" <?= $status === 'completed' ? 'selected' : '' ?>>Completed</option>
            <option value="cancelled" <?= $status === 'cancelled' ? 'selected' : '' ?>>Cancelled</option>
        </select>
    </div>

    <?php foreach ($trips as $t): ?>
        <?php
        $tDate = (string) ($t['trip_date'] ?? '');
        $tTime = (string) ($t['trip_time'] ?? '');
        $searchBlob = implode(' ', [
            (string) ($t['trip_no'] ?? ''),
            (string) ($t['vehicle_no'] ?? ''),
            (string) ($t['driver_name'] ?? ''),
            (string) ($t['turn_name'] ?? ''),
            (string) ($t['destination'] ?? ''),
            (string) ($t['passenger_name'] ?? ''),
        ]);
        ?>
        <article class="panel item" data-item data-when="<?= $e($tDate) ?>" data-state="<?= $e((string) $t['status']) ?>"
                 data-text="<?= $e($searchBlob) ?>">
            <div class="line">
                <b class="mono"><?= $e((string) $t['trip_no']) ?></b>
                <?= UI::statusTag((string) $t['status']) ?>
            </div>
            <small>
                <?= $e($tDate !== '' ? UI::niceDate($tDate) : '—') ?>
                <?= $tTime !== '' ? ' · ' . $e(substr($tTime, 0, 5)) : '' ?>
                · <?= $e((string) ($t['turn_name'] ?? '—')) ?>
            </small>

            <div class="meta-grid">
                <div>
                    <span>Vehicle</span>
                    <b class="mono"><?= $e((string) ($t['vehicle_no'] ?? '—')) ?></b>
                </div>
                <div>
                    <span>Destination</span>
                    <b><?= $e((string) ($t['destination'] ?? '—')) ?></b>
                </div>
                <div>
                    <span>Driver</span>
                    <b><?= $e((string) ($t['driver_name'] ?? '—')) ?></b>
                </div>
                <div>
                    <span>Passenger</span>
                    <b><?= $e((string) ($t['passenger_name'] ?? '—')) ?></b>
                </div>
            </div>

            <div class="line foot">
                <span><?= $e((string) ($t['bill_type'] ?? 'CASH')) ?><?= !empty($t['actype']) ? ' · ' . $e((string) $t['actype']) : '' ?></span>
                <b><?= $e(UI::lkr($t['amount'])) ?></b>
            </div>
        </article>
    <?php endforeach; ?>

    <p class="empty" data-empty <?= $trips === [] ? '' : 'hidden' ?>>
        <?= $trips === [] ? 'No turn history recorded yet.' : 'No turns match your filters.' ?>
    </p>
</div>
<?php require __DIR__ . '/partials/bottom.php'; ?>
