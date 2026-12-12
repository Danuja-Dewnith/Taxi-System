<?php
/**
 * Mobile trip history (/driver/trips).
 *
 * @var callable $e
 * @var callable $url
 * @var array<int, array<string, mixed>> $trips
 * @var array{total: int, completed: int, km: float} $stats
 * @var DateTimeImmutable $now
 */

use App\Services\MobileUi as UI;

$title = 'Trip History';
$subtitle = 'View your previous vehicle journeys.';
$barIcon = 'route';
$active = 'trips';
$year = (int) $now->format('Y');
require __DIR__ . '/partials/top.php';
?>
<div data-list>
  <div class="stats">
    <div><span>Total Trips</span><b><?= (int) $stats['total'] ?></b></div>
    <div><span>Completed</span><b class="green"><?= (int) $stats['completed'] ?></b></div>
    <div><span>Distance</span><b><?= $e(number_format($stats['km'])) ?> km</b></div>
  </div>

  <input class="search" type="search" data-search placeholder="Search trip ID or location…" aria-label="Search trips">

  <div class="filters">
    <select data-date aria-label="Date">
      <option value="">All Dates</option>
      <option value="<?= $e($now->modify('-30 days')->format('Y-m-d') . '|' . $now->format('Y-m-d')) ?>">Last 30 days</option>
      <option value="<?= $year ?>-01-01|<?= $year ?>-12-31">This year</option>
      <option value="<?= $year - 1 ?>-01-01|<?= $year - 1 ?>-12-31">Last year</option>
    </select>
    <select data-status aria-label="Status">
      <option value="">All Statuses</option>
      <option value="completed">Completed</option>
      <option value="in_progress">In Progress</option>
      <option value="cancelled">Cancelled</option>
    </select>
  </div>

  <?php foreach ($trips as $t): ?>
    <article class="panel item" data-item data-when="<?= $e($t['trip_date']) ?>" data-state="<?= $e($t['status']) ?>"
             data-text="<?= $e($t['trip_no'] . ' ' . $t['origin'] . ' ' . $t['destination']) ?>">
      <div class="line"><b class="mono"><?= $e($t['trip_no']) ?></b><?= UI::statusTag((string) $t['status']) ?></div>
      <small><?= $e(UI::niceDate((string) $t['trip_date'])) ?></small>
      <ul class="path"><li><?= $e($t['origin']) ?></li><li><b><?= $e($t['destination']) ?></b></li></ul>
      <div class="line foot"><span>Distance: <b><?= $e($t['distance_km']) ?> km</b></span>
        <a class="link" href="#" data-soon>View Trip Details</a></div>
    </article>
  <?php endforeach; ?>
  <p class="empty" data-empty hidden>No trips match.</p>
</div>
<?php require __DIR__ . '/partials/bottom.php'; ?>
