<?php

declare(strict_types=1);

namespace App\Models;

use Core\Model;

/**
 * Maps to the `user_account` table in the `taxi` database (zero raw SQL).
 */
class UserAccount extends Model
{
    protected static string $table = 'user_account';
    protected static string $primaryKey = 'user_id';

    /** @var array<int, string> */
    protected static array $fillable = [
        'username',
        'password',
        'access_level',
        'driver_id',
        'owner_id',
        'is_active',
        'must_change_credentials',
        'last_login',
    ];

    /** @var array<int, string> */
    private const COLUMNS = [
        'user_id',
        'username',
        'password',
        'access_level',
        'driver_id',
        'owner_id',
        'is_active',
        'must_change_credentials',
        'last_login',
    ];

    /**
     * @return array<string, mixed>|null
     */
    public static function findById(int $userId): ?array
    {
        if ($userId <= 0) {
            return null;
        }

        return self::query()
            ->select(self::COLUMNS)
            ->where('user_id', $userId)
            ->first();
    }

    /**
     * @return array<string, mixed>|null
     */
    public static function findByUsername(string $username): ?array
    {
        $clean = trim($username);
        if ($clean === '') {
            return null;
        }

        return self::query()
            ->select(self::COLUMNS)
            ->where('username', $clean)
            ->first();
    }

    /**
     * @return array<string, mixed>|null
     */
    public static function findByDriverId(int $driverId): ?array
    {
        if ($driverId <= 0) {
            return null;
        }

        return self::query()
            ->select(self::COLUMNS)
            ->where('driver_id', $driverId)
            ->first();
    }

    /**
     * @return array<string, mixed>|null
     */
    public static function findByOwnerId(int $ownerId): ?array
    {
        if ($ownerId <= 0) {
            return null;
        }

        return self::query()
            ->select(self::COLUMNS)
            ->where('owner_id', $ownerId)
            ->first();
    }

    /**
     * @return array<string, mixed>|null
     */
    public static function findByUsernameAndRole(string $username, string $accessLevel): ?array
    {
        return self::findByUsernameAndRoles($username, [$accessLevel]);
    }

    /**
     * Look up a user account matching username and any of the allowed access levels (case-insensitive).
     *
     * @param array<int, string> $accessLevels
     * @return array<string, mixed>|null
     */
    public static function findByUsernameAndRoles(string $username, array $accessLevels): ?array
    {
        if ($accessLevels === []) {
            return null;
        }

        $row = self::findByUsername($username);
        if ($row === null) {
            return null;
        }

        $allowedUpper = array_map(
            static fn(string $lvl): string => strtoupper(trim($lvl)),
            $accessLevels
        );
        $actual = strtoupper(trim((string) ($row['access_level'] ?? '')));

        if (!in_array($actual, $allowedUpper, true)) {
            return null;
        }

        return $row;
    }

    public static function usernameExists(string $username, ?int $ignoreUserId = null): bool
    {
        $row = self::findByUsername($username);
        if ($row === null) {
            return false;
        }

        if ($ignoreUserId !== null && (int) ($row['user_id'] ?? 0) === $ignoreUserId) {
            return false;
        }

        return true;
    }

    public static function updatePasswordHash(int $userId, string $newHash): int
    {
        return self::updateWhere(
            ['user_id' => $userId],
            ['password' => $newHash],
            1
        );
    }

    public static function touchLastLogin(int $userId): int
    {
        return self::updateWhere(
            ['user_id' => $userId],
            ['last_login' => date('Y-m-d H:i:s')],
            1
        );
    }

    public static function completeFirstLogin(int $userId, string $newUsername, string $newPasswordHash): int
    {
        return self::updateWhere(
            ['user_id' => $userId],
            [
                'username' => $newUsername,
                'password' => $newPasswordHash,
                'must_change_credentials' => 0,
                'last_login' => date('Y-m-d H:i:s'),
            ],
            1
        );
    }

    public static function setActiveByDriverId(int $driverId, int $active): int
    {
        if ($driverId <= 0) {
            return 0;
        }

        return self::updateWhere(
            ['driver_id' => $driverId],
            ['is_active' => $active === 1 ? 1 : 0],
            1
        );
    }

    public static function setActiveByOwnerId(int $ownerId, int $active): int
    {
        if ($ownerId <= 0) {
            return 0;
        }

        return self::updateWhere(
            ['owner_id' => $ownerId],
            ['is_active' => $active === 1 ? 1 : 0],
            1
        );
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    public static function allAccounts(): array
    {
        return self::query()
            ->select(self::COLUMNS)
            ->orderBy('user_id', 'ASC')
            ->get();
    }
}
