<?php

declare(strict_types=1);

namespace App\Models;

use Core\Model;

/**
 * Maps to the `month_income` table in the `taxi_f` database (zero raw SQL).
 * Stores monthly income totals per vehicle (`income_month` is first day of month, e.g. 2026-12-01).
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
}
