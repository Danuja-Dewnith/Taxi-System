<?php

declare(strict_types=1);

namespace Core;

use InvalidArgumentException;
use PDO;

/**
 * Parameterized Fluent Query Builder.
 * Prevents raw SQL in application code by validating all identifiers
 * and binding every value through native PDO prepared statements.
 */
class QueryBuilder
{
    private const ALLOWED_OPERATORS = ['=', '!=', '<>', '<', '<=', '>', '>=', 'LIKE'];

    private PDO $pdo;
    private string $table;

    /** @var array<int, string> */
    private array $columns = ['*'];

    /** @var array<int, array{boolean: string, type: string, column: string, operator?: string, value?: mixed, values?: array<int, mixed>}> */
    private array $wheres = [];

    /** @var array<int, array{column: string, direction: string}> */
    private array $orders = [];

    private ?int $limitCount = null;
    private ?int $offsetCount = null;

    public function __construct(PDO $pdo, string $table)
    {
        $this->pdo = $pdo;
        $this->table = self::quoteIdentifier($table);
    }

    /**
     * @param array<int, string> $columns
     */
    public function select(array $columns): self
    {
        $this->columns = [];
        foreach ($columns as $col) {
            $this->columns[] = $col === '*' ? '*' : self::quoteIdentifier($col);
        }
        return $this;
    }

    /**
     * @param mixed $operatorOrValue
     * @param mixed $value
     */
    public function where(string $column, $operatorOrValue, $value = null): self
    {
        return $this->addWhere('AND', $column, $operatorOrValue, $value, func_num_args());
    }

    /**
     * @param mixed $operatorOrValue
     * @param mixed $value
     */
    public function orWhere(string $column, $operatorOrValue, $value = null): self
    {
        return $this->addWhere('OR', $column, $operatorOrValue, $value, func_num_args());
    }

    /**
     * @param array<int, mixed> $values
     */
    public function whereIn(string $column, array $values): self
    {
        if ($values === []) {
            $this->wheres[] = [
                'boolean' => 'AND',
                'type' => 'false',
                'column' => self::quoteIdentifier($column),
            ];
            return $this;
        }

        $this->wheres[] = [
            'boolean' => 'AND',
            'type' => 'in',
            'column' => self::quoteIdentifier($column),
            'values' => array_values($values),
        ];
        return $this;
    }

    public function orderBy(string $column, string $direction = 'ASC'): self
    {
        $dir = strtoupper(trim($direction));
        if ($dir !== 'ASC' && $dir !== 'DESC') {
            throw new InvalidArgumentException('Invalid ORDER BY direction.');
        }

        $this->orders[] = [
            'column' => self::quoteIdentifier($column),
            'direction' => $dir,
        ];
        return $this;
    }

    public function limit(int $count): self
    {
        if ($count < 0) {
            throw new InvalidArgumentException('LIMIT must be non-negative.');
        }
        $this->limitCount = $count;
        return $this;
    }

    public function offset(int $count): self
    {
        if ($count < 0) {
            throw new InvalidArgumentException('OFFSET must be non-negative.');
        }
        $this->offsetCount = $count;
        return $this;
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    public function get(): array
    {
        $bindings = [];
        $sql = 'SELECT ' . implode(', ', $this->columns) . ' FROM ' . $this->table;
        $sql .= $this->compileWheres($bindings);
        $sql .= $this->compileOrders();
        $sql .= $this->compileLimitOffset();

        $stmt = $this->pdo->prepare($sql);
        $stmt->execute($bindings);
        return $stmt->fetchAll();
    }

    /**
     * @return array<string, mixed>|null
     */
    public function first(): ?array
    {
        $clone = clone $this;
        $clone->limit(1);
        $rows = $clone->get();
        return $rows[0] ?? null;
    }

    public function count(): int
    {
        $bindings = [];
        $sql = 'SELECT COUNT(*) AS aggregate_count FROM ' . $this->table;
        $sql .= $this->compileWheres($bindings);

        $stmt = $this->pdo->prepare($sql);
        $stmt->execute($bindings);
        $row = $stmt->fetch();
        return $row !== false ? (int) ($row['aggregate_count'] ?? 0) : 0;
    }

    /**
     * @param array<string, mixed> $attributes
     */
    public function insert(array $attributes): int
    {
        if ($attributes === []) {
            throw new InvalidArgumentException('Cannot insert empty attributes.');
        }

        $cols = [];
        $placeholders = [];
        $bindings = [];

        foreach ($attributes as $column => $value) {
            $cols[] = self::quoteIdentifier($column);
            $placeholders[] = '?';
            $bindings[] = $value;
        }

        $sql = 'INSERT INTO ' . $this->table
            . ' (' . implode(', ', $cols) . ') VALUES (' . implode(', ', $placeholders) . ')';

        $stmt = $this->pdo->prepare($sql);
        $stmt->execute($bindings);

        return (int) $this->pdo->lastInsertId();
    }

    /**
     * @param array<string, mixed> $attributes
     */
    public function update(array $attributes): int
    {
        if ($attributes === []) {
            throw new InvalidArgumentException('Cannot update with empty attributes.');
        }
        if ($this->wheres === []) {
            throw new InvalidArgumentException('Refusing to run UPDATE without a WHERE clause.');
        }

        $sets = [];
        $bindings = [];
        foreach ($attributes as $column => $value) {
            $sets[] = self::quoteIdentifier($column) . ' = ?';
            $bindings[] = $value;
        }

        $sql = 'UPDATE ' . $this->table . ' SET ' . implode(', ', $sets);
        $sql .= $this->compileWheres($bindings);
        $sql .= $this->compileLimitOffset();

        $stmt = $this->pdo->prepare($sql);
        $stmt->execute($bindings);

        return $stmt->rowCount();
    }

    public function delete(): int
    {
        if ($this->wheres === []) {
            throw new InvalidArgumentException('Refusing to run DELETE without a WHERE clause.');
        }

        $bindings = [];
        $sql = 'DELETE FROM ' . $this->table;
        $sql .= $this->compileWheres($bindings);
        $sql .= $this->compileLimitOffset();

        $stmt = $this->pdo->prepare($sql);
        $stmt->execute($bindings);

        return $stmt->rowCount();
    }

    /**
     * @param mixed $operatorOrValue
     * @param mixed $value
     */
    private function addWhere(string $boolean, string $column, $operatorOrValue, $value, int $argCount): self
    {
        $quoted = self::quoteIdentifier($column);

        if ($argCount === 2) {
            $operator = '=';
            $val = $operatorOrValue;
        } else {
            $operator = strtoupper(trim((string) $operatorOrValue));
            if (!in_array($operator, self::ALLOWED_OPERATORS, true)) {
                throw new InvalidArgumentException('Disallowed SQL operator: ' . $operator);
            }
            $val = $value;
        }

        if ($val === null) {
            $this->wheres[] = [
                'boolean' => $boolean,
                'type' => $operator === '=' ? 'null' : 'not_null',
                'column' => $quoted,
            ];
            return $this;
        }

        $this->wheres[] = [
            'boolean' => $boolean,
            'type' => 'basic',
            'column' => $quoted,
            'operator' => $operator,
            'value' => $val,
        ];

        return $this;
    }

    /**
     * @param array<int, mixed> $bindings
     */
    private function compileWheres(array &$bindings): string
    {
        if ($this->wheres === []) {
            return '';
        }

        $parts = [];
        foreach ($this->wheres as $index => $where) {
            $prefix = $index === 0 ? '' : $where['boolean'] . ' ';

            switch ($where['type']) {
                case 'null':
                    $parts[] = $prefix . $where['column'] . ' IS NULL';
                    break;
                case 'not_null':
                    $parts[] = $prefix . $where['column'] . ' IS NOT NULL';
                    break;
                case 'false':
                    $parts[] = $prefix . '1 = 0';
                    break;
                case 'in':
                    $values = $where['values'] ?? [];
                    $marks = implode(', ', array_fill(0, count($values), '?'));
                    foreach ($values as $v) {
                        $bindings[] = $v;
                    }
                    $parts[] = $prefix . $where['column'] . ' IN (' . $marks . ')';
                    break;
                default:
                    $bindings[] = $where['value'] ?? null;
                    $parts[] = $prefix . $where['column'] . ' ' . ($where['operator'] ?? '=') . ' ?';
                    break;
            }
        }

        return ' WHERE ' . implode(' ', $parts);
    }

    private function compileOrders(): string
    {
        if ($this->orders === []) {
            return '';
        }

        $items = [];
        foreach ($this->orders as $order) {
            $items[] = $order['column'] . ' ' . $order['direction'];
        }
        return ' ORDER BY ' . implode(', ', $items);
    }

    private function compileLimitOffset(): string
    {
        $sql = '';
        if ($this->limitCount !== null) {
            $sql .= ' LIMIT ' . $this->limitCount;
        }
        if ($this->offsetCount !== null) {
            $sql .= ' OFFSET ' . $this->offsetCount;
        }
        return $sql;
    }

    /**
     * Strictly validate and quote a MySQL table or column identifier.
     */
    private static function quoteIdentifier(string $identifier): string
    {
        // Allow letters, digits, underscore, and trailing space for legacy column names like `TurnName `
        if ($identifier === '' || preg_match('/^[A-Za-z_][A-Za-z0-9_ ]*$/', $identifier) !== 1) {
            throw new InvalidArgumentException('Invalid SQL identifier: ' . $identifier);
        }

        return '`' . $identifier . '`';
    }
}
