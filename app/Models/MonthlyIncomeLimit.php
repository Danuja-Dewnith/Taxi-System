<?php

declare(strict_types=1);

namespace App\Models;

use Core\Model;

/**
 * Maps to the `monthlyincome` table in the `taxi_f` database.
 * Stores the global monthly income benchmark (maximum cap) that no single vehicle
 * is allowed to exceed within a calendar month.
 */
class MonthlyIncomeLimit extends Model
{
    protected static string $table = 'monthlyincome';
    protected static string $primaryKey = 'monthlyincome_id';

    /** @var array<int, string> */
    protected static array $fillable = [
        'value',
    ];

    /**
     * Return the active per-vehicle monthly income benchmark in LKR,
     * or null when no positive benchmark is configured.
     */
    public static function currentLimit(): ?float
    {
        $row = self::query()
            ->select(['monthlyincome_id', 'value'])
            ->orderBy('monthlyincome_id', 'DESC')
            ->limit(1)
            ->first();

        if ($row === null || $row['value'] === null) {
            return null;
        }

        $val = round((float) $row['value'], 2);
        return $val > 0 ? $val : null;
    }

    /**
     * Update the active monthly income benchmark (or insert one if the table is empty).
     * Passing 0.0 disables cap enforcement by storing 0.00.
     */
    public static function setLimit(float $amount): void
    {
        $clean = round(max(0.0, $amount), 2);
        $latest = self::query()
            ->select(['monthlyincome_id'])
            ->orderBy('monthlyincome_id', 'DESC')
            ->limit(1)
            ->first();

        if ($latest !== null && (int) ($latest['monthlyincome_id'] ?? 0) > 0) {
            self::updateWhere(
                ['monthlyincome_id' => (int) $latest['monthlyincome_id']],
                ['value' => $clean],
                1
            );
            return;
        }

        self::create(['value' => $clean]);
    }
}
