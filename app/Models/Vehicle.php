<?php

declare(strict_types=1);

namespace App\Models;

use Core\Model;
use PDOException;
use RuntimeException;

/**
 * Maps to the `vehicle` table in the `taxi_f` database (zero raw SQL).
 * Vehicle type name & capacity are resolved dynamically via `vehicle_type_id` -> `vehicle_type`.
 */
class Vehicle extends Model
{
    protected static string $table = 'vehicle';
    protected static string $primaryKey = 'vehicle_id';

    public const STATUSES = ['active', 'inactive', 'suspended'];

    /** @var array<int, string> */
    protected static array $fillable = [
        'registration_no',
        'rfid_uid',
        'actype',
        'vehicle_type_id',
        'owner_id',
        'driver_id',
        'turn_id',
        'status',
        'active_date',
        'expiry_date',
        'registration_date',
        'area',
        'remark',
    ];

    /**
     * @return array<int, array<string, mixed>>
     */
    public static function allVehicles(): array
    {
        $rows = self::query()
            ->orderBy('vehicle_id', 'ASC')
            ->get();

        return self::attachTypeDetails($rows);
    }

    /**
     * @return array<string, mixed>|null
     */
    public static function findById(int $vehicleId): ?array
    {
        if ($vehicleId <= 0) {
            return null;
        }
        return self::attachTypeDetail(self::find($vehicleId));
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
     * Look up a vehicle by its assigned RFID tag UID (trimmed, case-insensitive).
     *
     * @return array<string, mixed>|null
     */
    public static function findByRfidUid(string $rfidUid): ?array
    {
        $clean = strtoupper(trim($rfidUid));
        if ($clean === '') {
            return null;
        }

        $direct = self::query()
            ->where('rfid_uid', $clean)
            ->first();

        if ($direct !== null) {
            return self::attachTypeDetail($direct);
        }

        $compact = preg_replace('/\s+/', '', $clean) ?? $clean;
        $rows = self::query()
            ->select(['vehicle_id', 'registration_no', 'rfid_uid', 'turn_id', 'status'])
            ->get();
        foreach ($rows as $row) {
            $candidate = strtoupper(preg_replace('/\s+/', '', (string) ($row['rfid_uid'] ?? '')) ?? '');
            if ($candidate !== '' && $candidate === $compact) {
                return self::findById((int) $row['vehicle_id']);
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

    public static function setStatus(int $vehicleId, string $status): int
    {
        $clean = strtolower(trim($status));
        if (!in_array($clean, self::STATUSES, true)) {
            $clean = 'inactive';
        }
        $payload = ['status' => $clean];
        if ($clean === 'active') {
            $payload['active_date'] = date('Y-m-d');
        }
        return self::updateWhere(['vehicle_id' => $vehicleId], $payload, 1);
    }

    public static function setActiveState(int $vehicleId, int $active): int
    {
        return self::setStatus($vehicleId, $active === 1 ? 'active' : 'inactive');
    }

    public static function setSuspendedState(int $vehicleId, int $suspended, ?string $remark = null): int
    {
        $payload = ['status' => $suspended === 1 ? 'suspended' : 'inactive'];
        if ($remark !== null) {
            $cleanRemark = trim($remark);
            $payload['remark'] = $cleanRemark !== '' ? $cleanRemark : null;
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
        return self::updateWhere(
            ['driver_id' => $id],
            ['status' => $active === 1 ? 'active' : 'inactive']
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

        $row = self::query()
            ->select([
                'vehicle_id',
                'registration_no',
                'rfid_uid',
                'actype',
                'vehicle_type_id',
                'owner_id',
                'driver_id',
                'turn_id',
                'status',
                'active_date',
                'expiry_date',
                'registration_date',
                'area',
                'remark',
            ])
            ->where('driver_id', $id)
            ->orderBy('status', 'ASC')
            ->orderBy('vehicle_id', 'DESC')
            ->first();

        return self::attachTypeDetail($row);
    }

    /**
     * One owner, one driver and one turn may each have only one vehicle.
     * Returns the vehicle already using `$column = $id` (ignoring `$exceptVehicleId`), or null.
     *
     * @return array<string, mixed>|null
     */
    private static function otherVehicleUsing(string $column, int $id, int $exceptVehicleId = 0): ?array
    {
        if ($id <= 0) {
            return null;
        }
        $query = self::query()
            ->select(['vehicle_id', 'registration_no', 'owner_id', 'driver_id', 'turn_id'])
            ->where($column, $id);
        if ($exceptVehicleId > 0) {
            $query->where('vehicle_id', '!=', $exceptVehicleId);
        }
        return $query->first();
    }

    /** @return array<string, mixed>|null The vehicle this owner already has (other than `$exceptVehicleId`). */
    public static function otherVehicleForOwner(int $ownerId, int $exceptVehicleId = 0): ?array
    {
        return self::otherVehicleUsing('owner_id', $ownerId, $exceptVehicleId);
    }

    /** @return array<string, mixed>|null The vehicle this driver already drives (other than `$exceptVehicleId`). */
    public static function otherVehicleForDriver(int $driverId, int $exceptVehicleId = 0): ?array
    {
        return self::otherVehicleUsing('driver_id', $driverId, $exceptVehicleId);
    }

    /** @return array<string, mixed>|null The vehicle already holding this turn (other than `$exceptVehicleId`). */
    public static function otherVehicleForTurn(int $turnId, int $exceptVehicleId = 0): ?array
    {
        return self::otherVehicleUsing('turn_id', $turnId, $exceptVehicleId);
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    public static function findByOwnerId(int $ownerId): array
    {
        if ($ownerId <= 0) {
            return [];
        }

        $rows = self::query()
            ->where('owner_id', $ownerId)
            ->orderBy('status', 'ASC')
            ->orderBy('vehicle_id', 'ASC')
            ->get();

        return self::attachTypeDetails($rows);
    }

    /**
     * Resolve `vehicle_type` (type_name) and `capacity` from `vehicle_type_id` on a single vehicle row.
     *
     * @param array<string, mixed>|null $vehicle
     * @return array<string, mixed>|null
     */
    public static function attachTypeDetail(?array $vehicle): ?array
    {
        if ($vehicle === null) {
            return null;
        }
        $typeId = (int) ($vehicle['vehicle_type_id'] ?? 0);
        if ($typeId > 0) {
            try {
                $typeRow = VehicleType::findById($typeId);
                if ($typeRow !== null) {
                    $vehicle['vehicle_type'] = (string) ($typeRow['type_name'] ?? '');
                    $vehicle['capacity'] = (string) ($typeRow['capacity'] ?? '');
                }
            } catch (PDOException|RuntimeException $e) {
                // Leave fallback values if lookup table is unavailable
            }
        }
        if (!isset($vehicle['vehicle_type'])) {
            $vehicle['vehicle_type'] = '';
        }
        if (!isset($vehicle['capacity'])) {
            $vehicle['capacity'] = '';
        }
        return $vehicle;
    }

    /**
     * Resolve `vehicle_type` (type_name) and `capacity` from `vehicle_type_id` on a list of vehicle rows.
     *
     * @param array<int, array<string, mixed>> $vehicles
     * @return array<int, array<string, mixed>>
     */
    public static function attachTypeDetails(array $vehicles): array
    {
        if ($vehicles === []) {
            return [];
        }

        $detailsMap = [];
        try {
            $detailsMap = VehicleType::detailsMap();
        } catch (PDOException|RuntimeException $e) {
            $detailsMap = [];
        }

        foreach ($vehicles as $idx => $v) {
            $typeId = (int) ($v['vehicle_type_id'] ?? 0);
            if ($typeId > 0 && isset($detailsMap[$typeId])) {
                $vehicles[$idx]['vehicle_type'] = $detailsMap[$typeId]['type_name'];
                $vehicles[$idx]['capacity'] = $detailsMap[$typeId]['capacity'];
            } else {
                if (!isset($vehicles[$idx]['vehicle_type'])) {
                    $vehicles[$idx]['vehicle_type'] = '';
                }
                if (!isset($vehicles[$idx]['capacity'])) {
                    $vehicles[$idx]['capacity'] = '';
                }
            }
        }

        return $vehicles;
    }

    public static function countAll(): int
    {
        return self::query()->count();
    }

    public static function countActive(): int
    {
        return self::query()
            ->where('status', 'active')
            ->count();
    }
}
