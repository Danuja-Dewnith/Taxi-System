<?php

declare(strict_types=1);

namespace App\Models;

use Core\Model;

/**
 * Maps to the `vehicle_run_cycle` table in the `taxi_f` database (zero raw SQL).
 * Stores historical SRC / VRC / src_count snapshots per vehicle.
 */
class VehicleRunCycle extends Model
{
    protected static string $table = 'vehicle_run_cycle';
    protected static string $primaryKey = 'run_cycle_id';

    /** @var array<int, string> */
    protected static array $fillable = [
        'vehicle_id',
        'src',
        'vrc',
        'src_count',
        'recorded_at',
    ];

    /**
     * @return array<string, mixed>|null
     */
    public static function latestForVehicle(int $vehicleId): ?array
    {
        if ($vehicleId <= 0) {
            return null;
        }
        return self::query()
            ->where('vehicle_id', $vehicleId)
            ->orderBy('recorded_at', 'DESC')
            ->orderBy('run_cycle_id', 'DESC')
            ->first();
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    public static function historyForVehicle(int $vehicleId, int $limit = 20): array
    {
        if ($vehicleId <= 0) {
            return [];
        }
        return self::query()
            ->where('vehicle_id', $vehicleId)
            ->orderBy('recorded_at', 'DESC')
            ->orderBy('run_cycle_id', 'DESC')
            ->limit($limit)
            ->get();
    }

    /**
     * @param array<string, mixed> $attributes
     */
    public static function recordCycle(array $attributes): int
    {
        return self::create($attributes);
    }
}
