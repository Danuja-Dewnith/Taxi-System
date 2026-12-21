<?php

declare(strict_types=1);

namespace App\Models;

use Core\Database;
use Core\Model;
use PDOException;
use RuntimeException;
use Throwable;

/**
 * Maps to the `billdetail` table in the `taxi_f` database (zero raw SQL).
 */
class BillDetail extends Model
{
    protected static string $table = 'billdetail';
    protected static string $primaryKey = 'refNo';

    /** @var array<int, string> */
    protected static array $fillable = [
        'refNo',
        'price',
        'operator',
        'extMiles',
        'extDrops',
        'actype',
        'DesNO',
        'btime',
        'bdate',
        'BillType',
        'turn_id',
        'CancelState',
        'NoOfPassenger',
        'NoOfBages',
        'Remarks',
        'capacity',
    ];

    public static function countAll(): int
    {
        return self::query()->count();
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    public static function recent(int $limit = 5): array
    {
        return self::query()
            ->select([
                'refNo',
                'price',
                'operator',
                'extMiles',
                'extDrops',
                'actype',
                'DesNO',
                'btime',
                'bdate',
                'BillType',
                'turn_id',
                'CancelState',
                'NoOfPassenger',
                'NoOfBages',
                'Remarks',
                'capacity',
            ])
            ->orderBy('refNo', 'DESC')
            ->limit($limit)
            ->get();
    }

    /**
     * Load bills / trips for a set of turn IDs, newest first.
     *
     * @param array<int, int> $turnIds
     * @return array<int, array<string, mixed>>
     */
    public static function forTurnIds(array $turnIds, int $limit = 150): array
    {
        $ids = array_values(array_unique(array_filter(array_map('intval', $turnIds), static fn(int $id): bool => $id > 0)));
        if ($ids === []) {
            return [];
        }

        return self::query()
            ->select([
                'refNo',
                'price',
                'operator',
                'extMiles',
                'extDrops',
                'actype',
                'DesNO',
                'btime',
                'bdate',
                'BillType',
                'turn_id',
                'CancelState',
                'NoOfPassenger',
                'NoOfBages',
                'Remarks',
                'capacity',
            ])
            ->whereIn('turn_id', $ids)
            ->orderBy('bdate', 'DESC')
            ->orderBy('btime', 'DESC')
            ->orderBy('refNo', 'DESC')
            ->limit($limit)
            ->get();
    }

    /**
     * Next free bill reference number (refNo is not auto-increment in the schema).
     */
    public static function nextRefNo(): int
    {
        $row = self::query()
            ->select(['refNo'])
            ->orderBy('refNo', 'DESC')
            ->first();

        return max(10001, (int) ($row['refNo'] ?? 10000) + 1);
    }

    /**
     * Save one bill and all of its passengers in a single transaction.
     * Either everything is stored, or nothing is. Retries if two operators
     * happen to get the same reference number at the same moment.
     *
     * @param array<string, mixed> $bill  Columns of `billdetail` (refNo is assigned here)
     * @param array<int, array<string, mixed>> $passengers Each: passenger_name, nic_number
     * @param callable|null $alsoSave Runs inside the bill transaction after passengers are inserted
     * @return int The new bill reference number
     */
    public static function issue(array $bill, array $passengers, ?callable $alsoSave = null): int
    {
        $pdo = Database::connection();
        if ($pdo === null) {
            throw new RuntimeException('Database connection is unavailable.');
        }

        $attempt = 0;
        while (true) {
            $attempt++;
            try {
                $pdo->beginTransaction();

                $refNo = self::nextRefNo();
                self::create(['refNo' => $refNo] + $bill);

                foreach ($passengers as $passenger) {
                    Pasenger::create([
                        'passenger_name' => $passenger['passenger_name'],
                        'nic_number' => $passenger['nic_number'] ?? null,
                        'refNo' => $refNo,
                    ]);
                }

                if ($alsoSave !== null) {
                    $alsoSave();
                }

                $pdo->commit();
                return $refNo;
            } catch (Throwable $error) {
                if ($pdo->inTransaction()) {
                    $pdo->rollBack();
                }

                // Two counters grabbing the same number (duplicate key) or MySQL asking us to
                // retry after a lock clash (deadlock / lock wait): wait a moment and try again.
                $driverCode = $error instanceof PDOException ? (int) ($error->errorInfo[1] ?? 0) : 0;
                $retryable = $driverCode === 1062 || $driverCode === 1213 || $driverCode === 1205;
                if ($retryable && $attempt < 12) {
                    usleep(random_int(5000, 60000));
                    continue;
                }
                throw $error;
            }
        }
    }

    /**
     * @return array<string, mixed>|null
     */
    public static function findByRefNo(int $refNo): ?array
    {
        if ($refNo <= 0) {
            return null;
        }
        return self::query()->where('refNo', $refNo)->first();
    }

    /**
     * Issued (non-cancelled) bill count and sales total for a given date (defaults to today).
     *
     * @return array{count: int, total: float}
     */
    public static function daySummary(?string $date = null): array
    {
        $pdo = Database::connection();
        if ($pdo === null) {
            throw new RuntimeException('Database connection unavailable.');
        }
        $day = $date !== null && preg_match('/^\d{4}-\d{2}-\d{2}$/', $date) === 1 ? $date : date('Y-m-d');
        $stmt = $pdo->prepare(
            "SELECT COUNT(*) AS c, COALESCE(SUM(price), 0) AS t
             FROM billdetail
             WHERE bdate = ? AND COALESCE(CancelState, 'N') <> 'Y'"
        );
        $stmt->execute([$day]);
        $row = $stmt->fetch() ?: [];

        return ['count' => (int) ($row['c'] ?? 0), 'total' => round((float) ($row['t'] ?? 0), 2)];
    }
}
