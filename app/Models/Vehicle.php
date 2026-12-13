<?php

declare(strict_types=1);

namespace App\Models;

use Core\Model;

/**
 * Maps to the `vehicle` table in the `taxi` database (zero raw SQL).
 */
class Vehicle extends Model
{
    protected static string $table = 'vehicle';
    protected static string $primaryKey = 'vehicle_id';

    /** @var array<int, string> */
    protected static array $fillable = [
        'registration_no',
        'actype',
        'capacity',
        'vehicle_type',
        'owner_id',
        'driver_id',
        'turn_id',
        'is_active',
        'is_suspended',
        'monthly_income',
        'active_date',
        'active_time',
        'src',
        'vrc',
        'vehicle_count',
        'src_count',
        'manufacture_date',
        'issue_date',
        'expiry_date',
        'registration_date',
        'area',
        'remark',
        'pagged',
        'current_driver',
        'taxi_group_id',
    ];

    /**
     * @return array<int, array<string, mixed>>
     */
    public static function allVehicles(): array
    {
        return self::query()
            ->orderBy('vehicle_id', 'ASC')
            ->get();
    }

    /**
     * @return array<string, mixed>|null
     */
    public static function findById(int $vehicleId): ?array
    {
        if ($vehicleId <= 0) {
            return null;
        }
        return self::find($vehicleId);
    }

    /**
     * @return array<string, mixed>|null
     */
    public static function findByRegistrationNo(string $regNo): ?array
    {
        $clean = strtoupper(trim($regNo));
        if ($clean === '') {
            return null;
        }

        $direct = self::query()
            ->select(['vehicle_id', 'registration_no'])
            ->where('registration_no', $clean)
            ->first();

        if ($direct !== null) {
            return $direct;
        }

        $compact = preg_replace('/\s+/', '', $clean) ?? $clean;
        $rows = self::query()->select(['vehicle_id', 'registration_no'])->get();
        foreach ($rows as $row) {
            $candidate = strtoupper(preg_replace('/\s+/', '', (string) ($row['registration_no'] ?? '')) ?? '');
            if ($candidate === $compact) {
                return $row;
            }
        }

        return null;
    }

    /**
     * Insert a new vehicle and return the auto-increment `vehicle_id`.
     *
     * @param array<string, mixed> $attributes
     */
    public static function createVehicle(array $attributes): int
    {
        return self::create($attributes);
    }

    /**
     * @param array<string, mixed> $attributes
     */
    public static function updateVehicle(int $vehicleId, array $attributes): int
    {
        return self::updateWhere(['vehicle_id' => $vehicleId], $attributes, 1);
    }

    public static function setActiveState(int $vehicleId, int $active): int
    {
        $isActive = $active === 1 ? 1 : 0;
        $payload = [
            'is_active' => $isActive,
        ];
        if ($isActive === 1) {
            $payload['active_date'] = date('Y-m-d');
            $payload['active_time'] = date('H:i:s');
        }
        return self::updateWhere(['vehicle_id' => $vehicleId], $payload, 1);
    }

    public static function setSuspendedState(int $vehicleId, int $suspended): int
    {
        $isSuspended = $suspended === 1 ? 1 : 0;
        $payload = [
            'is_suspended' => $isSuspended,
        ];
        if ($isSuspended === 1) {
            $payload['is_active'] = 0;
        }
        return self::updateWhere(['vehicle_id' => $vehicleId], $payload, 1);
    }

    /**
     * @param int|string $driverId
     */
    public static function setActiveStateByDriverId($driverId, int $active): int
    {
        $id = is_int($driverId) ? $driverId : (ctype_digit(trim((string) $driverId)) ? (int) trim((string) $driverId) : 0);
        if ($id <= 0) {
            return 0;
        }
        $isActive = $active === 1 ? 1 : 0;
        return self::updateWhere(
            ['driver_id' => $id],
            ['is_active' => $isActive]
        );
    }

    /**
     * @param int|string $driverId
     * @return array<string, mixed>|null
     */
    public static function findByDriverId($driverId): ?array
    {
        $id = is_int($driverId) ? $driverId : (ctype_digit(trim((string) $driverId)) ? (int) trim((string) $driverId) : 0);
        if ($id <= 0) {
            return null;
        }

        return self::query()
            ->select([
                'vehicle_id',
                'registration_no',
                'actype',
                'capacity',
                'vehicle_type',
                'owner_id',
                'driver_id',
                'turn_id',
                'is_active',
                'is_suspended',
                'expiry_date',
                'area',
                'taxi_group_id',
            ])
            ->where('driver_id', $id)
            ->orderBy('is_active', 'DESC')
            ->orderBy('vehicle_id', 'DESC')
            ->first();
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    public static function findByOwnerId(int $ownerId): array
    {
        if ($ownerId <= 0) {
            return [];
        }

        return self::query()
            ->where('owner_id', $ownerId)
            ->orderBy('is_active', 'DESC')
            ->orderBy('vehicle_id', 'ASC')
            ->get();
    }

    public static function countAll(): int
    {
        return self::query()->count();
    }

    public static function countActive(): int
    {
        return self::query()
            ->where('is_active', 1)
            ->where('is_suspended', 0)
            ->count();
    }
}
