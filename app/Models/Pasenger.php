<?php

declare(strict_types=1);

namespace App\Models;

use Core\Model;
use Core\Security;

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
     * Insert a passenger row, automatically protecting any non-empty NIC/Passport
     * as `<masked>$<HMAC-SHA-512>` inside the existing `nic_number` column.
     *
     * @param array<string, mixed> $attributes
     */
    public static function create(array $attributes): int
    {
        if (isset($attributes['nic_number']) && is_string($attributes['nic_number'])) {
            $raw = trim($attributes['nic_number']);
            $attributes['nic_number'] = $raw !== '' ? Security::hashNic($raw) : null;
        }

        return parent::create($attributes);
    }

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

    /**
     * All passengers of a single bill, in the order they were entered.
     *
     * @return array<int, array<string, mixed>>
     */
    public static function forBill(int $refNo): array
    {
        if ($refNo <= 0) {
            return [];
        }

        return self::query()
            ->select(['passenger_id', 'passenger_name', 'nic_number', 'refNo'])
            ->where('refNo', $refNo)
            ->orderBy('passenger_id', 'ASC')
            ->get();
    }

    /**
     * All passengers for several bills, grouped by `refNo`.
     *
     * @param array<int, int> $refNos
     * @return array<int, array<int, array<string, mixed>>>
     */
    public static function groupByRefNos(array $refNos): array
    {
        $refNos = array_values(array_unique(array_filter(array_map('intval', $refNos), static fn(int $r): bool => $r > 0)));
        if ($refNos === []) {
            return [];
        }

        $rows = self::query()
            ->select(['passenger_id', 'passenger_name', 'nic_number', 'refNo'])
            ->whereIn('refNo', $refNos)
            ->orderBy('passenger_id', 'ASC')
            ->get();

        $grouped = [];
        foreach ($rows as $row) {
            $grouped[(int) ($row['refNo'] ?? 0)][] = $row;
        }
        return $grouped;
    }
}
