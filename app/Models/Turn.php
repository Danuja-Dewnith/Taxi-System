<?php

declare(strict_types=1);

namespace App\Models;

use Core\Model;

/**
 * Maps to the `turn` table in the `taxi_f` database (zero raw SQL).
 * `turn_no` is stored as a formatted code such as `T0001`, `T0002`, etc.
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
        $rows = self::query()
            ->orderBy('turn_id', 'ASC')
            ->get();

        usort($rows, static function (array $a, array $b): int {
            $na = self::parseTurnNumber($a['turn_no'] ?? 0);
            $nb = self::parseTurnNumber($b['turn_no'] ?? 0);
            if ($na !== $nb) {
                return $na <=> $nb;
            }
            return ((int) ($a['turn_id'] ?? 0)) <=> ((int) ($b['turn_id'] ?? 0));
        });

        return $rows;
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    public static function activeTurns(): array
    {
        $rows = self::query()
            ->where('is_active', 1)
            ->orderBy('turn_id', 'ASC')
            ->get();

        usort($rows, static function (array $a, array $b): int {
            $na = self::parseTurnNumber($a['turn_no'] ?? 0);
            $nb = self::parseTurnNumber($b['turn_no'] ?? 0);
            if ($na !== $nb) {
                return $na <=> $nb;
            }
            return ((int) ($a['turn_id'] ?? 0)) <=> ((int) ($b['turn_id'] ?? 0));
        });

        return $rows;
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
     * @param int|string $turnNo
     * @return array<string, mixed>|null
     */
    public static function findByTurnNo($turnNo): ?array
    {
        $code = self::formatTurnNo($turnNo);
        if ($code === '—') {
            return null;
        }
        return self::query()
            ->where('turn_no', $code)
            ->first();
    }

    /**
     * Extract numeric sequence from a stored turn number (`T0001` -> 1, `12` -> 12).
     *
     * @param int|string|null $turnNo
     */
    public static function parseTurnNumber($turnNo): int
    {
        if (is_int($turnNo)) {
            return max(0, $turnNo);
        }
        $raw = trim((string) ($turnNo ?? ''));
        if ($raw === '') {
            return 0;
        }
        $digits = preg_replace('/\D+/', '', $raw) ?? '';
        return $digits !== '' ? max(0, (int) $digits) : 0;
    }

    /**
     * Format a numeric sequence or raw turn code into canonical `T0001` format.
     *
     * @param int|string|null $turnNo
     */
    public static function formatTurnNo($turnNo): string
    {
        $num = self::parseTurnNumber($turnNo);
        if ($num > 0) {
            return sprintf('T%04d', $num);
        }
        $raw = strtoupper(trim((string) ($turnNo ?? '')));
        return ($raw !== '' && $raw !== '0' && $raw !== '—') ? $raw : '—';
    }

    /**
     * Resolve a `turn` row to its display turn number (`turn_no`, e.g. `T0001`),
     * falling back to `turn_name` only if `turn_no` is empty.
     *
     * @param array<string, mixed>|null $turn
     */
    public static function displayNo(?array $turn, string $fallback = '—'): string
    {
        if ($turn === null) {
            return $fallback;
        }
        $code = self::formatTurnNo($turn['turn_no'] ?? '');
        if ($code !== '—') {
            return $code;
        }
        $name = trim((string) ($turn['turn_name'] ?? ''));
        return $name !== '' ? $name : $fallback;
    }

    /**
     * Compute the next sequential turn number (current max numeric sequence + 1).
     */
    public static function nextTurnNo(): int
    {
        $rows = self::query()
            ->select(['turn_no'])
            ->get();

        $max = 0;
        foreach ($rows as $row) {
            $n = self::parseTurnNumber($row['turn_no'] ?? 0);
            if ($n > $max) {
                $max = $n;
            }
        }

        return max(1, $max + 1);
    }

    /**
     * Compute the next formatted turn code (e.g. `T0001`, `T0002`, ...).
     */
    public static function nextTurnCode(): string
    {
        return self::formatTurnNo(self::nextTurnNo());
    }

    /**
     * Insert a new turn and return the auto-increment `turn_id`.
     * Always normalizes `turn_no` to `T0001` format before saving.
     *
     * @param array<string, mixed> $attributes
     */
    public static function createTurn(array $attributes): int
    {
        if (array_key_exists('turn_no', $attributes)) {
            $attributes['turn_no'] = self::formatTurnNo($attributes['turn_no']);
        }
        return self::create($attributes);
    }

    /**
     * @param array<string, mixed> $attributes
     */
    public static function updateTurn(int $turnId, array $attributes): int
    {
        if ($turnId <= 0) {
            return 0;
        }
        if (array_key_exists('turn_no', $attributes)) {
            $attributes['turn_no'] = self::formatTurnNo($attributes['turn_no']);
        }
        return self::updateWhere(['turn_id' => $turnId], $attributes, 1);
    }

    /**
     * Mark a turn active (1 = eligible in turn queue) or inactive (0 = out on trip / awaiting RFID).
     */
    public static function setActive(int $turnId, int $active): int
    {
        if ($turnId <= 0) {
            return 0;
        }
        return self::updateWhere(
            ['turn_id' => $turnId],
            ['is_active' => $active === 1 ? 1 : 0],
            1
        );
    }

    /**
     * Resolve a scanned RFID UID, turn code (`T0001`), or vehicle registration plate to its `turn` row.
     *
     * @return array<string, mixed>|null
     */
    public static function findByScanCode(string $rawCode): ?array
    {
        $clean = strtoupper(trim($rawCode));
        if ($clean === '') {
            return null;
        }

        // 1. Match vehicle RFID UID first
        $byRfid = Vehicle::findByRfidUid($clean);
        if ($byRfid !== null && !empty($byRfid['turn_id'])) {
            return self::findById((int) $byRfid['turn_id']);
        }

        // 2. Match turn number (only if the input looks like T0001 / 0001)
        if (preg_match('/^T?\d+$/i', $clean) === 1) {
            $byTurn = self::findByTurnNo($clean);
            if ($byTurn !== null) {
                return $byTurn;
            }
        }

        // 3. Fallback: match vehicle registration plate
        $byPlate = Vehicle::findByRegistrationNo($clean);
        if ($byPlate !== null) {
            $full = Vehicle::findById((int) ($byPlate['vehicle_id'] ?? 0));
            if ($full !== null && !empty($full['turn_id'])) {
                return self::findById((int) $full['turn_id']);
            }
        }

        return null;
    }
}
