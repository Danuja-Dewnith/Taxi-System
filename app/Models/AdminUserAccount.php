<?php

declare(strict_types=1);

namespace App\Models;

use Core\Model;

/**
 * Maps to the `admin_user_account` table in the `taxi_f` database (zero raw SQL).
 * Stores credentials for Admins, Operators, ASA Users, Supervisors, and Duty Managers.
 */
class AdminUserAccount extends Model
{
    protected static string $table = 'admin_user_account';
    protected static string $primaryKey = 'user_id';

    /** @var array<int, string> */
    protected static array $fillable = [
        'name',
        'username',
        'password',
        'access_level',
        'is_active',
        'must_change_credentials',
        'last_login',
    ];

    /** @var array<int, string> */
    protected static array $hidden = ['password'];

    /** @var array<int, string> */
    private const COLUMNS = [
        'user_id',
        'name',
        'username',
        'password',
        'access_level',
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
     * Look up an admin/operator account matching username and any allowed access levels (case-insensitive).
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
