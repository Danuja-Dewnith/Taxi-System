<?php

declare(strict_types=1);

namespace App\Models;

use Core\Database;
use Core\Model;
use PDOException;
use RuntimeException;
use Throwable;

/**
 * Maps to the `settings` table (`id`, `parameter`, `value`) in `taxi_f` (zero raw SQL).
 * Uses a per-request static cache so reading multiple parameters only runs one query.
 */
class Setting extends Model
{
    protected static string $table = 'settings';
    protected static string $primaryKey = 'id';

    /** @var array<int, string> */
    protected static array $fillable = [
        'parameter',
        'value',
    ];

    /** @var array<string, string>|null */
    private static ?array $cache = null;

    public static function clearCache(): void
    {
        self::$cache = null;
    }

    /**
     * Load all settings as a `parameter => value` map (cached per request).
     *
     * @return array<string, string>
     */
    public static function allMap(): array
    {
        if (self::$cache !== null) {
            return self::$cache;
        }

        $map = [];
        try {
            if (!self::isAvailable()) {
                return [];
            }
            $rows = self::query()
                ->select(['id', 'parameter', 'value'])
                ->orderBy('id', 'ASC')
                ->get();

            foreach ($rows as $row) {
                $param = trim((string) ($row['parameter'] ?? ''));
                if ($param !== '') {
                    $map[$param] = (string) ($row['value'] ?? '');
                }
            }
            self::$cache = $map;
        } catch (PDOException|RuntimeException $exception) {
            // Gracefully fall back to defaults if table or DB is temporarily unavailable.
            return [];
        }

        return self::$cache;
    }

    /**
     * Return all setting rows ordered by `id ASC`.
     *
     * @return array<int, array<string, mixed>>
     */
    public static function allRows(): array
    {
        return self::query()
            ->select(['id', 'parameter', 'value'])
            ->orderBy('id', 'ASC')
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
        return self::query()
            ->select(['id', 'parameter', 'value'])
            ->where('id', $id)
            ->first();
    }

    /**
     * @return array<string, mixed>|null
     */
    public static function findByParameter(string $parameter): ?array
    {
        $clean = trim($parameter);
        if ($clean === '') {
            return null;
        }
        return self::query()
            ->select(['id', 'parameter', 'value'])
            ->where('parameter', $clean)
            ->first();
    }

    public static function updateById(int $id, string $value): int
    {
        if ($id <= 0) {
            return 0;
        }
        $affected = self::updateWhere(['id' => $id], ['value' => substr(trim($value), 0, 255)], 1);
        self::clearCache();
        return $affected;
    }

    public static function deleteById(int $id): int
    {
        if ($id <= 0) {
            return 0;
        }
        $affected = self::query()->where('id', $id)->limit(1)->delete();
        self::clearCache();
        return $affected;
    }

    public static function getString(string $parameter, string $default = ''): string
    {
        $map = self::allMap();
        if (!array_key_exists($parameter, $map)) {
            return $default;
        }
        $val = trim($map[$parameter]);
        return $val !== '' ? $val : $default;
    }

    public static function getFloat(
        string $parameter,
        float $default = 0.0,
        ?float $min = null,
        ?float $max = null
    ): float {
        $map = self::allMap();
        if (!array_key_exists($parameter, $map) || !is_numeric(trim($map[$parameter]))) {
            return $default;
        }
        $val = (float) trim($map[$parameter]);
        if ($min !== null && $val < $min) {
            return $default;
        }
        if ($max !== null && $val > $max) {
            return $default;
        }
        return $val;
    }

    public static function getInt(
        string $parameter,
        int $default = 0,
        ?int $min = null,
        ?int $max = null
    ): int {
        $map = self::allMap();
        if (!array_key_exists($parameter, $map) || !is_numeric(trim($map[$parameter]))) {
            return $default;
        }
        $val = (int) round((float) trim($map[$parameter]));
        if ($min !== null && $val < $min) {
            return $default;
        }
        if ($max !== null && $val > $max) {
            return $default;
        }
        return $val;
    }

    /**
     * Insert or update a single setting parameter and invalidate the per-request cache.
     */
    public static function setValue(string $parameter, string $value): void
    {
        $cleanParam = substr(trim($parameter), 0, 100);
        if ($cleanParam === '') {
            throw new RuntimeException('Setting parameter name cannot be empty.');
        }
        $cleanVal = substr(trim($value), 0, 255);

        $existing = self::query()
            ->select(['id'])
            ->where('parameter', $cleanParam)
            ->first();

        if ($existing !== null) {
            self::updateWhere(['id' => (int) $existing['id']], ['value' => $cleanVal], 1);
        } else {
            self::create([
                'parameter' => $cleanParam,
                'value' => $cleanVal,
            ]);
        }

        self::clearCache();
    }

    /**
     * Atomically save multiple `parameter => value` settings inside a transaction.
     *
     * @param array<string, string> $pairs
     */
    public static function setMany(array $pairs): void
    {
        if ($pairs === []) {
            return;
        }

        $pdo = Database::connection();
        if ($pdo === null) {
            throw new RuntimeException('Database connection unavailable.');
        }

        $startedTx = !$pdo->inTransaction();
        if ($startedTx) {
            $pdo->beginTransaction();
        }

        try {
            foreach ($pairs as $param => $val) {
                self::setValue((string) $param, (string) $val);
            }
            if ($startedTx) {
                $pdo->commit();
            }
        } catch (Throwable $error) {
            if ($startedTx && $pdo->inTransaction()) {
                $pdo->rollBack();
            }
            self::clearCache();
            throw $error;
        }

        self::clearCache();
    }
}
