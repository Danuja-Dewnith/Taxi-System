<?php

declare(strict_types=1);

namespace App\Models;

use Core\Model;

/**
 * Maps to the `cancelbill` table in the `taxi_f` database (zero raw SQL).
 */
class CancelBill extends Model
{
    protected static string $table = 'cancelbill';
    protected static string $primaryKey = 'refNo';

    /** @var array<int, string> */
    protected static array $fillable = [
        'refNo',
        'userId',
        'reason',
        'approved_by',
        'cancelled_at',
    ];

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
     * @param array<string, mixed> $attributes
     */
    public static function record(array $attributes): int
    {
        return self::create($attributes);
    }
}
