<?php

declare(strict_types=1);

namespace App\Models;

use Core\Model;
use Core\Security;

/**
 * Maps to the `payments` table in the `taxi_f` database (zero raw SQL).
 */
class VehiclePayments extends Model
{
    protected static string $table = 'payments';
    protected static string $primaryKey = 'payment_id';

    /** Counter payment methods an operator can record (stored value => label). */
    public const MANUAL_METHODS = [
        'MANUAL_CASH' => 'Manual Cash',
        'MANUAL_CARD' => 'Manual Card',
    ];

    /** Value saved for counter payments before cash and card were separated. */
    private const LEGACY_MANUAL = 'MANUAL';

    /** @var array<int, string> */
    protected static array $fillable = [
        'reference',
        'account_role',
        'owner_id',
        'vehicle_id',
        'payer_nic',
        'payer_name',
        'vehicle_no',
        'valid_from',
        'valid_until',
        'amount',
        'currency',
        'status',
        'payhere_payment_id',
        'payhere_status_code',
        'payment_method',
        'paid_at',
    ];

    /**
     * Insert a payment record, guaranteeing `payer_nic` is stored as `<masked>$<HMAC-SHA-512>`
     * inside the existing `payer_nic` column (zero extra columns).
     *
     * @param array<string, mixed> $attributes
     */
    public static function create(array $attributes): int
    {
        if (isset($attributes['payer_nic']) && is_string($attributes['payer_nic'])) {
            $raw = trim($attributes['payer_nic']);
            if ($raw !== '') {
                $attributes['payer_nic'] = Security::hashNic($raw);
            }
        }

        return parent::create($attributes);
    }

    /**
     * Payment category: `online`, `manual_cash`, `manual_card`, or `manual` for old
     * counter payments whose cash/card split was never recorded.
     */
    public static function methodKey(?string $method): string
    {
        $code = strtoupper(trim((string) $method));
        if ($code === self::LEGACY_MANUAL || isset(self::MANUAL_METHODS[$code])) {
            return strtolower($code);
        }
        return 'online';
    }

    public static function methodLabel(?string $method): string
    {
        $key = self::methodKey($method);
        if ($key === 'online') {
            return 'Online';
        }
        return self::MANUAL_METHODS[strtoupper($key)] ?? 'Manual';
    }

    /**
     * @return array<string, mixed>|null
     */
    public static function findByReference(string $reference): ?array
    {
        $clean = trim($reference);
        if ($clean === '') {
            return null;
        }

        return self::query()
            ->where('reference', $clean)
            ->first();
    }

    /**
     * @param array<string, mixed> $data
     */
    public static function updateByReference(string $reference, array $data): int
    {
        $clean = trim($reference);
        if ($clean === '') {
            return 0;
        }

        return self::updateWhere(['reference' => $clean], $data, 1);
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    public static function recentAll(int $limit = 100): array
    {
        return self::query()
            ->orderBy('payment_id', 'DESC')
            ->limit($limit)
            ->get();
    }

    /**
     * Calendar months (YYYY-MM) already paid (status = success) for a vehicle.
     * A month counts as paid if a successful payment starts in it or fully covers it.
     *
     * @return array<int, string>
     */
    public static function paidMonthsForVehicle(int $vehicleId): array
    {
        if ($vehicleId <= 0) {
            return [];
        }

        $rows = self::query()
            ->where('vehicle_id', $vehicleId)
            ->where('status', 'success')
            ->get();

        $paid = [];
        foreach ($rows as $row) {
            $from = strtotime((string) ($row['valid_from'] ?? ''));
            $until = strtotime((string) ($row['valid_until'] ?? ''));
            if ($from === false) {
                continue;
            }
            if ($until === false || $until < $from) {
                $until = $from;
            }
            $paid[date('Y-m', $from)] = true;
            $cursor = strtotime(date('Y-m-01', $from));
            $guard = 0;
            while ($cursor !== false && $cursor <= $until && $guard++ < 600) {
                $monthEnd = strtotime(date('Y-m-t', $cursor));
                if ($cursor >= $from && $monthEnd <= $until) {
                    $paid[date('Y-m', $cursor)] = true;
                }
                $cursor = strtotime('+1 month', $cursor);
            }
        }

        $months = array_keys($paid);
        sort($months);
        return $months;
    }

    public static function isMonthPaidForVehicle(int $vehicleId, string $monthYm): bool
    {
        return in_array($monthYm, self::paidMonthsForVehicle($vehicleId), true);
    }

    /**
     * Load recent manual counter payments recorded by operators.
     *
     * @return array<int, array<string, mixed>>
     */
    public static function recentManual(int $limit = 30): array
    {
        return self::query()
            ->whereIn('payment_method', array_merge([self::LEGACY_MANUAL], array_keys(self::MANUAL_METHODS)))
            ->orderBy('payment_id', 'DESC')
            ->limit($limit)
            ->get();
    }
}
