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

    /** @var array<int, string> Columns excluded when sanitizing rows for views/JSON */
    protected static array $hidden = [];

    /**
     * Strip hidden attributes (e.g., password hashes) before exposing a row to views or JSON.
     *
     * @param array<string, mixed>|null $row
     * @return array<string, mixed>|null
     */
    public static function stripHidden(?array $row): ?array
    {
        if ($row === null || static::$hidden === []) {
            return $row;
        }

        return array_diff_key($row, array_flip(static::$hidden));
    }

    /**
     * @param array<int, array<string, mixed>> $rows
     * @return array<int, array<string, mixed>>
     */
    public static function stripHiddenMany(array $rows): array
    {
        if (static::$hidden === []) {
            return $rows;
        }

        $hiddenKeys = array_flip(static::$hidden);
        return array_map(
            static fn(array $row): array => array_diff_key($row, $hiddenKeys),
            $rows
        );
    }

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
     * Enforce fail-closed column whitelisting before INSERT/UPDATE writes.
     *
     * @param array<string, mixed> $attributes
     * @return array<string, mixed>
     */
    protected static function filterFillable(array $attributes): array
    {
        if (static::$fillable === []) {
            throw new RuntimeException(static::class . ' must define static::$fillable before writing data.');
        }

        $filtered = array_intersect_key($attributes, array_flip(static::$fillable));
        if ($filtered === []) {
            throw new RuntimeException(static::class . ' received no permitted fillable attributes.');
        }

        return $filtered;
    }
}
