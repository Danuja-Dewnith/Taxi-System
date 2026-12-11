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
        'activeDate',
        'activeTime',
        'suspendState',
        'turn',
        'Vtype',
        'Area',
        'turnName',
        'mnfDate',
        'IssueDate',
        'ExpDate',
        'Remark',
        'Pagged',
        'RegDate',
        'currentDriver',
        'TaxiGroupID',
    ];

    /**
     * @return array<int, array<string, mixed>>
     */
    public static function allVehicles(): array
    {
        return self::query()
            ->orderBy('turn', 'ASC')
            ->get();
    }

    public static function nextTurnNumber(): int
    {
        $row = self::query()
            ->select(['turn'])
            ->orderBy('turn', 'DESC')
            ->first();

        $max = $row !== null ? (int) ($row['turn'] ?? 100) : 100;
        return max(101, $max + 1);
    }

    /**
     * @param array<string, mixed> $attributes
     */
    public static function updateVehicle(int $turn, array $attributes): int
    {
        return self::updateWhere(['turn' => $turn], $attributes, 1);
    }

    public static function setActiveState(int $turn, int $active): int
    {
        $isActive = $active === 1 ? 1 : 0;
        return self::updateWhere(
            ['turn' => $turn],
            [
                'activestate' => $isActive,
                'suspendState' => $isActive === 1 ? 0 : 1,
            ],
            1
        );
    }

    public static function setActiveStateByDriverId(string $driverId, int $active): int
    {
        $isActive = $active === 1 ? 1 : 0;
        return self::updateWhere(
            ['driverID' => $driverId],
            [
                'activestate' => $isActive,
                'suspendState' => $isActive === 1 ? 0 : 1,
            ]
        );
    }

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
