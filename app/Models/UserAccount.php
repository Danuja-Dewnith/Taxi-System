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
        $row = self::query()
            ->select(['username', 'password', 'accesslevel'])
            ->where('username', $username)
            ->where('accesslevel', $accessLevel)
            ->first();

        if ($row === null) {
            return null;
        }

        // Enforce exact case-normalized role check in PHP as defense-in-depth
        if (strtoupper(trim((string) ($row['accesslevel'] ?? ''))) !== strtoupper($accessLevel)) {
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
