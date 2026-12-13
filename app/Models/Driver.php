<?php

declare(strict_types=1);

namespace App\Models;

use Core\Model;

/**
 * Maps to the `driver` table in the `taxi` database (zero raw SQL).
 */
class Driver extends Model
{
    protected static string $table = 'driver';
    protected static string $primaryKey = 'driver_id';

    /** @var array<int, string> */
    protected static array $fillable = [
        'owner_id',
        'name',
        'nic_number',
        'address1',
        'address2',
        'contact',
        'contact2',
        'is_active',
        'is_suspended',
    ];

    /**
     * @return array<int, array<string, mixed>>
     */
    public static function allDrivers(): array
    {
        return self::query()
            ->orderBy('driver_id', 'ASC')
            ->get();
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    public static function findByOwnerId(int $ownerId): array
    {
        return self::query()
            ->where('owner_id', $ownerId)
            ->orderBy('driver_id', 'ASC')
            ->get();
    }

    /**
     * Insert a new driver and return the auto-increment `driver_id`.
     *
     * @param array<string, mixed> $attributes
     */
    public static function createDriver(array $attributes): int
    {
        return self::create($attributes);
    }

    /**
     * @param array<string, mixed> $attributes
     */
    public static function updateDriver(int $driverId, array $attributes): int
    {
        return self::updateWhere(['driver_id' => $driverId], $attributes, 1);
    }

    public static function setActiveState(int $driverId, int $active): bool
    {
        self::updateWhere(['driver_id' => $driverId], ['is_active' => $active === 1 ? 1 : 0], 1);
        return true;
    }

    public static function setSuspendedState(int $driverId, int $suspended): bool
    {
        $isSuspended = $suspended === 1 ? 1 : 0;
        $payload = ['is_suspended' => $isSuspended];
        if ($isSuspended === 1) {
            $payload['is_active'] = 0;
        }
        self::updateWhere(['driver_id' => $driverId], $payload, 1);
        return true;
    }

    /**
     * Look up a driver by integer driver_id (also tolerates "DRV001" / "#1" formats).
     *
     * @param int|string $driverId
     * @return array<string, mixed>|null
     */
    public static function findById($driverId): ?array
    {
        $id = self::parseNumericId($driverId);
        if ($id <= 0) {
            return null;
        }
        return self::find($id);
    }

    /**
     * Look up a driver by driver_id, NIC (nic_number), or mobile number (contact/contact2).
     *
     * @return array<string, mixed>|null
     */
    public static function findByIdentifier(string $identifier): ?array
    {
        $clean = trim($identifier);
        if ($clean === '') {
            return null;
        }

        $cols = ['driver_id', 'owner_id', 'name', 'nic_number', 'address1', 'address2', 'contact', 'contact2', 'is_active', 'is_suspended'];

        $numericId = self::parseNumericId($clean);
        if ($numericId > 0) {
            $byId = self::query()
                ->select($cols)
                ->where('driver_id', $numericId)
                ->first();
            if ($byId !== null) {
                return $byId;
            }
        }

        $normalizedNic = strtoupper(preg_replace('/\s+/', '', $clean) ?? '');
        $direct = self::query()
            ->select($cols)
            ->where('nic_number', $normalizedNic)
            ->orWhere('contact', $clean)
            ->orWhere('contact2', $clean)
            ->first();

        if ($direct !== null) {
            return $direct;
        }

        // Normalize mobile phone formats (e.g. 0774128890 vs +94 77 412 8890) safely in PHP
        $digits = preg_replace('/\D+/', '', $clean) ?? '';
        if (strlen($digits) >= 9) {
            $targetLast9 = substr($digits, -9);
            $rows = self::query()->select($cols)->get();

            foreach ($rows as $row) {
                foreach (['contact', 'contact2'] as $col) {
                    $phoneDigits = preg_replace('/\D+/', '', (string) ($row[$col] ?? '')) ?? '';
                    if (strlen($phoneDigits) >= 9 && substr($phoneDigits, -9) === $targetLast9) {
                        return $row;
                    }
                }
            }
        }

        return null;
    }

    /**
     * @return array<string, mixed>|null
     */
    public static function findByNic(string $normalizedNic): ?array
    {
        $clean = strtoupper(preg_replace('/\s+/', '', trim($normalizedNic)) ?? '');
        if ($clean === '') {
            return null;
        }

        $cols = ['driver_id', 'owner_id', 'name', 'nic_number', 'address1', 'address2', 'contact', 'contact2', 'is_active', 'is_suspended'];

        $direct = self::query()
            ->select($cols)
            ->where('nic_number', $clean)
            ->first();

        if ($direct !== null) {
            return $direct;
        }

        $rows = self::query()->select($cols)->get();
        foreach ($rows as $row) {
            $rowNic = strtoupper(preg_replace('/\s+/', '', (string) ($row['nic_number'] ?? '')) ?? '');
            if ($rowNic === $clean) {
                return $row;
            }
        }

        return null;
    }

    public static function countAll(): int
    {
        return self::query()->count();
    }

    /**
     * @param int|string $raw
     */
    private static function parseNumericId($raw): int
    {
        if (is_int($raw)) {
            return $raw > 0 ? $raw : 0;
        }
        $str = trim((string) $raw);
        if (ctype_digit($str)) {
            return (int) $str;
        }
        if (preg_match('/^(?:DRV[-_]?|#)?0*(\d+)$/i', $str, $m) === 1) {
            return (int) $m[1];
        }
        return 0;
    }
}
