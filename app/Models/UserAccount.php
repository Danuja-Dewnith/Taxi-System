<?php

declare(strict_types=1);

namespace App\Models;

use Core\Model;

/**
 * Maps to the `user_account` table in the `taxi_f` database (zero raw SQL).
 * Stores portal credentials for Drivers (`access_level = 'DRIVER'`) and Owners (`access_level = 'OWNER'`).
 * Admin/Operator credentials are stored separately in `admin_user_account` (`AdminUserAccount`).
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
    protected static array $hidden = ['password'];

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

    /**
     * Resolve a unique non-sensitive initial username for a Driver or Owner account
     * (e.g. `OWN-00001` or `DRV-00001`). Plaintext NICs are never stored in `user_account.username`;
     * drivers and owners still sign in using their NIC (verified via HMAC-SHA-512).
     */
    public static function resolveInitialUsernameById(int $entityId, string $rolePrefix, ?int $ignoreUserId = null): string
    {
        $prefix = strtoupper(trim($rolePrefix)) ?: 'USR';
        $idPart = str_pad((string) max(1, $entityId), 5, '0', STR_PAD_LEFT);
        $base = substr($prefix . '-' . $idPart, 0, 100);

        if (!self::usernameExists($base, $ignoreUserId)) {
            return $base;
        }

        for ($i = 2; $i <= 99; $i++) {
            $candidate = substr($base . '-' . $i, 0, 100);
            if (!self::usernameExists($candidate, $ignoreUserId)) {
                return $candidate;
            }
        }

        return substr($base . '-' . random_int(100, 999), 0, 100);
    }

    /**
     * Legacy helper retained for compatibility — generates a non-sensitive username derived
     * without storing any raw NIC in `user_account.username`.
     */
    public static function resolveInitialUsername(string $nic, string $rolePrefix): string
    {
        $prefix = strtoupper(trim($rolePrefix)) ?: 'USR';
        $suffix = strtoupper(substr(hash('sha256', trim($nic) . '|' . $prefix), 0, 8));
        $base = substr($prefix . '-' . $suffix, 0, 100);
        if (!self::usernameExists($base)) {
            return $base;
        }

        for ($i = 2; $i <= 99; $i++) {
            $candidate = substr($base . '-' . $i, 0, 100);
            if (!self::usernameExists($candidate)) {
                return $candidate;
            }
        }

        return substr($base . '-' . random_int(100, 999), 0, 100);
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
