<?php

declare(strict_types=1);

namespace App\Models;

use Core\Model;

/**
 * Maps to the `billdetail` table in the `taxi_f` database (zero raw SQL).
 */
class BillDetail extends Model
{
    protected static string $table = 'billdetail';
    protected static string $primaryKey = 'refNo';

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
}
