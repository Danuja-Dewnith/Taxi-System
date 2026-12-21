<?php

declare(strict_types=1);

namespace App\Models;

use Core\Database;
use Core\Model;
use RuntimeException;

/**
 * Maps to the `month_income` table in the `taxi_f` database.
 * Stores accumulated monthly income totals per vehicle (`income_month` is first day of month, e.g. 2026-12-01).
 */
class MonthIncome extends Model
{
    protected static string $table = 'month_income';
    protected static string $primaryKey = 'income_id';

    /** @var array<int, string> */
    protected static array $fillable = [
        'vehicle_id',
        'amount',
        'income_month',
    ];

    /**
     * Load monthly income rows for a set of vehicle IDs, newest month first.
     *
     * @param array<int, int> $vehicleIds
     * @return array<int, array<string, mixed>>
     */
    public static function forVehicleIds(array $vehicleIds, int $limit = 200): array
    {
        $ids = array_values(array_unique(array_filter(array_map('intval', $vehicleIds), static fn(int $id): bool => $id > 0)));
        if ($ids === []) {
            return [];
        }

        return self::query()
            ->select(['income_id', 'vehicle_id', 'amount', 'income_month', 'created_at'])
            ->whereIn('vehicle_id', $ids)
            ->orderBy('income_month', 'DESC')
            ->orderBy('income_id', 'DESC')
            ->limit($limit)
            ->get();
    }

    /**
     * Return a single vehicle's accumulated income for `$monthStart` (`YYYY-MM-01`, defaults to current month).
     */
    public static function currentForVehicle(int $vehicleId, ?string $monthStart = null): float
    {
        if ($vehicleId <= 0) {
            return 0.0;
        }
        $month = self::normalizeMonth($monthStart);
        $row = self::query()
            ->select(['amount'])
            ->where('vehicle_id', $vehicleId)
            ->where('income_month', $month)
            ->first();

        return $row !== null ? round((float) ($row['amount'] ?? 0.0), 2) : 0.0;
    }

    /**
     * Atomically add `$delta` to a vehicle's monthly income (`ON DUPLICATE KEY UPDATE`).
     * Safe to call inside an active database transaction.
     */
    public static function addAmount(int $vehicleId, float $delta, ?string $monthStart = null): void
    {
        $cleanDelta = round($delta, 2);
        if ($vehicleId <= 0 || $cleanDelta <= 0.0) {
            return;
        }
        $pdo = Database::connection();
        if ($pdo === null) {
            throw new RuntimeException('Database connection unavailable.');
        }

        $month = self::normalizeMonth($monthStart);
        $stmt = $pdo->prepare(
            'INSERT INTO `month_income` (`vehicle_id`, `amount`, `income_month`)
             VALUES (?, ?, ?)
             ON DUPLICATE KEY UPDATE `amount` = `amount` + VALUES(`amount`)'
        );
        $stmt->execute([$vehicleId, $cleanDelta, $month]);
    }

    /**
     * Subtract a cancelled bill's amount from a vehicle's monthly income (clamped at 0.00).
     * Safe to call inside an active database transaction.
     */
    public static function subtractAmount(int $vehicleId, float $delta, ?string $monthStart = null): void
    {
        $cleanDelta = round($delta, 2);
        if ($vehicleId <= 0 || $cleanDelta <= 0.0) {
            return;
        }
        $pdo = Database::connection();
        if ($pdo === null) {
            throw new RuntimeException('Database connection unavailable.');
        }

        $month = self::normalizeMonth($monthStart);
        $stmt = $pdo->prepare(
            'UPDATE `month_income`
             SET `amount` = GREATEST(0.00, `amount` - ?)
             WHERE `vehicle_id` = ? AND `income_month` = ?
             LIMIT 1'
        );
        $stmt->execute([$cleanDelta, $vehicleId, $month]);
    }

    /**
     * Count active vehicles whose current-month income has reached or exceeded `$cap`.
     */
    public static function countActiveAtCap(float $cap, ?string $monthStart = null): int
    {
        if ($cap <= 0.0) {
            return 0;
        }
        $pdo = Database::connection();
        if ($pdo === null) {
            return 0;
        }

        $month = self::normalizeMonth($monthStart);
        $stmt = $pdo->prepare(
            "SELECT COUNT(*)
             FROM vehicle v
             JOIN month_income mi ON mi.vehicle_id = v.vehicle_id AND mi.income_month = ?
             WHERE v.status = 'active' AND mi.amount >= ?"
        );
        $stmt->execute([$month, $cap]);
        return (int) ($stmt->fetchColumn() ?: 0);
    }

    public static function normalizeMonth(?string $raw): string
    {
        $clean = trim((string) ($raw ?? ''));
        if ($clean !== '' && preg_match('/^(\d{4}-\d{2})/', $clean, $m) === 1) {
            return $m[1] . '-01';
        }
        return date('Y-m-01');
    }
}
