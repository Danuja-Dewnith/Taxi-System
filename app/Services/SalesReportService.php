<?php

declare(strict_types=1);

namespace App\Services;

use App\Models\ShiftSale;
use App\Models\ShiftType;
use Core\Database;
use DateTimeImmutable;

/**
 * Aggregates Duty Manager approved (and synced) shift sales into
 * Daily, Weekly, and Monthly executive sales reports.
 */
class SalesReportService
{
    /** @var array<int, string> */
    public const PERIODS = ['daily', 'weekly', 'monthly'];

    /**
     * Build a complete report payload for the given period and anchor date.
     *
     * @return array{
     *   period: string,
     *   from: string,
     *   to: string,
     *   title: string,
     *   prevAnchor: string,
     *   nextAnchor: ?string,
     *   kpis: array{total: float, bills: int, cancelled: int, cash: float, card: float, voucher: float, avg: float},
     *   prev: array{total: float, bills: int, cancelled: int, cash: float, card: float, voucher: float, avg: float},
     *   labels: array<int, string>,
     *   values: array<int, float>,
     *   chartTitle: string,
     *   table: array<int, array{name: string, note: string, bills: int, cash: float, card: float, voucher: float, total: float}>,
     *   tableHead: array{0: string, 1: string}
     * }
     */
    public function build(string $period, DateTimeImmutable $anchor, ?DateTimeImmutable $today = null): array
    {
        $cleanPeriod = in_array($period, self::PERIODS, true) ? $period : 'daily';
        $todayDay = ($today ?? new DateTimeImmutable('today'))->setTime(0, 0);
        $anchorDay = $anchor->setTime(0, 0);

        if ($cleanPeriod === 'weekly') {
            $dow = (int) $anchorDay->format('N'); // 1 (Mon) .. 7 (Sun)
            $fromDt = $anchorDay->modify('-' . ($dow - 1) . ' days');
            $toDt = $fromDt->modify('+6 days');
            $prevFromDt = $fromDt->modify('-7 days');
            $prevToDt = $fromDt->modify('-1 day');
            $nextStartDt = $fromDt->modify('+7 days');
            $title = $fromDt->format('Y') === $toDt->format('Y')
                ? $fromDt->format('j M') . ' – ' . $toDt->format('j M Y')
                : $fromDt->format('j M Y') . ' – ' . $toDt->format('j M Y');
        } elseif ($cleanPeriod === 'monthly') {
            $fromDt = $anchorDay->modify('first day of this month');
            $toDt = $fromDt->modify('last day of this month');
            $prevFromDt = $fromDt->modify('-1 month');
            $prevToDt = $prevFromDt->modify('last day of this month');
            $nextStartDt = $fromDt->modify('+1 month');
            $title = $fromDt->format('F Y');
        } else {
            $fromDt = $anchorDay;
            $toDt = $anchorDay;
            $prevFromDt = $anchorDay->modify('-1 day');
            $prevToDt = $prevFromDt;
            $nextStartDt = $anchorDay->modify('+1 day');
            $title = $anchorDay->format('j M Y');
        }

        $from = $fromDt->format('Y-m-d');
        $to = $toDt->format('Y-m-d');
        $prevAnchor = $prevFromDt->format('Y-m-d');
        $nextAnchor = $nextStartDt <= $todayDay ? $nextStartDt->format('Y-m-d') : null;

        $rows = ShiftSale::approvedBetween($from, $to);
        $prevRows = ShiftSale::approvedBetween($prevFromDt->format('Y-m-d'), $prevToDt->format('Y-m-d'));
        $typeMap = ShiftType::mapById();

        $kpis = $this->summarise($rows);
        $prev = $this->summarise($prevRows);

        if ($cleanPeriod === 'daily') {
            [$labels, $values] = $this->hourly($rows);
            $chartTitle = 'Sales by hour';
            $tableHead = ['Shift', 'Window'];
            $table = $this->dailyTable($rows, $typeMap);
        } elseif ($cleanPeriod === 'weekly') {
            [$labels, $values, $table] = $this->dailySeries($fromDt, $toDt, $rows, $typeMap, true);
            $chartTitle = 'Sales by day';
            $tableHead = ['Day', 'Shifts'];
        } else {
            [$labels, $values, $table] = $this->dailySeries($fromDt, $toDt, $rows, $typeMap, false);
            $chartTitle = 'Sales by day';
            $tableHead = ['Day', 'Shifts'];
        }

        return [
            'period'     => $cleanPeriod,
            'from'       => $from,
            'to'         => $to,
            'title'      => $title,
            'prevAnchor' => $prevAnchor,
            'nextAnchor' => $nextAnchor,
            'kpis'       => $kpis,
            'prev'       => $prev,
            'labels'     => $labels,
            'values'     => $values,
            'chartTitle' => $chartTitle,
            'table'      => $table,
            'tableHead'  => $tableHead,
        ];
    }

    /**
     * Compute aggregate KPIs from a set of `shift_sale` rows.
     *
     * @param array<int, array<string, mixed>> $rows
     * @return array{total: float, bills: int, cancelled: int, cash: float, card: float, voucher: float, avg: float}
     */
    private function summarise(array $rows): array
    {
        $total = 0.0;
        $bills = 0;
        $cancelled = 0;
        $cash = 0.0;
        $card = 0.0;
        $voucher = 0.0;

        foreach ($rows as $r) {
            $total += (float) ($r['total_sales'] ?? 0);
            $bills += (int) ($r['bill_count'] ?? 0);
            $cancelled += (int) ($r['cancelled_count'] ?? 0);
            $cash += (float) ($r['cash_total'] ?? 0);
            $card += (float) ($r['card_total'] ?? 0);
            $voucher += (float) ($r['voucher_total'] ?? 0);
        }

        $totalRounded = round($total, 2);
        $avg = $bills > 0 ? round($totalRounded / $bills, 2) : 0.0;

        return [
            'total'     => $totalRounded,
            'bills'     => $bills,
            'cancelled' => $cancelled,
            'cash'      => round($cash, 2),
            'card'      => round($card, 2),
            'voucher'   => round($voucher, 2),
            'avg'       => $avg,
        ];
    }

    /**
     * Hourly sales totals (`00`..`23`) across all approved SYSTEM shifts in `$rows`.
     * Queries each shift's `[started_at, ended_at)` timestamp window so overnight and
     * 24-hour shifts (`C Night`, `D Full Day`) include their post-midnight bills.
     *
     * @param array<int, array<string, mixed>> $rows
     * @return array{0: array<int, string>, 1: array<int, float>}
     */
    private function hourly(array $rows): array
    {
        $buckets = array_fill(0, 24, 0.0);
        $pdo = Database::connection();

        if ($pdo !== null) {
            $stmt = $pdo->prepare(
                "SELECT HOUR(COALESCE(btime, '00:00:00')) AS hr,
                        COALESCE(SUM(price), 0) AS amt
                 FROM billdetail
                 WHERE bdate IS NOT NULL
                   AND COALESCE(CancelState, 'N') <> 'Y'
                   AND TIMESTAMP(bdate, COALESCE(btime, '00:00:00')) >= ?
                   AND TIMESTAMP(bdate, COALESCE(btime, '00:00:00')) < ?
                 GROUP BY HOUR(COALESCE(btime, '00:00:00'))"
            );

            foreach ($rows as $r) {
                if (strtoupper(trim((string) ($r['sale_type'] ?? ''))) !== 'SYSTEM') {
                    continue;
                }
                $startedAt = trim((string) ($r['started_at'] ?? ''));
                $endedAt = trim((string) ($r['ended_at'] ?? ''));
                if ($startedAt === '' || $endedAt === '') {
                    continue;
                }

                $stmt->execute([$startedAt, $endedAt]);
                foreach ($stmt->fetchAll() as $bucket) {
                    $hr = (int) ($bucket['hr'] ?? -1);
                    if ($hr >= 0 && $hr <= 23) {
                        $buckets[$hr] = round($buckets[$hr] + (float) ($bucket['amt'] ?? 0), 2);
                    }
                }
            }
        }

        $labels = [];
        $values = [];
        for ($h = 0; $h < 24; $h++) {
            $labels[] = sprintf('%02d', $h);
            $values[] = round($buckets[$h], 2);
        }

        return [$labels, $values];
    }

    /**
     * Build per-shift breakdown rows for the daily report table.
     *
     * @param array<int, array<string, mixed>> $rows
     * @param array<int, array<string, mixed>> $typeMap
     * @return array<int, array{name: string, note: string, bills: int, cash: float, card: float, voucher: float, total: float}>
     */
    private function dailyTable(array $rows, array $typeMap): array
    {
        $table = [];
        foreach ($rows as $r) {
            $tid = (int) ($r['shift_type_id'] ?? 0);
            $type = $typeMap[$tid] ?? null;
            $code = trim((string) ($type['code'] ?? ''));
            $typeName = trim((string) ($type['name'] ?? ('Shift #' . $tid)));
            $name = $code !== '' ? ($code . ' · ' . $typeName) : $typeName;

            $isManual = strtoupper(trim((string) ($r['sale_type'] ?? ''))) === 'MANUAL';
            $startTs = !empty($r['started_at']) ? strtotime((string) $r['started_at']) : false;
            $endTs = !empty($r['ended_at']) ? strtotime((string) $r['ended_at']) : false;
            $startHm = $startTs !== false ? date('H:i', $startTs) : substr((string) ($type['start_time'] ?? ''), 0, 5);
            $endHm = $endTs !== false ? date('H:i', $endTs) : substr((string) ($type['end_time'] ?? ''), 0, 5);
            $window = ($startHm !== '' && $endHm !== '') ? ($startHm . ' – ' . $endHm) : '—';
            $note = ($isManual ? 'Manual · ' : 'System · ') . $window;

            $table[] = [
                'name'    => $name,
                'note'    => $note,
                'bills'   => (int) ($r['bill_count'] ?? 0),
                'cash'    => round((float) ($r['cash_total'] ?? 0), 2),
                'card'    => round((float) ($r['card_total'] ?? 0), 2),
                'voucher' => round((float) ($r['voucher_total'] ?? 0), 2),
                'total'   => round((float) ($r['total_sales'] ?? 0), 2),
            ];
        }

        return $table;
    }

    /**
     * Build day-by-day chart series and breakdown table for weekly and monthly reports.
     *
     * @param array<int, array<string, mixed>> $rows
     * @param array<int, array<string, mixed>> $typeMap
     * @return array{
     *   0: array<int, string>,
     *   1: array<int, float>,
     *   2: array<int, array{name: string, note: string, bills: int, cash: float, card: float, voucher: float, total: float}>
     * }
     */
    private function dailySeries(
        DateTimeImmutable $fromDt,
        DateTimeImmutable $toDt,
        array $rows,
        array $typeMap,
        bool $isWeekly
    ): array {
        $byDate = [];
        foreach ($rows as $r) {
            $dateKey = substr((string) ($r['shift_date'] ?? ''), 0, 10);
            if ($dateKey !== '') {
                $byDate[$dateKey][] = $r;
            }
        }

        $labels = [];
        $values = [];
        $table = [];

        $cursor = $fromDt;
        while ($cursor <= $toDt) {
            $key = $cursor->format('Y-m-d');
            $dayRows = $byDate[$key] ?? [];

            $bills = 0;
            $cash = 0.0;
            $card = 0.0;
            $voucher = 0.0;
            $total = 0.0;
            $codes = [];

            foreach ($dayRows as $r) {
                $bills += (int) ($r['bill_count'] ?? 0);
                $cash += (float) ($r['cash_total'] ?? 0);
                $card += (float) ($r['card_total'] ?? 0);
                $voucher += (float) ($r['voucher_total'] ?? 0);
                $total += (float) ($r['total_sales'] ?? 0);

                $tid = (int) ($r['shift_type_id'] ?? 0);
                $code = trim((string) ($typeMap[$tid]['code'] ?? ''));
                if ($code !== '') {
                    $codes[] = $code;
                }
            }

            $totalRounded = round($total, 2);
            $labels[] = $isWeekly ? $cursor->format('D') : $cursor->format('j');
            $values[] = $totalRounded;

            if ($dayRows !== []) {
                $count = count($dayRows);
                $uniqueCodes = array_values(array_unique($codes));
                $note = $count . ($count === 1 ? ' shift' : ' shifts');
                if ($uniqueCodes !== []) {
                    $note .= ' (' . implode(', ', $uniqueCodes) . ')';
                }

                $table[] = [
                    'name'    => $isWeekly ? $cursor->format('D, j M') : $cursor->format('j M (D)'),
                    'note'    => $note,
                    'bills'   => $bills,
                    'cash'    => round($cash, 2),
                    'card'    => round($card, 2),
                    'voucher' => round($voucher, 2),
                    'total'   => $totalRounded,
                ];
            }

            $cursor = $cursor->modify('+1 day');
        }

        return [$labels, $values, $table];
    }
}
