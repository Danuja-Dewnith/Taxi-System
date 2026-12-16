<?php

declare(strict_types=1);

namespace App\Models;

use Core\Model;

/**
 * Maps to the `vehicle_type` master table in the `taxi_f` database (zero raw SQL).
 *
 * Normalized Option A rows (one row per valid type + capacity):
 *   Car   - F0
 *   Wagon - F0, F1
 *   Van   - F1, F2, F3
 */
class VehicleType extends Model
{
    protected static string $table = 'vehicle_type';
    protected static string $primaryKey = 'vehicle_type_id';

    /** @var array<int, string> */
    protected static array $fillable = [
        'type_name',
        'capacity',
        'is_active',
    ];

    /** @var array<string, string> */
    public const CAPACITY_LABELS = [
        'F0' => 'F0 — Car / Wagon',
        'F1' => 'F1 — Van / Wagon',
        'F2' => 'F2 — Van',
        'F3' => 'F3 — Van',
    ];

    /**
     * @return array<int, array<string, mixed>>
     */
    public static function allTypes(): array
    {
        return self::query()
            ->orderBy('vehicle_type_id', 'ASC')
            ->get();
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    public static function activeTypes(): array
    {
        return self::query()
            ->where('is_active', 1)
            ->orderBy('vehicle_type_id', 'ASC')
            ->get();
    }

    /**
     * @return array<string, mixed>|null
     */
    public static function findById(int $vehicleTypeId): ?array
    {
        if ($vehicleTypeId <= 0) {
            return null;
        }
        return self::find($vehicleTypeId);
    }

    /**
     * Look up the exact `vehicle_type` row matching `(type_name, capacity)`.
     *
     * @return array<string, mixed>|null
     */
    public static function findByTypeAndCapacity(string $typeName, string $capacity, bool $activeOnly = false): ?array
    {
        $cleanType = trim($typeName);
        $cleanCap = strtoupper(trim($capacity));
        if ($cleanType === '' || $cleanCap === '') {
            return null;
        }

        $q = self::query()
            ->where('type_name', $cleanType)
            ->where('capacity', $cleanCap);

        if ($activeOnly) {
            $q->where('is_active', 1);
        }

        return $q->first();
    }

    /**
     * Return an ID => ['type_name' => string, 'capacity' => string] map for fast in-memory resolution.
     *
     * @return array<int, array{type_name: string, capacity: string}>
     */
    public static function detailsMap(): array
    {
        $map = [];
        foreach (self::allTypes() as $row) {
            $id = (int) ($row['vehicle_type_id'] ?? 0);
            $name = trim((string) ($row['type_name'] ?? ''));
            $cap = strtoupper(trim((string) ($row['capacity'] ?? '')));
            if ($id > 0 && $name !== '') {
                $map[$id] = [
                    'type_name' => $name,
                    'capacity' => $cap,
                ];
            }
        }
        return $map;
    }

    /**
     * Return an ID => type_name map.
     *
     * @return array<int, string>
     */
    public static function nameMap(): array
    {
        $map = [];
        foreach (self::detailsMap() as $id => $info) {
            $map[$id] = $info['type_name'];
        }
        return $map;
    }

    /**
     * Group active vehicle_type rows by distinct `type_name` with their allowed capacities CSV
     * for clean Vehicle Type -> Capacity linked dropdowns.
     *
     * @param array<int, array<string, mixed>> $rows
     * @return array<int, array{name: string, capacities: string}>
     */
    public static function groupByTypeName(array $rows): array
    {
        $grouped = [];
        foreach ($rows as $row) {
            if ((int) ($row['is_active'] ?? 1) !== 1) {
                continue;
            }
            $name = trim((string) ($row['type_name'] ?? ''));
            $cap = strtoupper(trim((string) ($row['capacity'] ?? '')));
            if ($name === '' || $cap === '') {
                continue;
            }
            if (!isset($grouped[$name])) {
                $grouped[$name] = [];
            }
            if (!in_array($cap, $grouped[$name], true)) {
                $grouped[$name][] = $cap;
            }
        }

        $result = [];
        foreach ($grouped as $name => $caps) {
            $result[] = [
                'name' => $name,
                'capacities' => implode(',', $caps),
            ];
        }
        return $result;
    }
}
