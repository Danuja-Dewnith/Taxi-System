<?php

declare(strict_types=1);

namespace App\Models;

use Core\Model;

/**
 * Maps to the `Vehicle` table in the `taxi` database (zero raw SQL).
 */
class Vehicle extends Model
{
    protected static string $table = 'Vehicle';
    protected static string $primaryKey = 'turn';

    /** @var array<int, string> */
    protected static array $fillable = [
        'Vnumber',
        'actype',
        'capasity',
        'driverID',
        'ownerID',
        'activestate',
        'suspendState',
        'turn',
        'Vtype',
        'turnName',
        'currentDriver',
        'TaxiGroupID',
    ];

    /**
     * @return array<string, mixed>|null
     */
    public static function findByDriverId(string $driverId): ?array
    {
        return self::query()
            ->select([
                'Vnumber',
                'actype',
                'capasity',
                'driverID',
                'ownerID',
                'activestate',
                'suspendState',
                'turn',
                'Vtype',
                'turnName',
                'ExpDate',
            ])
            ->where('driverID', $driverId)
            ->orderBy('activestate', 'DESC')
            ->first();
    }

    public static function countAll(): int
    {
        return self::query()->count();
    }

    public static function countActive(): int
    {
        return self::query()
            ->where('activestate', 1)
            ->where('suspendState', 0)
            ->count();
    }
}
