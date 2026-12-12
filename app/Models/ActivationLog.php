<?php

declare(strict_types=1);

namespace App\Models;

use Core\Model;

/**
 * Maps to the `Activation_log` table in the `taxi` database (zero raw SQL).
 */
class ActivationLog extends Model
{
    protected static string $table = 'Activation_log';
    protected static string $primaryKey = 'Turn';

    /**
     * @return array<int, array<string, mixed>>
     */
    public static function recent(int $limit = 6): array
    {
        return self::query()
            ->select(['Turn', 'Date', 'Time', 'Method', 'Cycle', 'Opartor'])
            ->orderBy('Date', 'DESC')
            ->orderBy('Time', 'DESC')
            ->limit($limit)
            ->get();
    }
}
