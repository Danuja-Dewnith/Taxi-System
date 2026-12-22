<?php

declare(strict_types=1);

namespace App\Models;

use Core\Model;
use Core\Security;

/**
 * Maps to the `owner` table in the `taxi_f` database (zero raw SQL).
 */
class Owner extends Model
{
    protected static string $table = 'owner';
    protected static string $primaryKey = 'owner_id';

    public const STATUSES = ['active', 'inactive', 'suspended'];

    /** @var array<int, string> */
    protected static array $fillable = [
        'name',
        'nic_number',
        'address',
        'contact',
        'contact2',
        'monthly_fee',
        'status',
        'remark',
    ];

    /** @var array<int, string> */
    private const COLUMNS = [
        'owner_id',
        'name',
        'nic_number',
        'address',
        'contact',
        'contact2',
        'monthly_fee',
        'status',
        'remark',
    ];

    /**
     * @return array<int, array<string, mixed>>
     */
    public static function allOwners(): array
    {
        return self::query()
            ->orderBy('owner_id', 'ASC')
            ->get();
    }

    /**
     * @param int|string $ownerId
     * @return array<string, mixed>|null
     */
    public static function findById($ownerId): ?array
    {
        $id = self::parseNumericId($ownerId);
        if ($id <= 0) {
            return null;
        }
        return self::find($id);
    }

    /**
     * @return array<string, mixed>|null
     */
    public static function findByNic(string $normalizedNic): ?array
    {
        $trimmed = trim($normalizedNic);
        if ($trimmed === '') {
            return null;
        }

        $clean = Security::normalizeNic($trimmed);
        $hash = Security::hashNic($trimmed);

        $direct = self::query()
            ->select(self::COLUMNS)
            ->where('nic_number', $hash)
            ->first();

        if ($direct !== null) {
            return $direct;
        }

        // Transition fallback for legacy unhashed rows before `scripts/migrate-nics.php` runs.
        if (!Security::isHashedNic($trimmed) && $clean !== '') {
            return self::query()
                ->select(self::COLUMNS)
                ->where('nic_number', $clean)
                ->first();
        }

        return null;
    }

    public static function countAll(): int
    {
        return self::query()->count();
    }

    /**
     * Insert a new owner and return the auto-increment `owner_id`.
     * Automatically protects `nic_number` as `<masked>$<HMAC-SHA-512>` in the existing column.
     *
     * @param array<string, mixed> $attributes
     */
    public static function createOwner(array $attributes): int
    {
        return self::create(self::protectNicAttributes($attributes));
    }

    /**
     * @param array<string, mixed> $attributes
     */
    public static function updateOwner(int $ownerId, array $attributes): int
    {
        return self::updateWhere(['owner_id' => $ownerId], self::protectNicAttributes($attributes), 1);
    }

    /**
     * Look up an owner by owner_id (#1 / OWN001 / 1), NIC (HMAC-SHA-512), or mobile number (contact/contact2).
     *
     * @return array<string, mixed>|null
     */
    public static function findByIdentifier(string $identifier): ?array
    {
        $clean = trim($identifier);
        if ($clean === '') {
            return null;
        }

        $numericId = self::parseNumericId($clean);
        if ($numericId > 0) {
            $byId = self::query()
                ->select(self::COLUMNS)
                ->where('owner_id', $numericId)
                ->first();
            if ($byId !== null) {
                return $byId;
            }
        }

        $normalizedNic = Security::normalizeNic($clean);
        $nicHash = $normalizedNic !== '' ? Security::hashNic($normalizedNic) : '';

        $query = self::query()->select(self::COLUMNS);
        if ($nicHash !== '') {
            $query->where('nic_number', $nicHash)
                ->orWhere('nic_number', $normalizedNic)
                ->orWhere('contact', $clean)
                ->orWhere('contact2', $clean);
        } else {
            $query->where('contact', $clean)
                ->orWhere('contact2', $clean);
        }
        $direct = $query->first();

        if ($direct !== null) {
            return $direct;
        }

        $digits = preg_replace('/\D+/', '', $clean) ?? '';
        if (strlen($digits) >= 9) {
            $targetLast9 = substr($digits, -9);
            $rows = self::query()->select(self::COLUMNS)->get();

            foreach ($rows as $row) {
                foreach (['contact', 'contact2'] as $col) {
                    $phoneDigits = preg_replace('/\D+/', '', (string) ($row[$col] ?? '')) ?? '';
                    if (strlen($phoneDigits) >= 9 && substr($phoneDigits, -9) === $targetLast9) {
                        return $row;
                    }
                }
            }
        }

        return null;
    }

    public static function setStatus(int $ownerId, string $status): bool
    {
        $clean = strtolower(trim($status));
        if (!in_array($clean, self::STATUSES, true)) {
            $clean = 'inactive';
        }
        self::updateWhere(['owner_id' => $ownerId], ['status' => $clean], 1);
        return true;
    }

    public static function setActiveState(int $ownerId, int $active): bool
    {
        return self::setStatus($ownerId, $active === 1 ? 'active' : 'inactive');
    }

    public static function setSuspendedState(int $ownerId, int $suspended, ?string $remark = null): bool
    {
        $payload = ['status' => $suspended === 1 ? 'suspended' : 'inactive'];
        if ($remark !== null) {
            $cleanRemark = trim($remark);
            $payload['remark'] = $cleanRemark !== '' ? $cleanRemark : null;
        }
        self::updateWhere(['owner_id' => $ownerId], $payload, 1);
        return true;
    }

    /**
     * Extract a valid positive monthly fee from an owner row, or null when unset / <= 0.
     *
     * @param array<string, mixed>|null $owner
     */
    public static function monthlyFeeFromRow(?array $owner): ?float
    {
        if ($owner === null || !array_key_exists('monthly_fee', $owner) || $owner['monthly_fee'] === null) {
            return null;
        }
        if ($owner['monthly_fee'] === '' || !is_numeric($owner['monthly_fee'])) {
            return null;
        }
        $val = round((float) $owner['monthly_fee'], 2);
        return $val > 0.0 ? $val : null;
    }

    /**
     * Look up an owner's configured monthly fee by owner_id, or null when unset / <= 0.
     *
     * @param int|string $ownerId
     */
    public static function monthlyFeeForOwner($ownerId): ?float
    {
        return self::monthlyFeeFromRow(self::findById($ownerId));
    }

    /**
     * Update `monthly_fee` for every registered owner and return total owner count.
     */
    public static function setMonthlyFeeForAll(float $amount): int
    {
        $clean = round($amount, 2);
        $totalOwners = self::countAll();
        if ($totalOwners > 0) {
            $filtered = self::filterFillable(['monthly_fee' => $clean]);
            self::query()
                ->where('owner_id', '>', 0)
                ->update($filtered);
        }
        return $totalOwners;
    }

    /**
     * Summarize configured `monthly_fee` values across all registered owners.
     *
     * @return array{
     *     current_fee: float|null,
     *     total_owners: int,
     *     configured_owners: int,
     *     unset_owners: int,
     *     distinct_fees: array<int, float>
     * }
     */
    public static function monthlyFeeSummary(): array
    {
        $rows = self::query()
            ->select(['owner_id', 'monthly_fee'])
            ->orderBy('owner_id', 'DESC')
            ->get();

        $total = count($rows);
        $configured = 0;
        $unset = 0;
        $distinctMap = [];
        $currentFee = null;

        foreach ($rows as $row) {
            $fee = self::monthlyFeeFromRow($row);
            if ($fee !== null) {
                $configured++;
                if ($currentFee === null) {
                    $currentFee = $fee;
                }
                $distinctMap[number_format($fee, 2, '.', '')] = $fee;
            } else {
                $unset++;
            }
        }

        // If zero owners exist yet, fall back to the latest configured fee in activity logs.
        if ($total === 0) {
            $currentFee = self::latestLoggedMonthlyFee();
        }

        $distinctFees = array_values($distinctMap);
        sort($distinctFees);

        return [
            'current_fee' => $currentFee,
            'total_owners' => $total,
            'configured_owners' => $configured,
            'unset_owners' => $unset,
            'distinct_fees' => $distinctFees,
        ];
    }

    /**
     * Return the active fleet monthly fee (positive LKR) or null when not configured.
     */
    public static function currentMonthlyFee(): ?float
    {
        return self::monthlyFeeSummary()['current_fee'];
    }

    /**
     * Read the latest positive `monthly_fee` written to `user_activity_log` when no owners exist yet.
     */
    private static function latestLoggedMonthlyFee(): ?float
    {
        try {
            $row = UserActivityLog::query()
                ->select(['new_values'])
                ->where('module', 'settings')
                ->where('target_table', 'owner')
                ->where('action_type', 'UPDATE')
                ->orderBy('log_id', 'DESC')
                ->limit(1)
                ->first();

            if ($row === null || empty($row['new_values'])) {
                return null;
            }
            $decoded = json_decode((string) $row['new_values'], true);
            if (!is_array($decoded) || !isset($decoded['monthly_fee']) || !is_numeric($decoded['monthly_fee'])) {
                return null;
            }
            $val = round((float) $decoded['monthly_fee'], 2);
            return $val > 0.0 ? $val : null;
        } catch (\Throwable $exception) {
            return null;
        }
    }

    /**
     * @param array<string, mixed> $attributes
     * @return array<string, mixed>
     */
    private static function protectNicAttributes(array $attributes): array
    {
        if (!isset($attributes['nic_number']) || !is_string($attributes['nic_number'])) {
            return $attributes;
        }

        $raw = trim($attributes['nic_number']);
        if ($raw === '') {
            return $attributes;
        }

        $attributes['nic_number'] = Security::hashNic($raw);
        return $attributes;
    }

    /**
     * @param int|string $raw
     */
    private static function parseNumericId($raw): int
    {
        if (is_int($raw)) {
            return $raw > 0 ? $raw : 0;
        }
        $str = trim((string) $raw);
        if (ctype_digit($str) && strlen($str) <= 9) {
            return (int) $str;
        }
        if (preg_match('/^(?:OWN[-_]?|#)?0*(\d{1,9})$/i', $str, $m) === 1) {
            return (int) $m[1];
        }
        return 0;
    }
}
