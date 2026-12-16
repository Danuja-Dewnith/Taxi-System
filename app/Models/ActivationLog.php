<?php

declare(strict_types=1);

namespace App\Models;

use Core\Model;

/**
 * Maps to the `activation_log` table in the `taxi_f` database (zero raw SQL).
 */
class ActivationLog extends Model
{
    protected static string $table = 'activation_log';
    protected static string $primaryKey = 'activation_id';

    /** @var array<int, string> */
    protected static array $fillable = [
        'turn_id',
        'activation_date',
        'activation_time',
        'method',
        'cycle',
        'operator',
    ];

    /**
     * @return array<int, array<string, mixed>>
     */
    public static function recent(int $limit = 6): array
    {
        return self::query()
            ->select([
                'activation_id',
                'turn_id',
                'activation_date',
                'activation_time',
                'method',
                'cycle',
                'operator',
            ])
            ->orderBy('activation_date', 'DESC')
            ->orderBy('activation_time', 'DESC')
            ->orderBy('activation_id', 'DESC')
            ->limit($limit)
            ->get();
    }
}
