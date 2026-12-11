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
    protected static string $primaryKey = 'username';

    /** @var array<int, string> */
    protected static array $fillable = ['username', 'password', 'accesslevel'];

    /**
     * @return array<string, mixed>|null
     */
    public static function findByUsernameAndRole(string $username, string $accessLevel): ?array
    {
        return self::findByUsernameAndRoles($username, [$accessLevel]);
    }

    /**
     * Look up a user account matching username and any of the allowed access levels.
     *
     * @param array<int, string> $accessLevels
     * @return array<string, mixed>|null
     */
    public static function findByUsernameAndRoles(string $username, array $accessLevels): ?array
    {
        if ($accessLevels === []) {
            return null;
        }

        $allowedUpper = array_map(
            static fn(string $lvl): string => strtoupper(trim($lvl)),
            $accessLevels
        );

        $row = self::query()
            ->select(['username', 'password', 'accesslevel'])
            ->where('username', $username)
            ->whereIn('accesslevel', $allowedUpper)
            ->first();

        if ($row === null) {
            return null;
        }

        // Defense-in-depth exact role verification in PHP
        $actual = strtoupper(trim((string) ($row['accesslevel'] ?? '')));
        if (!in_array($actual, $allowedUpper, true)) {
            return null;
        }

        return $row;
    }

    public static function updatePasswordHash(string $username, string $accessLevel, string $newHash): int
    {
        return self::updateWhere(
            [
                'username' => $username,
                'accesslevel' => $accessLevel,
            ],
            ['password' => $newHash],
            1
        );
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    public static function allAccounts(): array
    {
        return self::query()
            ->select(['username', 'password', 'accesslevel'])
            ->get();
    }
}
