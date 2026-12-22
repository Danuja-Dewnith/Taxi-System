<?php

declare(strict_types=1);

namespace App\Models;

use Core\Model;
use Core\Security;

/**
 * Maps to the `driver` table in the `taxi_f` database (zero raw SQL).
 */
class Driver extends Model
{
    protected static string $table = 'driver';
    protected static string $primaryKey = 'driver_id';

    public const STATUSES = ['active', 'inactive', 'suspended'];

    /** @var array<int, string> */
    protected static array $fillable = [
        'owner_id',
        'name',
        'nic_number',
        'address',
        'contact',
        'contact2',
        'status',
        'remark',
    ];

    /** @var array<int, string> */
    private const COLUMNS = [
        'driver_id',
        'owner_id',
        'name',
        'nic_number',
        'address',
        'contact',
        'contact2',
        'status',
        'remark',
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
     * One owner may have only one driver. Returns the driver this owner already has
     * (ignoring `$exceptDriverId`), or null.
     *
     * @return array<string, mixed>|null
     */
    public static function otherDriverForOwner(int $ownerId, int $exceptDriverId = 0): ?array
    {
        if ($ownerId <= 0) {
            return null;
        }
        $query = self::query()
            ->select(['driver_id', 'owner_id', 'name'])
            ->where('owner_id', $ownerId);
        if ($exceptDriverId > 0) {
            $query->where('driver_id', '!=', $exceptDriverId);
        }
        return $query->first();
    }

    /**
     * Insert a new driver and return the auto-increment `driver_id`.
     * Automatically protects `nic_number` as `<masked>$<HMAC-SHA-512>` in the existing column.
     *
     * @param array<string, mixed> $attributes
     */
    public static function createDriver(array $attributes): int
    {
        return self::create(self::protectNicAttributes($attributes));
    }

    /**
     * @param array<string, mixed> $attributes
     */
    public static function updateDriver(int $driverId, array $attributes): int
    {
        return self::updateWhere(['driver_id' => $driverId], self::protectNicAttributes($attributes), 1);
    }

    public static function setStatus(int $driverId, string $status): bool
    {
        $clean = strtolower(trim($status));
        if (!in_array($clean, self::STATUSES, true)) {
            $clean = 'inactive';
        }
        self::updateWhere(['driver_id' => $driverId], ['status' => $clean], 1);
        return true;
    }

    public static function setActiveState(int $driverId, int $active): bool
    {
        return self::setStatus($driverId, $active === 1 ? 'active' : 'inactive');
    }

    public static function setSuspendedState(int $driverId, int $suspended, ?string $remark = null): bool
    {
        $payload = ['status' => $suspended === 1 ? 'suspended' : 'inactive'];
        if ($remark !== null) {
            $cleanRemark = trim($remark);
            $payload['remark'] = $cleanRemark !== '' ? $cleanRemark : null;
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
     * Look up a driver by driver_id, NIC (HMAC-SHA-512), or mobile number (contact/contact2).
     *
     * @return array<string, mixed>|null
     */
    public static function findByIdentifier(string $identifier): ?array
    {
        $clean = trim($identifier);
        if ($clean === '') {
            return null;
        }

        $numericId = self::parseNumericId($clean);
        if ($numericId > 0) {
            $byId = self::query()
                ->select(self::COLUMNS)
                ->where('driver_id', $numericId)
                ->first();
            if ($byId !== null) {
                return $byId;
            }
        }

        $normalizedNic = Security::normalizeNic($clean);
        $nicHash = $normalizedNic !== '' ? Security::hashNic($normalizedNic) : '';

        $query = self::query()->select(self::COLUMNS);
        if ($nicHash !== '') {
            $query->where('nic_number', $nicHash)
                ->orWhere('nic_number', $normalizedNic)
                ->orWhere('contact', $clean)
                ->orWhere('contact2', $clean);
        } else {
            $query->where('contact', $clean)
                ->orWhere('contact2', $clean);
        }
        $direct = $query->first();

        if ($direct !== null) {
            return $direct;
        }

        // Normalize mobile phone formats (e.g. 0774128890 vs +94 77 412 8890) safely in PHP
        $digits = preg_replace('/\D+/', '', $clean) ?? '';
        if (strlen($digits) >= 9) {
            $targetLast9 = substr($digits, -9);
            $rows = self::query()->select(self::COLUMNS)->get();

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
        $trimmed = trim($normalizedNic);
        if ($trimmed === '') {
            return null;
        }

        $clean = Security::normalizeNic($trimmed);
        $hash = Security::hashNic($trimmed);

        $direct = self::query()
            ->select(self::COLUMNS)
            ->where('nic_number', $hash)
            ->first();

        if ($direct !== null) {
            return $direct;
        }

        // Transition fallback for legacy unhashed rows before `scripts/migrate-nics.php` runs.
        if (!Security::isHashedNic($trimmed) && $clean !== '') {
            return self::query()
                ->select(self::COLUMNS)
                ->where('nic_number', $clean)
                ->first();
        }

        return null;
    }

    public static function countAll(): int
    {
        return self::query()->count();
    }

    /**
     * @param array<string, mixed> $attributes
     * @return array<string, mixed>
     */
    private static function protectNicAttributes(array $attributes): array
    {
        if (!isset($attributes['nic_number']) || !is_string($attributes['nic_number'])) {
            return $attributes;
        }

        $raw = trim($attributes['nic_number']);
        if ($raw === '') {
            return $attributes;
        }

        $attributes['nic_number'] = Security::hashNic($raw);
        return $attributes;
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
        if (ctype_digit($str) && strlen($str) <= 9) {
            return (int) $str;
        }
        if (preg_match('/^(?:DRV[-_]?|#)?0*(\d{1,9})$/i', $str, $m) === 1) {
            return (int) $m[1];
        }
        return 0;
    }
}
