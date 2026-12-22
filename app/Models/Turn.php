<?php

declare(strict_types=1);

namespace App\Models;

use Core\Model;

/**
 * Maps to the `turn` table in the `taxi_f` database (zero raw SQL).
 * `turn_no` supports two non-overlapping groups:
 *   - Old-system (existing) owners: ANY legacy format (1–20 chars, stored as entered, e.g. `12`, `T0012`, `A-05`, `OLD/104`)
 *   - New owners: auto-generated `TN` series (`TN0001`, `TN0002`, ...)
 * In every turn cycle, all old-system turns run in natural ascending order before `TN` turns begin.
 */
class Turn extends Model
{
    public const OLD_PREFIX = 'T';
    public const NEW_PREFIX = 'TN';
    public const MAX_LENGTH = 20;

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
            $cmp = self::compareTurnCodes($a['turn_no'] ?? '', $b['turn_no'] ?? '');
            if ($cmp !== 0) {
                return $cmp;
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
            $cmp = self::compareTurnCodes($a['turn_no'] ?? '', $b['turn_no'] ?? '');
            if ($cmp !== 0) {
                return $cmp;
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
     * Return true when a turn code belongs to the auto-generated new-owner `TN` series (`TN0001`, `TN12`, ...).
     * Matches strictly `TN` followed only by digits so legacy codes like `TN-A` remain old-series.
     *
     * @param int|string|null $turnNo
     */
    public static function isNewSeries($turnNo): bool
    {
        if (is_int($turnNo)) {
            return false;
        }
        $raw = strtoupper(trim((string) ($turnNo ?? '')));
        return preg_match('/^TN\d+$/i', $raw) === 1;
    }

    /**
     * Normalize an arbitrary old-system turn number without altering its structure
     * (trims edges, collapses internal whitespace, uppercases).
     *
     * @param int|string|null $turnNo
     */
    public static function normalizeOldTurnNo($turnNo): string
    {
        $raw = preg_replace('/\s+/', ' ', trim((string) ($turnNo ?? ''))) ?? '';
        $clean = strtoupper($raw);
        return ($clean !== '' && $clean !== '—') ? $clean : '';
    }

    /**
     * Validate an old-system turn number: 1–20 safe characters (letters, digits, - / _ . space),
     * not colliding with the reserved `TN<digits>` new-owner series.
     */
    public static function isValidOldTurnNo(string $turnNo): bool
    {
        $clean = self::normalizeOldTurnNo($turnNo);
        if ($clean === '' || strlen($clean) > self::MAX_LENGTH) {
            return false;
        }
        if (self::isNewSeries($clean)) {
            return false;
        }
        return preg_match('/^[A-Z0-9][A-Z0-9\-\/_. ]{0,19}$/', $clean) === 1;
    }

    /**
     * Natural alphanumeric comparison (case-insensitive) for arbitrary old-system turn codes.
     * Handles any format: `2` < `10`, `002` < `10`, `A-2` < `A-10` < `B-1`, `12A` < `12B`, `ALPHA` < `BETA`.
     */
    public static function naturalCompare(string $a, string $b): int
    {
        $ua = self::normalizeOldTurnNo($a);
        $ub = self::normalizeOldTurnNo($b);
        $partsA = preg_split('/(\d+)/', $ua, -1, PREG_SPLIT_DELIM_CAPTURE | PREG_SPLIT_NO_EMPTY) ?: [];
        $partsB = preg_split('/(\d+)/', $ub, -1, PREG_SPLIT_DELIM_CAPTURE | PREG_SPLIT_NO_EMPTY) ?: [];

        $count = min(count($partsA), count($partsB));
        for ($i = 0; $i < $count; $i++) {
            $pa = $partsA[$i];
            $pb = $partsB[$i];
            $aIsNum = ctype_digit($pa);
            $bIsNum = ctype_digit($pb);

            if ($aIsNum && $bIsNum) {
                $na = ltrim($pa, '0');
                $nb = ltrim($pb, '0');
                if (strlen($na) !== strlen($nb)) {
                    return strlen($na) <=> strlen($nb);
                }
                $cmp = strcmp($na, $nb);
                if ($cmp !== 0) {
                    return $cmp;
                }
                continue;
            }

            if ($aIsNum !== $bIsNum) {
                return $aIsNum ? -1 : 1;
            }

            $cmp = strcmp($pa, $pb);
            if ($cmp !== 0) {
                return $cmp;
            }
        }

        if (count($partsA) !== count($partsB)) {
            return count($partsA) <=> count($partsB);
        }

        return strcmp($ua, $ub);
    }

    /**
     * Compare two turn codes in cycle dispatch order:
     * all old-system turns (any format, natural ascending order) first,
     * followed by new-owner `TN` turns (`TN0001`, `TN0002`, ...) ascending.
     *
     * @param int|string|null $a
     * @param int|string|null $b
     */
    public static function compareTurnCodes($a, $b): int
    {
        $groupA = self::isNewSeries($a) ? 1 : 0;
        $groupB = self::isNewSeries($b) ? 1 : 0;
        if ($groupA !== $groupB) {
            return $groupA <=> $groupB;
        }
        if ($groupA === 1) {
            return self::parseTurnNumber($a) <=> self::parseTurnNumber($b);
        }
        return self::naturalCompare((string) ($a ?? ''), (string) ($b ?? ''));
    }

    /**
     * Extract numeric sequence from a stored turn number (`T0001` -> 1, `TN0005` -> 5, `12` -> 12).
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
     * Format an old-system turn code, preserving its exact structure (trimmed/uppercased).
     *
     * @param int|string|null $turnNo
     */
    public static function formatOldTurnNo($turnNo): string
    {
        $clean = self::normalizeOldTurnNo($turnNo);
        return $clean !== '' ? $clean : '—';
    }

    /**
     * Format a numeric sequence or raw new-owner code into canonical `TN0001` format.
     *
     * @param int|string|null $turnNo
     */
    public static function formatNewTurnNo($turnNo): string
    {
        $num = self::parseTurnNumber($turnNo);
        return $num > 0 ? sprintf('%s%04d', self::NEW_PREFIX, $num) : '—';
    }

    /**
     * Normalize a turn code for storage/display:
     *   - New-owner `TN<digits>` codes normalize to `TN0001` format
     *   - Old-system codes preserve their exact entered structure (e.g. `12`, `T0012`, `A-05`, `OLD/104`)
     *
     * @param int|string|null $turnNo
     */
    public static function formatTurnNo($turnNo): string
    {
        if (is_int($turnNo)) {
            return $turnNo > 0 ? (string) $turnNo : '—';
        }
        $clean = self::normalizeOldTurnNo($turnNo);
        if ($clean === '') {
            return '—';
        }
        if (self::isNewSeries($clean)) {
            return self::formatNewTurnNo($clean);
        }
        return $clean;
    }

    /**
     * Resolve a `turn` row to its display turn number (`turn_no`, e.g. `T0001` or `TN0001`),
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
     * Compute the next sequential new-owner turn number (max `TN` sequence + 1, starting at 1).
     * Scans only `TN` rows so new owners never collide with unmigrated old `T` numbers.
     */
    public static function nextNewTurnNo(): int
    {
        $rows = self::query()
            ->select(['turn_no'])
            ->get();

        $max = 0;
        foreach ($rows as $row) {
            $raw = (string) ($row['turn_no'] ?? '');
            if (!self::isNewSeries($raw)) {
                continue;
            }
            $n = self::parseTurnNumber($raw);
            if ($n > $max) {
                $max = $n;
            }
        }

        return max(1, $max + 1);
    }

    /**
     * Compute the next formatted new-owner turn code (e.g. `TN0001`, `TN0002`, ...).
     */
    public static function nextNewTurnCode(): string
    {
        return self::formatNewTurnNo(self::nextNewTurnNo());
    }

    /**
     * Legacy alias: returns the next sequential `TN` turn number for new owners.
     */
    public static function nextTurnNo(): int
    {
        return self::nextNewTurnNo();
    }

    /**
     * Legacy alias: returns the next formatted `TN` turn code for new owners.
     */
    public static function nextTurnCode(): string
    {
        return self::nextNewTurnCode();
    }

    /**
     * Insert a new turn and return the auto-increment `turn_id`.
     * Always normalizes `turn_no` to `T0001` or `TN0001` format before saving.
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

        // 2. Match any turn number directly (supports any legacy format as well as TN0001)
        $byTurn = self::findByTurnNo($clean);
        if ($byTurn !== null) {
            return $byTurn;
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
