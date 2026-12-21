<?php
/**
 * Duty Manager — Sales Reports (Daily / Weekly / Monthly).
 *
 * Expected variables (provided by DutyManagerController):
 *   @var string                 $period    'daily' | 'weekly' | 'monthly'
 *   @var \DateTimeImmutable     $anchor
 *   @var array<string, mixed>|null $report
 *   @var string                 $cspNonce
 *   @var callable               $e
 *   @var callable               $url
 */

require __DIR__ . '/_helpers.php';

$url      = $url ?? static fn(string $path = '/'): string => $path;
$cspNonce = (string) ($cspNonce ?? '');
$period   = in_array((string) ($period ?? 'daily'), ['daily', 'weekly', 'monthly'], true)
    ? (string) $period
    : 'daily';

if (!($anchor instanceof \DateTimeInterface)) {
    $anchorStrRaw = is_string($anchor ?? null) ? trim($anchor) : '';
    try {
        $anchor = $anchorStrRaw !== '' ? new \DateTimeImmutable($anchorStrRaw) : new \DateTimeImmutable('today');
    } catch (\Throwable $ignored) {
        $anchor = new \DateTimeImmutable('today');
    }
}
$anchorStr = $anchor->format('Y-m-d');
$report    = is_array($report ?? null) ? $report : null;

$fmtAnchor = static function ($value): ?string {
    if ($value instanceof \DateTimeInterface) {
        return $value->format('Y-m-d');
    }
    if ($value === null) {
        return null;
    }
    $str = trim((string) $value);
    return $str !== '' ? $str : null;
};

$fallbackPrev = match ($period) {
    'weekly'  => $anchor->modify('-7 days')->format('Y-m-d'),
    'monthly' => $anchor->modify('first day of previous month')->format('Y-m-d'),
    default   => $anchor->modify('-1 day')->format('Y-m-d'),
};

$prevAnchor = $fmtAnchor($report['prevAnchor'] ?? null) ?? $fallbackPrev;
$nextAnchor = $report !== null
    ? (array_key_exists('nextAnchor', $report) ? $fmtAnchor($report['nextAnchor']) : null)
    : null;
$todayStr = date('Y-m-d');

$periodTabs = [
    'daily'   => 'Daily',
    'weekly'  => 'Weekly',
    'monthly' => 'Monthly',
];

$prevLabel = match ($period) {
    'weekly'  => 'Previous week',
    'monthly' => 'Previous month',
    default   => 'Previous day',
};
$nextLabel = match ($period) {
    'weekly'  => 'Next week',
    'monthly' => 'Next month',
    default   => 'Next day',
};

$deltaBadge = static function ($current, $previous, bool $invertGood = false) use ($e): string {
    if ($previous === null) {
        return '<span class="delta is-flat">No prior period</span>';
    }
    $cur = (float) $current;
    $prv = (float) $previous;

    if ($prv <= 0.0 && $cur <= 0.0) {
        return '<span class="delta is-flat">0.0% vs previous</span>';
    }
    if ($prv <= 0.0) {
        $cls = $invertGood ? 'is-down' : 'is-up';
        return '<span class="delta ' . $cls . '">&uarr; New vs 0 prior</span>';
    }

    $pct = (($cur - $prv) / $prv) * 100.0;
    if (abs($pct) < 0.05) {
        return '<span class="delta is-flat">0.0% vs previous</span>';
    }

    $isUp = $pct > 0.0;
    $cls  = ($invertGood ? !$isUp : $isUp) ? 'is-up' : 'is-down';
    $arrow = $isUp ? '&uarr;' : '&darr;';
    $sign  = $isUp ? '+' : '';
    return '<span class="delta ' . $cls . '">' . $arrow . ' ' . $e($sign . number_format($pct, 1) . '% vs previous') . '</span>';
};

$kpiIcons = [
    'sales'  => '<rect x="3" y="6" width="18" height="12" rx="2"/><circle cx="12" cy="12" r="2.5"/>',
    'bills'  => '<path d="M6 3h12v18l-3-2-3 2-3-2-3 2z"/><path d="M9 8h6M9 12h6"/>',
    'avg'    => '<path d="M4 20V10M10 20V4M16 20v-7M22 20H2"/>',
    'cancel' => '<circle cx="12" cy="12" r="9"/><path d="M15 9l-6 6M9 9l6 6"/>',
];
$kpiIcon = static fn(string $k): string =>
    '<svg class="ic" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">'
    . ($kpiIcons[$k] ?? '') . '</svg>';
?>

<div class="duty-head report-head">
    <div>
        <h2 class="duty-h2">Sales reports</h2>
        <p class="duty-sub">
            <?= $report !== null && !empty($report['title'])
                ? $e((string) $report['title'])
                : 'Review daily, weekly, and monthly counter billing totals and payment breakdowns.' ?>
        </p>
    </div>
</div>

<section class="card report-toolbar" aria-label="Report filters">
    <div class="duty-tabs period-switcher" role="tablist" aria-label="Report period">
        <?php foreach ($periodTabs as $key => $label): ?>
            <a href="<?= $e($url('/duty/reports?p=' . $key . '&d=' . rawurlencode($anchorStr))) ?>"
               role="tab"
               aria-selected="<?= $period === $key ? 'true' : 'false' ?>"
               class="duty-tab<?= $period === $key ? ' is-active' : '' ?>">
                <?= $e($label) ?>
            </a>
        <?php endforeach; ?>
    </div>

    <div class="date-nav">
        <a href="<?= $e($url('/duty/reports?p=' . $period . '&d=' . rawurlencode($prevAnchor))) ?>"
           class="duty-btn duty-btn-outline duty-btn-sm"
           aria-label="<?= $e($prevLabel) ?>">
            &larr; Prev
        </a>

        <form method="get" action="<?= $e($url('/duty/reports')) ?>" class="date-picker-form" id="dutyReportDateForm">
            <input type="hidden" name="p" value="<?= $e($period) ?>">
            <label for="dutyReportDate" class="sr-only">Select date</label>
            <input type="date"
                   id="dutyReportDate"
                   name="d"
                   value="<?= $e($anchorStr) ?>"
                   max="<?= $e($todayStr) ?>"
                   class="duty-date-input">
            <button type="submit" class="duty-btn duty-btn-primary duty-btn-sm">Go</button>
        </form>

        <?php if ($nextAnchor !== null): ?>
            <a href="<?= $e($url('/duty/reports?p=' . $period . '&d=' . rawurlencode($nextAnchor))) ?>"
               class="duty-btn duty-btn-outline duty-btn-sm"
               aria-label="<?= $e($nextLabel) ?>">
                Next &rarr;
            </a>
        <?php else: ?>
            <span class="duty-btn duty-btn-outline duty-btn-sm is-disabled" aria-disabled="true">
                Next &rarr;
            </span>
        <?php endif; ?>
    </div>
</section>

<?php if ($report === null): ?>
    <section class="card duty-card">
        <div class="empty-box">
            <strong>Report unavailable</strong>
            <span>Sales report data could not be loaded for the selected period. Please try again.</span>
        </div>
    </section>
<?php else:
    $kpis      = is_array($report['kpis'] ?? null) ? $report['kpis'] : [];
    $prev      = is_array($report['prev'] ?? null) ? $report['prev'] : null;
    $labels    = is_array($report['labels'] ?? null) ? $report['labels'] : [];
    $values    = is_array($report['values'] ?? null) ? $report['values'] : [];
    $table     = is_array($report['table'] ?? null) ? $report['table'] : [];
    $tableHead = is_array($report['tableHead'] ?? null) ? $report['tableHead'] : ['Period', 'Details'];

    $col1 = (string) ($tableHead[0] ?? 'Item');
    $col2 = (string) ($tableHead[1] ?? 'Details');

    $totalSales = (float) ($kpis['total'] ?? 0.0);
    $totalBills = (int) ($kpis['bills'] ?? 0);
    $cancelled  = (int) ($kpis['cancelled'] ?? 0);
    $avgBill    = (float) ($kpis['avg'] ?? 0.0);
    $cashTotal  = (float) ($kpis['cash'] ?? 0.0);
    $cardTotal  = (float) ($kpis['card'] ?? 0.0);
    $vouchTotal = (float) ($kpis['voucher'] ?? 0.0);

    $payDenom = $cashTotal + $cardTotal + $vouchTotal;
    if ($payDenom <= 0.0 && $totalSales > 0.0) {
        $payDenom = $totalSales;
    }

    $payItems = [
        ['Cash',    $cashTotal,  'is-cash'],
        ['Card',    $cardTotal,  'is-card'],
        ['Voucher', $vouchTotal, 'is-voucher'],
    ];

    $chartTitle = trim((string) ($report['chartTitle'] ?? '')) ?: 'Sales trend';
    $fromRaw    = trim((string) ($report['from'] ?? ''));
    $toRaw      = trim((string) ($report['to'] ?? ''));
    $rangeLabel = ($fromRaw !== '' && $toRaw !== '')
        ? ($fromRaw === $toRaw ? $fromRaw : ($fromRaw . ' to ' . $toRaw))
        : (string) ($report['title'] ?? '');
?>

    <section class="stats duty-kpis" aria-label="Sales key metrics">
        <article class="card stat highlight">
            <div>
                <small>Total sales (LKR)</small>
                <strong class="kpi-money"><?= $e($money($totalSales)) ?></strong>
                <?= $deltaBadge($totalSales, $prev['total'] ?? null, false) ?>
            </div>
            <span class="tile tone-yellow"><?= $kpiIcon('sales') ?></span>
        </article>

        <article class="card stat">
            <div>
                <small>Bills issued</small>
                <strong><?= number_format($totalBills) ?></strong>
                <?= $deltaBadge($totalBills, $prev['bills'] ?? null, false) ?>
            </div>
            <span class="tile tone-blue"><?= $kpiIcon('bills') ?></span>
        </article>

        <article class="card stat">
            <div>
                <small>Average bill (LKR)</small>
                <strong class="kpi-money"><?= $e($money($avgBill)) ?></strong>
                <?= $deltaBadge($avgBill, $prev['avg'] ?? null, false) ?>
            </div>
            <span class="tile tone-green"><?= $kpiIcon('avg') ?></span>
        </article>

        <article class="card stat">
            <div>
                <small>Cancelled bills</small>
                <strong><?= number_format($cancelled) ?></strong>
                <?= $deltaBadge($cancelled, $prev['cancelled'] ?? null, true) ?>
            </div>
            <span class="tile tone-orange"><?= $kpiIcon('cancel') ?></span>
        </article>
    </section>

    <div class="report-viz-grid">
        <section class="card duty-card chart-card">
            <div class="card-section-head">
                <h3><?= $e($chartTitle) ?></h3>
                <?php if ($rangeLabel !== ''): ?>
                    <span class="muted"><?= $e($rangeLabel) ?></span>
                <?php endif; ?>
            </div>
            <div class="chart-wrap">
                <?php if ($labels !== [] && class_exists(\App\Services\ChartSvg::class)): ?>
                    <?= \App\Services\ChartSvg::bars($labels, $values, $chartTitle . (!empty($report['title']) ? ' — ' . (string) $report['title'] : '')) ?>
                <?php else: ?>
                    <div class="empty-box">
                        <strong>No chart data</strong>
                        <span>No approved sales recorded for this period.</span>
                    </div>
                <?php endif; ?>
            </div>
        </section>

        <section class="card duty-card pay-card">
            <div class="card-section-head">
                <h3>Payment breakdown</h3>
                <span class="muted">Share by tender type</span>
            </div>

            <div class="pay-list">
                <?php foreach ($payItems as [$pName, $pAmount, $pCls]):
                    $pct = $payDenom > 0.0 ? ($pAmount / $payDenom) * 100.0 : 0.0;
                    $barW = max(0.0, min(100.0, $pct));
                ?>
                    <div class="pay-item">
                        <div class="pay-row-top">
                            <span class="pay-label">
                                <span class="pay-dot <?= $pCls ?>" aria-hidden="true"></span>
                                <strong><?= $e($pName) ?></strong>
                                <span class="muted"><?= $e(number_format($pct, 1)) ?>%</span>
                            </span>
                            <span class="pay-values amount">LKR <?= $e($money($pAmount)) ?></span>
                        </div>
                        <div class="pay-track" role="progressbar" aria-valuenow="<?= (int) round($barW) ?>" aria-valuemin="0" aria-valuemax="100" aria-label="<?= $e($pName) ?> share">
                            <div class="pay-fill <?= $pCls ?>" style="width:<?= $e(number_format($barW, 1, '.', '')) ?>%"></div>
                        </div>
                    </div>
                <?php endforeach; ?>
            </div>

            <div class="pay-total-foot">
                <span class="muted">Combined total</span>
                <strong>LKR <?= $e($money($totalSales)) ?></strong>
            </div>
        </section>
    </div>

    <section class="card table-card duty-table">
        <div class="card-section-head">
            <h3>Sales breakdown</h3>
            <?php if (!empty($report['title'])): ?>
                <span class="muted"><?= $e((string) $report['title']) ?></span>
            <?php endif; ?>
        </div>

        <?php if ($table === []): ?>
            <div class="empty-box">
                <strong>No sales recorded</strong>
                <span>There are no completed bills in this period.</span>
            </div>
        <?php else: ?>
            <div class="table-wrap">
                <table>
                    <thead>
                        <tr>
                            <th><?= $e($col1) ?></th>
                            <th><?= $e($col2) ?></th>
                            <th class="r">Bills</th>
                            <th class="r">Cash (LKR)</th>
                            <th class="r">Card (LKR)</th>
                            <th class="r">Voucher (LKR)</th>
                            <th class="r">Total (LKR)</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($table as $row): ?>
                            <tr>
                                <td><strong><?= $e($row['name'] ?? '—') ?></strong></td>
                                <td class="muted"><?= $e($row['note'] ?? '—') ?></td>
                                <td class="r mono"><?= (int) ($row['bills'] ?? 0) ?></td>
                                <td class="r nowrap"><?= $e($money($row['cash'] ?? 0)) ?></td>
                                <td class="r nowrap"><?= $e($money($row['card'] ?? 0)) ?></td>
                                <td class="r nowrap"><?= $e($money($row['voucher'] ?? 0)) ?></td>
                                <td class="r amount nowrap"><?= $e($money($row['total'] ?? 0)) ?></td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                    <tfoot>
                        <tr class="tfoot-row">
                            <td colspan="2"><strong>Period total</strong></td>
                            <td class="r mono"><strong><?= number_format($totalBills) ?></strong></td>
                            <td class="r nowrap"><strong><?= $e($money($cashTotal)) ?></strong></td>
                            <td class="r nowrap"><strong><?= $e($money($cardTotal)) ?></strong></td>
                            <td class="r nowrap"><strong><?= $e($money($vouchTotal)) ?></strong></td>
                            <td class="r amount nowrap"><strong><?= $e($money($totalSales)) ?></strong></td>
                        </tr>
                    </tfoot>
                </table>
            </div>
        <?php endif; ?>
    </section>

<?php endif; ?>

<script nonce="<?= $e($cspNonce) ?>">
(function () {
    'use strict';
    var dateInput = document.getElementById('dutyReportDate');
    var form = document.getElementById('dutyReportDateForm');
    if (dateInput && form) {
        dateInput.addEventListener('change', function () {
            if (dateInput.value) {
                form.submit();
            }
        });
    }
})();
</script>
