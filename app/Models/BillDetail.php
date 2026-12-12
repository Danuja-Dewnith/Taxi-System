<?php

declare(strict_types=1);

namespace App\Models;

use Core\Model;

/**
 * Maps to the `BillDetail` table in the `taxi` database (zero raw SQL).
 */
class BillDetail extends Model
{
    protected static string $table = 'BillDetail';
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
                'turn',
                'CancelState',
                'NoOfPassenger',
                'Remarks',
            ])
            ->orderBy('refNo', 'DESC')
            ->limit($limit)
            ->get();
    }
}
