<?php

declare(strict_types=1);

namespace App\Models;

use Core\Model;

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
    ];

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
