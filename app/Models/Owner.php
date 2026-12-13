<?php

declare(strict_types=1);

namespace App\Models;

use Core\Model;

/**
 * Maps to the `owner` table in the `taxi` database (zero raw SQL).
 */
class Owner extends Model
{
    protected static string $table = 'owner';
    protected static string $primaryKey = 'owner_id';

    /** @var array<int, string> */
    protected static array $fillable = [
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
    public static function allOwners(): array
    {
        return self::query()
            ->orderBy('owner_id', 'ASC')
            ->get();
    }

    /**
     * @param int|string $ownerId
     * @return array<string, mixed>|null
     */
    public static function findById($ownerId): ?array
    {
        $id = is_int($ownerId) ? $ownerId : (ctype_digit(trim((string) $ownerId)) ? (int) trim((string) $ownerId) : 0);
        if ($id <= 0) {
            return null;
        }
        return self::find($id);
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

        $direct = self::query()
            ->select(['owner_id', 'name', 'nic_number', 'address1', 'address2', 'contact', 'contact2', 'is_active', 'is_suspended'])
            ->where('nic_number', $clean)
            ->first();

        if ($direct !== null) {
            return $direct;
        }

        $rows = self::query()
            ->select(['owner_id', 'name', 'nic_number', 'address1', 'address2', 'contact', 'contact2', 'is_active', 'is_suspended'])
            ->get();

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
     * Insert a new owner and return the auto-increment `owner_id`.
     *
     * @param array<string, mixed> $attributes
     */
    public static function createOwner(array $attributes): int
    {
        return self::create($attributes);
    }

    /**
     * @param array<string, mixed> $attributes
     */
    public static function updateOwner(int $ownerId, array $attributes): int
    {
        return self::updateWhere(['owner_id' => $ownerId], $attributes, 1);
    }

    /**
     * Look up an owner by owner_id (#1 / OWN001 / 1), NIC (nic_number), or mobile number (contact/contact2).
     *
     * @return array<string, mixed>|null
     */
    public static function findByIdentifier(string $identifier): ?array
    {
        $clean = trim($identifier);
        if ($clean === '') {
            return null;
        }

        $cols = ['owner_id', 'name', 'nic_number', 'address1', 'address2', 'contact', 'contact2', 'is_active', 'is_suspended'];

        $numericId = self::parseNumericId($clean);
        if ($numericId > 0) {
            $byId = self::query()
                ->select($cols)
                ->where('owner_id', $numericId)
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

    public static function setActiveState(int $ownerId, int $active): bool
    {
        self::updateWhere(['owner_id' => $ownerId], ['is_active' => $active === 1 ? 1 : 0], 1);
        return true;
    }

    public static function setSuspendedState(int $ownerId, int $suspended): bool
    {
        $isSuspended = $suspended === 1 ? 1 : 0;
        $payload = ['is_suspended' => $isSuspended];
        if ($isSuspended === 1) {
            $payload['is_active'] = 0;
        }
        self::updateWhere(['owner_id' => $ownerId], $payload, 1);
        return true;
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
        if (preg_match('/^(?:OWN[-_]?|#)?0*(\d+)$/i', $str, $m) === 1) {
            return (int) $m[1];
        }
        return 0;
    }
}
