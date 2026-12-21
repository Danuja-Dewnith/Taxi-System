<?php

declare(strict_types=1);

namespace App\Models;

use Core\Database;
use Core\Model;
use RuntimeException;

/**
 * Maps to the `shift_operator` table (composite PK: shift_sale_id, operator_id).
 */
class ShiftOperator extends Model
{
    protected static string $table = 'shift_operator';
    protected static string $primaryKey = 'shift_sale_id';

    /** @var array<int, string> */
    protected static array $fillable = [
        'shift_sale_id',
        'operator_id',
        'joined_at',
        'left_at',
    ];

    /**
     * Idempotently attach an operator to a shift (`INSERT IGNORE` so concurrent calls never fail).
     */
    public static function addIfMissing(int $shiftSaleId, int $operatorId, ?string $joinedAt = null): void
    {
        if ($shiftSaleId <= 0 || $operatorId <= 0) {
            return;
        }
        $pdo = Database::connection();
        if ($pdo === null) {
            throw new RuntimeException('Database connection unavailable.');
        }

        $ts = $joinedAt !== null && trim($joinedAt) !== '' ? trim($joinedAt) : date('Y-m-d H:i:s');
        $stmt = $pdo->prepare(
            'INSERT IGNORE INTO `shift_operator` (`shift_sale_id`, `operator_id`, `joined_at`) VALUES (?, ?, ?)'
        );
        $stmt->execute([$shiftSaleId, $operatorId, $ts]);
    }

    /**
     * Mark `left_at` for all operators still open on a closing shift.
     */
    public static function markShiftClosed(int $shiftSaleId, string $leftAt): void
    {
        if ($shiftSaleId <= 0) {
            return;
        }
        $pdo = Database::connection();
        if ($pdo === null) {
            throw new RuntimeException('Database connection unavailable.');
        }
        $stmt = $pdo->prepare(
            'UPDATE `shift_operator` SET `left_at` = ? WHERE `shift_sale_id` = ? AND `left_at` IS NULL'
        );
        $stmt->execute([$leftAt, $shiftSaleId]);
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    public static function forShift(int $shiftSaleId): array
    {
        if ($shiftSaleId <= 0) {
            return [];
        }
        $grouped = self::forShiftIds([$shiftSaleId]);
        return $grouped[$shiftSaleId] ?? [];
    }

    /**
     * Load operators (with display name & username) grouped by `shift_sale_id`.
     *
     * @param array<int, int> $shiftSaleIds
     * @return array<int, array<int, array<string, mixed>>>
     */
    public static function forShiftIds(array $shiftSaleIds): array
    {
        $ids = array_values(array_unique(array_filter(array_map('intval', $shiftSaleIds), static fn(int $id): bool => $id > 0)));
        if ($ids === []) {
            return [];
        }

        $pdo = Database::connection();
        if ($pdo === null) {
            return [];
        }

        $placeholders = implode(',', array_fill(0, count($ids), '?'));
        $stmt = $pdo->prepare(
            "SELECT so.shift_sale_id, so.operator_id, so.joined_at, so.left_at,
                    u.username, u.name, u.access_level
             FROM shift_operator so
             JOIN admin_user_account u ON u.user_id = so.operator_id
             WHERE so.shift_sale_id IN ({$placeholders})
             ORDER BY so.joined_at ASC, so.operator_id ASC"
        );
        $stmt->execute($ids);

        $grouped = [];
        foreach ($stmt->fetchAll() as $row) {
            $sid = (int) ($row['shift_sale_id'] ?? 0);
            if ($sid > 0) {
                $grouped[$sid][] = $row;
            }
        }
        return $grouped;
    }

    /**
     * Load operators for a shift and attach per-operator `bill_count` and `total_sales`
     * calculated from non-cancelled `billdetail` records within `[started_at, ended_at)`.
     *
     * @return array<int, array<string, mixed>>
     */
    public static function forShiftWithStats(int $shiftSaleId, string $startedAt, ?string $endedAt): array
    {
        $operators = self::forShift($shiftSaleId);
        if ($operators === []) {
            return [];
        }

        $stats = [];
        $start = trim($startedAt);
        $end = ($endedAt !== null && trim($endedAt) !== '')
            ? trim($endedAt)
            : date('Y-m-d H:i:s', time() + 1);

        $pdo = Database::connection();
        if ($pdo !== null && $start !== '') {
            $stmt = $pdo->prepare(
                "SELECT LOWER(TRIM(COALESCE(operator, ''))) AS op_key,
                        COUNT(*) AS bill_count,
                        COALESCE(SUM(price), 0) AS total_sales
                 FROM billdetail
                 WHERE bdate IS NOT NULL
                   AND COALESCE(CancelState, 'N') <> 'Y'
                   AND TIMESTAMP(bdate, COALESCE(btime, '00:00:00')) >= ?
                   AND TIMESTAMP(bdate, COALESCE(btime, '00:00:00')) < ?
                 GROUP BY LOWER(TRIM(COALESCE(operator, '')))"
            );
            $stmt->execute([$start, $end]);
            foreach ($stmt->fetchAll() as $row) {
                $key = (string) ($row['op_key'] ?? '');
                if ($key !== '') {
                    $stats[$key] = [
                        'bill_count'  => (int) ($row['bill_count'] ?? 0),
                        'total_sales' => round((float) ($row['total_sales'] ?? 0), 2),
                    ];
                }
            }
        }

        foreach ($operators as $idx => $op) {
            $key = strtolower(trim((string) ($op['username'] ?? '')));
            $matched = $stats[$key] ?? null;
            $operators[$idx]['bill_count'] = $matched !== null ? $matched['bill_count'] : 0;
            $operators[$idx]['total_sales'] = $matched !== null ? $matched['total_sales'] : 0.0;
        }

        return $operators;
    }
}
