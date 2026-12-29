<?php

declare(strict_types=1);

namespace App\Models;

use Core\Model;

/**
 * Maps to the `shift_sale` table in the `taxi_f` database.
 */
class ShiftSale extends Model
{
    protected static string $table = 'shift_sale';
    protected static string $primaryKey = 'shift_sale_id';

    public const OPEN = 'open';
    public const CLOSED = 'closed';
    public const SUP_APPROVED = 'sup_approved';
    public const MANAGER_APPROVED = 'manager_approved';
    public const SYNCED = 'synced';

    public const STATUSES = [
        self::OPEN,
        self::CLOSED,
        self::SUP_APPROVED,
        self::MANAGER_APPROVED,
        self::SYNCED,
    ];
    public const SYSTEM = 'SYSTEM';
    public const MANUAL = 'MANUAL';
    public const COMBINED = 'COMBINED';
    public const SALE_TYPES = [self::SYSTEM, self::MANUAL, self::COMBINED];

    /** @var array<int, string> */
    protected static array $fillable = [
        'shift_type_id',
        'sale_type',
        'shift_date',
        'started_at',
        'ended_at',
        'opening_bill_no',
        'closing_bill_no',
        'system_bill_count',
        'system_cancelled_count',
        'system_cash_total',
        'system_card_total',
        'system_total_sales',
        'manual_book_no',
        'manual_opening_no',
        'manual_closing_no',
        'downtime_from',
        'downtime_to',
        'manual_reason',
        'manual_bill_count',
        'manual_cancelled_count',
        'manual_cash_total',
        'manual_card_total',
        'manual_total_sales',
        'bill_count',
        'cancelled_count',
        'cash_total',
        'card_total',
        'total_sales',
        'status',
        'closed_by',
        'entered_by',
        'entered_at',
        'sup_approved_by',
        'sup_approved_at',
        'mgr_approved_by',
        'mgr_approved_at',
        'synced_by',
        'synced_at',
        'remark',
    ];

    /**
     * @return array<string, mixed>|null
     */
    public static function findById(int $id): ?array
    {
        if ($id <= 0) {
            return null;
        }
        return self::find($id);
    }

    /**
     * Returns the single currently open SYSTEM shift, or null if none is open.
     *
     * @return array<string, mixed>|null
     */
    public static function currentOpen(): ?array
    {
        return self::query()
            ->where('sale_type', 'SYSTEM')
            ->where('status', 'open')
            ->orderBy('shift_sale_id', 'DESC')
            ->first();
    }

    public static function hasAnyShift(): bool
    {
        return self::query()->select(['shift_sale_id'])->limit(1)->first() !== null;
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    public static function listRecent(int $limit = 30): array
    {
        return self::query()
            ->orderBy('shift_sale_id', 'DESC')
            ->limit(max(1, $limit))
            ->get();
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    public static function listByStatus(?string $status = null, int $limit = 100): array
    {
        $q = self::query();
        if ($status !== null && in_array($status, self::STATUSES, true)) {
            $q->where('status', $status);
        }
        return $q->orderBy('shift_sale_id', 'DESC')
            ->limit(max(1, $limit))
            ->get();
    }

    public static function countByStatus(string $status): int
    {
        if (!in_array($status, self::STATUSES, true)) {
            return 0;
        }
        return self::query()->where('status', $status)->count();
    }

    /**
     * Load shift sales matching any of the given statuses, newest shift date and ID first.
     *
     * @param array<int, string> $statuses
     * @return array<int, array<string, mixed>>
     */
    public static function byStatuses(array $statuses, int $limit = 200): array
    {
        $valid = array_values(array_unique(array_filter(
            $statuses,
            static fn(string $s): bool => in_array($s, self::STATUSES, true)
        )));
        if ($valid === []) {
            return [];
        }

        return self::query()
            ->whereIn('status', $valid)
            ->orderBy('shift_date', 'DESC')
            ->orderBy('shift_sale_id', 'DESC')
            ->limit(max(1, $limit))
            ->get();
    }

    /**
     * Load Duty Manager approved (and synced) shifts within an inclusive `shift_date` window.
     *
     * @return array<int, array<string, mixed>>
     */
    public static function approvedBetween(string $from, string $to): array
    {
        return self::query()
            ->whereIn('status', [self::MANAGER_APPROVED, self::SYNCED])
            ->where('shift_date', '>=', $from)
            ->where('shift_date', '<=', $to)
            ->orderBy('shift_date', 'ASC')
            ->orderBy('shift_sale_id', 'ASC')
            ->get();
    }
}
