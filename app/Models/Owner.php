<?php

declare(strict_types=1);

namespace App\Models;

use Core\Model;

/**
 * Maps to the `owner` table in the `taxi_f` database (zero raw SQL).
 */
class Owner extends Model
{
    protected static string $table = 'owner';
    protected static string $primaryKey = 'owner_id';

    public const STATUSES = ['active', 'inactive', 'suspended'];

    /** @var array<int, string> */
    protected static array $fillable = [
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
        $id = self::parseNumericId($ownerId);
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
            ->select(self::COLUMNS)
            ->where('nic_number', $clean)
            ->first();

        if ($direct !== null) {
            return $direct;
        }

        $rows = self::query()
            ->select(self::COLUMNS)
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

        $numericId = self::parseNumericId($clean);
        if ($numericId > 0) {
            $byId = self::query()
                ->select(self::COLUMNS)
                ->where('owner_id', $numericId)
                ->first();
            if ($byId !== null) {
                return $byId;
            }
        }

        $normalizedNic = strtoupper(preg_replace('/\s+/', '', $clean) ?? '');
        $direct = self::query()
            ->select(self::COLUMNS)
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

    public static function setStatus(int $ownerId, string $status): bool
    {
        $clean = strtolower(trim($status));
        if (!in_array($clean, self::STATUSES, true)) {
            $clean = 'inactive';
        }
        self::updateWhere(['owner_id' => $ownerId], ['status' => $clean], 1);
        return true;
    }

    public static function setActiveState(int $ownerId, int $active): bool
    {
        return self::setStatus($ownerId, $active === 1 ? 'active' : 'inactive');
    }

    public static function setSuspendedState(int $ownerId, int $suspended, ?string $remark = null): bool
    {
        $payload = ['status' => $suspended === 1 ? 'suspended' : 'inactive'];
        if ($remark !== null) {
            $cleanRemark = trim($remark);
            $payload['remark'] = $cleanRemark !== '' ? $cleanRemark : null;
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
