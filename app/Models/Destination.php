<?php

declare(strict_types=1);

namespace App\Models;

use Core\Model;

/**
 * Maps to the `destination` table in the `taxi_f` database (zero raw SQL).
 */
class Destination extends Model
{
    protected static string $table = 'destination';
    protected static string $primaryKey = 'id';

    /** @var array<int, string> */
    protected static array $fillable = [
        'desNO',
        'name',
        'price',
        'acprice',
        'desttype',
        'names',
        'namet',
    ];

    /**
     * @return array<int, array<string, mixed>>
     */
    public static function allDestinations(): array
    {
        return self::query()
            ->orderBy('name', 'ASC')
            ->orderBy('id', 'ASC')
            ->get();
    }

    /**
     * @return array<string, mixed>|null
     */
    public static function findByDesNo(string $desNo): ?array
    {
        $clean = trim($desNo);
        if ($clean === '') {
            return null;
        }

        return self::query()
            ->where('desNO', $clean)
            ->first();
    }

    /**
     * Return a desNO => name map for resolving bill destinations.
     *
     * @return array<string, string>
     */
    public static function nameMapByDesNo(): array
    {
        $map = [];
        foreach (self::allDestinations() as $row) {
            $code = trim((string) ($row['desNO'] ?? ''));
            $name = trim((string) ($row['name'] ?? ''));
            if ($code !== '' && $name !== '') {
                $map[$code] = $name;
            }
        }
        return $map;
    }
}
