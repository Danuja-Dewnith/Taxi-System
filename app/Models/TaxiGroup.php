<?php

declare(strict_types=1);

namespace App\Models;

use Core\Model;

/**
 * Maps to the `taxigroups` table in the `taxi` database (zero raw SQL).
 */
class TaxiGroup extends Model
{
    protected static string $table = 'taxigroups';
    protected static string $primaryKey = 'GroupID';

    /** @var array<int, string> */
    protected static array $fillable = ['GroupID', 'Name'];

    /**
     * @return array<int, array<string, mixed>>
     */
    public static function allGroups(): array
    {
        return self::query()
            ->select(['GroupID', 'Name'])
            ->orderBy('GroupID', 'ASC')
            ->get();
    }
}
