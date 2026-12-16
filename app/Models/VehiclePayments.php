<?php

declare(strict_types=1);

namespace App\Models;

use Core\Model;

/**
 * Maps to the `payments` table in the `taxi_f` database (zero raw SQL).
 */
class VehiclePayments extends Model
{
    protected static string $table = 'payments';
    protected static string $primaryKey = 'payment_id';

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
     * Load recent manual counter payments recorded by operators.
     *
     * @return array<int, array<string, mixed>>
     */
    public static function recentManual(int $limit = 30): array
    {
        return self::query()
            ->where('payment_method', 'MANUAL')
            ->orderBy('payment_id', 'DESC')
            ->limit($limit)
            ->get();
    }
}
