<?php

declare(strict_types=1);

namespace App\Models;

use Core\Model;

/**
 * Maps to the normalized `passenger` table in the `taxi_f` database (zero raw SQL).
 */
class Pasenger extends Model
{
    protected static string $table = 'passenger';
    protected static string $primaryKey = 'passenger_id';

    /** @var array<int, string> */
    protected static array $fillable = [
        'passenger_name',
        'nic_number',
        'refNo',
    ];

    /**
     * Return primary passenger summary indexed by `refNo`.
     *
     * @param array<int, int> $refNos
     * @return array<int, array<string, mixed>>
     */
    public static function mapByRefNos(array $refNos): array
    {
        if ($refNos === []) {
            return [];
        }

        $rows = self::query()
            ->select(['passenger_id', 'passenger_name', 'nic_number', 'refNo'])
            ->whereIn('refNo', $refNos)
            ->orderBy('passenger_id', 'ASC')
            ->get();

        $map = [];
        foreach ($rows as $row) {
            $ref = (int) ($row['refNo'] ?? 0);
            if ($ref <= 0) {
                continue;
            }
            if (!isset($map[$ref])) {
                $map[$ref] = $row;
            }
        }
        return $map;
    }
}
