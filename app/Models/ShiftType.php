<?php

declare(strict_types=1);

namespace App\Models;

use Core\Model;

/**
 * Maps to the `shift_type` table in the `taxi_f` database.
 */
class ShiftType extends Model
{
    protected static string $table = 'shift_type';
    protected static string $primaryKey = 'shift_type_id';

    /** @var array<int, string> */
    protected static array $fillable = [
        'code',
        'name',
        'duration_hours',
        'start_time',
        'end_time',
        'is_active',
    ];

    /**
     * @return array<int, array<string, mixed>>
     */
    public static function activeTypes(): array
    {
        return self::query()
            ->where('is_active', 1)
            ->orderBy('duration_hours', 'ASC')
            ->orderBy('start_time', 'ASC')
            ->orderBy('shift_type_id', 'ASC')
            ->get();
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    public static function allTypes(): array
    {
        return self::query()
            ->orderBy('duration_hours', 'ASC')
            ->orderBy('start_time', 'ASC')
            ->orderBy('shift_type_id', 'ASC')
            ->get();
    }

    /**
     * @return array<string, mixed>|null
     */
    public static function findById(int $id): ?array
    {
        if ($id <= 0) {
            return null;
        }
        return self::find($id);
    }

    /**
     * @return array<string, mixed>|null
     */
    public static function findByCode(string $code): ?array
    {
        $clean = strtoupper(trim($code));
        if ($clean === '') {
            return null;
        }
        return self::query()->where('code', $clean)->first();
    }

    /**
     * Return all shift types keyed by integer `shift_type_id`.
     *
     * @return array<int, array<string, mixed>>
     */
    public static function mapById(): array
    {
        $map = [];
        foreach (self::allTypes() as $row) {
            $id = (int) ($row['shift_type_id'] ?? 0);
            if ($id > 0) {
                $map[$id] = $row;
            }
        }
        return $map;
    }
}
