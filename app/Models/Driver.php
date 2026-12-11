<?php

declare(strict_types=1);

namespace App\Models;

use Core\Model;
use PDOException;

/**
 * Maps to the `Driver` table in the `taxi` database (zero raw SQL).
 */
class Driver extends Model
{
    protected static string $table = 'Driver';
    protected static string $primaryKey = 'driverID';

    /** @var array<int, string> */
    protected static array $fillable = [
        'driverID',
        'name',
        'address1',
        'address2',
        'contact',
        'ownerID',
        'contact2',
        'IDNumber',
        'activestate',
    ];

    /**
     * @return array<int, array<string, mixed>>
     */
    public static function allDrivers(): array
    {
        return self::query()
            ->orderBy('driverID', 'ASC')
            ->get();
    }

    public static function nextDriverId(): string
    {
        $rows = self::query()->select(['driverID'])->get();
        $max = 0;
        foreach ($rows as $row) {
            if (preg_match('/(\d+)$/', (string) ($row['driverID'] ?? ''), $m) === 1) {
                $max = max($max, (int) $m[1]);
            }
        }
        return 'DRV' . str_pad((string) ($max + 1), 3, '0', STR_PAD_LEFT);
    }

    /**
     * @param array<string, mixed> $attributes
     */
    public static function createDriver(array $attributes): void
    {
        try {
            self::create($attributes);
        } catch (PDOException $exception) {
            if ($exception->getCode() === '42S22' && array_key_exists('activestate', $attributes)) {
                unset($attributes['activestate']);
                self::create($attributes);
                return;
            }
            throw $exception;
        }
    }

    /**
     * @param array<string, mixed> $attributes
     */
    public static function updateDriver(string $driverId, array $attributes): int
    {
        try {
            return self::updateWhere(['driverID' => $driverId], $attributes, 1);
        } catch (PDOException $exception) {
            if ($exception->getCode() === '42S22' && array_key_exists('activestate', $attributes)) {
                unset($attributes['activestate']);
                return self::updateWhere(['driverID' => $driverId], $attributes, 1);
            }
            throw $exception;
        }
    }

    /**
     * Returns true if Driver.activestate was updated directly, false if the column hasn't been added yet.
     */
    public static function setActiveState(string $driverId, int $active): bool
    {
        try {
            self::updateWhere(['driverID' => $driverId], ['activestate' => $active === 1 ? 1 : 0], 1);
            return true;
        } catch (PDOException $exception) {
            if ($exception->getCode() === '42S22') {
                return false;
            }
            throw $exception;
        }
    }

    /**
     * @return array<string, mixed>|null
     */
    public static function findById(string $driverId): ?array
    {
        return self::find($driverId);
    }

    /**
     * Look up a driver by driverID, NIC (IDNumber), or mobile number (contact/contact2).
     *
     * @return array<string, mixed>|null
     */
    public static function findByIdentifier(string $identifier): ?array
    {
        $clean = trim($identifier);
        if ($clean === '') {
            return null;
        }

        $direct = self::query()
            ->select(['driverID', 'name', 'address1', 'address2', 'contact', 'ownerID', 'contact2', 'IDNumber'])
            ->where('driverID', $clean)
            ->orWhere('IDNumber', $clean)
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
            $rows = self::query()
                ->select(['driverID', 'name', 'address1', 'address2', 'contact', 'ownerID', 'contact2', 'IDNumber'])
                ->get();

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
        $direct = self::query()
            ->select(['driverID', 'name', 'address1', 'address2', 'contact', 'ownerID', 'contact2', 'IDNumber'])
            ->where('IDNumber', $normalizedNic)
            ->first();

        if ($direct !== null) {
            return $direct;
        }

        $rows = self::query()
            ->select(['driverID', 'name', 'address1', 'address2', 'contact', 'ownerID', 'contact2', 'IDNumber'])
            ->get();

        foreach ($rows as $row) {
            $rowNic = strtoupper(preg_replace('/\s+/', '', (string) ($row['IDNumber'] ?? '')) ?? '');
            if ($rowNic === $normalizedNic) {
                return $row;
            }
        }

        return null;
    }

    public static function countAll(): int
    {
        return self::query()->count();
    }
}
