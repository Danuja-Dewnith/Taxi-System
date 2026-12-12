<?php

declare(strict_types=1);

namespace Core;

use RuntimeException;

/**
 * Base Active-Record Model backed by Core\QueryBuilder.
 * Enforces column whitelisting ($fillable) and eliminates raw SQL in subclasses.
 */
abstract class Model
{
    protected static string $table = '';
    protected static string $primaryKey = 'id';

    /** @var array<int, string> */
    protected static array $fillable = [];

    public static function query(): QueryBuilder
    {
        $pdo = Database::connection();
        if ($pdo === null) {
            throw new RuntimeException('Database connection unavailable.');
        }

        if (static::$table === '') {
            throw new RuntimeException(static::class . ' must define static::$table.');
        }

        return new QueryBuilder($pdo, static::$table);
    }

    public static function isAvailable(): bool
    {
        return Database::connection() !== null;
    }

    /**
     * @param mixed $id
     * @return array<string, mixed>|null
     */
    public static function find($id): ?array
    {
        return static::query()->where(static::$primaryKey, $id)->first();
    }

    /**
     * @param array<string, mixed> $conditions
     * @return array<string, mixed>|null
     */
    public static function findOneBy(array $conditions): ?array
    {
        $q = static::query();
        foreach ($conditions as $column => $value) {
            $q->where($column, $value);
        }
        return $q->first();
    }

    /**
     * @param array<string, mixed> $conditions
     * @return array<int, array<string, mixed>>
     */
    public static function findAllBy(array $conditions = []): array
    {
        $q = static::query();
        foreach ($conditions as $column => $value) {
            $q->where($column, $value);
        }
        return $q->get();
    }

    /**
     * @param array<string, mixed> $attributes
     */
    public static function create(array $attributes): int
    {
        $filtered = static::filterFillable($attributes);
        return static::query()->insert($filtered);
    }

    /**
     * @param array<string, mixed> $conditions
     * @param array<string, mixed> $attributes
     */
    public static function updateWhere(array $conditions, array $attributes, ?int $limit = null): int
    {
        $filtered = static::filterFillable($attributes);
        $q = static::query();
        foreach ($conditions as $column => $value) {
            $q->where($column, $value);
        }
        if ($limit !== null) {
            $q->limit($limit);
        }
        return $q->update($filtered);
    }

    /**
     * @param array<string, mixed> $attributes
     * @return array<string, mixed>
     */
    protected static function filterFillable(array $attributes): array
    {
        if (static::$fillable === []) {
            return $attributes;
        }

        return array_intersect_key($attributes, array_flip(static::$fillable));
    }
}
