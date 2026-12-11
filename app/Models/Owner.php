<?php

declare(strict_types=1);

namespace App\Models;

use Core\Model;
use PDOException;

/**
 * Maps to the `Owner` table in the `taxi` database (zero raw SQL).
 */
class Owner extends Model
{
    protected static string $table = 'Owner';
    protected static string $primaryKey = 'ownerID';

    /** @var array<int, string> */
    protected static array $fillable = [
        'ownerID',
        'name',
        'contact',
        'address1',
        'address2',
        'IDNumber',
        'contact2',
        'activestate',
    ];

    /**
     * @return array<int, array<string, mixed>>
     */
    public static function allOwners(): array
    {
        return self::query()
            ->orderBy('ownerID', 'ASC')
            ->get();
    }

    /**
     * @return array<string, mixed>|null
     */
    public static function findById(string $ownerId): ?array
    {
        return self::find($ownerId);
    }

    public static function countAll(): int
    {
        return self::query()->count();
    }

    public static function nextOwnerId(): string
    {
        $rows = self::query()->select(['ownerID'])->get();
        $max = 0;
        foreach ($rows as $row) {
            if (preg_match('/(\d+)$/', (string) ($row['ownerID'] ?? ''), $m) === 1) {
                $max = max($max, (int) $m[1]);
            }
        }
        return 'OWN' . str_pad((string) ($max + 1), 3, '0', STR_PAD_LEFT);
    }

    /**
     * @param array<string, mixed> $attributes
     */
    public static function createOwner(array $attributes): void
    {
        try {
            self::create($attributes);
        } catch (PDOException $exception) {
            // If optional activestate column is not yet added in Workbench, retry without it.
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
    public static function updateOwner(string $ownerId, array $attributes): int
    {
        try {
            return self::updateWhere(['ownerID' => $ownerId], $attributes, 1);
        } catch (PDOException $exception) {
            if ($exception->getCode() === '42S22' && array_key_exists('activestate', $attributes)) {
                unset($attributes['activestate']);
                return self::updateWhere(['ownerID' => $ownerId], $attributes, 1);
            }
            throw $exception;
        }
    }

    /**
     * Returns true if updated in DB, false if `activestate` column is not present yet.
     */
    public static function setActiveState(string $ownerId, int $active): bool
    {
        try {
            self::updateWhere(['ownerID' => $ownerId], ['activestate' => $active === 1 ? 1 : 0], 1);
            return true;
        } catch (PDOException $exception) {
            if ($exception->getCode() === '42S22') {
                return false;
            }
            throw $exception;
        }
    }
}
