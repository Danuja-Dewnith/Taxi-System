<?php

declare(strict_types=1);

namespace App\Models;

use Core\Model;

/**
 * Maps to the `turn` table in the `taxi` database (zero raw SQL).
 */
class Turn extends Model
{
    protected static string $table = 'turn';
    protected static string $primaryKey = 'turn_id';

    /** @var array<int, string> */
    protected static array $fillable = [
        'turn_no',
        'turn_name',
        'is_active',
    ];

    /**
     * @return array<int, array<string, mixed>>
     */
    public static function allTurns(): array
    {
        return self::query()
            ->orderBy('turn_no', 'ASC')
            ->get();
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    public static function activeTurns(): array
    {
        return self::query()
            ->where('is_active', 1)
            ->orderBy('turn_no', 'ASC')
            ->get();
    }

    /**
     * @return array<string, mixed>|null
     */
    public static function findById(int $turnId): ?array
    {
        if ($turnId <= 0) {
            return null;
        }
        return self::find($turnId);
    }

    /**
     * @return array<string, mixed>|null
     */
    public static function findByTurnNo(int $turnNo): ?array
    {
        if ($turnNo <= 0) {
            return null;
        }
        return self::query()
            ->where('turn_no', $turnNo)
            ->first();
    }

    public static function nextTurnNo(): int
    {
        $row = self::query()
            ->select(['turn_no'])
            ->orderBy('turn_no', 'DESC')
            ->first();

        $max = $row !== null ? (int) ($row['turn_no'] ?? 100) : 100;
        return max(101, $max + 1);
    }

    /**
     * Insert a new turn and return the auto-increment `turn_id`.
     *
     * @param array<string, mixed> $attributes
     */
    public static function createTurn(array $attributes): int
    {
        return self::create($attributes);
    }
}
