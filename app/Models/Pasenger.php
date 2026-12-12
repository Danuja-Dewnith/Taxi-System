<?php

declare(strict_types=1);

namespace App\Models;

use Core\Model;

/**
 * Maps to the `Pasenger` table in the `taxi` database (zero raw SQL).
 */
class Pasenger extends Model
{
    protected static string $table = 'Pasenger';
    protected static string $primaryKey = 'refNo';

    /**
     * Return passenger records indexed by refNo.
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
            ->select(['refNo', 'P1Name', 'P2Name', 'P3Name', 'Id1'])
            ->whereIn('refNo', $refNos)
            ->get();

        $map = [];
        foreach ($rows as $row) {
            $map[(int) $row['refNo']] = $row;
        }
        return $map;
    }
}
