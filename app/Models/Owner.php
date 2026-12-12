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
            ->select(['owner_id', 'name', 'nic_number', 'address1', 'address2', 'contact', 'contact2', 'is_active'])
            ->where('nic_number', $clean)
            ->first();

        if ($direct !== null) {
            return $direct;
        }

        $rows = self::query()
            ->select(['owner_id', 'name', 'nic_number', 'address1', 'address2', 'contact', 'contact2', 'is_active'])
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

    public static function setActiveState(int $ownerId, int $active): bool
    {
        self::updateWhere(['owner_id' => $ownerId], ['is_active' => $active === 1 ? 1 : 0], 1);
        return true;
    }
}
