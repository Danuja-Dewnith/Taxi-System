<?php

declare(strict_types=1);

namespace App\Services;

use App\Models\AdminUserAccount;
use App\Models\ShiftOperator;
use App\Models\ShiftSale;
use App\Models\ShiftType;
use Core\Database;
use DomainException;
use PDO;
use RuntimeException;
use Throwable;

/**
 * Business rules for Shift Sales (Sale End), Manual Downtime Sales,
 * Billing/Cancellation Shift Gates, and Multi-Step Approvals:
 *   open -> closed -> sup_approved (ASA_SUP) -> manager_approved (DUTY_MANAGER) -> synced (SYNC)
 *
 * Uses PHP timestamps (`Asia/Colombo`) consistently with `billdetail.bdate` / `btime`,
 * and coordinates under the shared `taxi_dispatch` MySQL lock to prevent races with
 * PAX bill issuance and bill cancellation.
 */
class ShiftSaleService
{
    /** @var array<string, array{from: string, to: string, by_col: string, at_col: string, label: string, action_label: string}> */
    public const APPROVAL_STEPS = [
        'ASA_SUP' => [
            'from'         => 'closed',
            'to'           => 'sup_approved',
            'by_col'       => 'sup_approved_by',
            'at_col'       => 'sup_approved_at',
            'label'        => 'ASA Supervisor Approval',
            'action_label' => 'Approve (ASA SUP)',
        ],
        'DUTY_MANAGER' => [
            'from'         => 'sup_approved',
            'to'           => 'manager_approved',
            'by_col'       => 'mgr_approved_by',
            'at_col'       => 'mgr_approved_at',
            'label'        => 'Duty Manager Approval',
            'action_label' => 'Approve (Duty Manager)',
        ],
        'SYNC' => [
            'from'         => 'manager_approved',
            'to'           => 'synced',
            'by_col'       => 'synced_by',
            'at_col'       => 'synced_at',
            'label'        => 'ERP Sync',
            'action_label' => 'Mark Synced',
        ],
    ];

    /** @var array<string, string> */
    public const STATUS_LABELS = [
        'open'             => 'Open',
        'closed'           => 'Closed',
        'sup_approved'     => 'SUP Approved',
        'manager_approved' => 'Manager Approved',
        'synced'           => 'Synced',
    ];

    /**
     * Returns the single open SYSTEM shift (enriched with shift_type fields), or null.
     *
     * @return array<string, mixed>|null
     */
    public function currentOpen(): ?array
    {
        $row = ShiftSale::currentOpen();
        if ($row === null) {
            return null;
        }
        $enriched = $this->enrichShifts([$row]);
        return $enriched[0] ?? $row;
    }

    public function hasAnyShift(): bool
    {
        return ShiftSale::hasAnyShift();
    }

    /**
     * Running summary for the currently open SYSTEM shift (`[started_at, now+1s)`).
     *
     * @param array<string, mixed> $openShift
     * @return array<string, mixed>
     */
    public function liveSummary(array $openShift): array
    {
        $db = $this->db();
        $startedAt = (string) ($openShift['started_at'] ?? date('Y-m-d H:i:s'));
        $upTo = date('Y-m-d H:i:s', time() + 1);
        $totals = $this->windowTotals($db, $startedAt, $upTo);
        $shiftId = (int) ($openShift['shift_sale_id'] ?? 0);

        return array_merge($totals, [
            'operators' => $shiftId > 0 ? ShiftOperator::forShift($shiftId) : [],
        ]);
    }

    /**
     * Pick a smart default shift_type for a given clock time (`HH:MM:SS`).
     * - When closing a shift, stays within that shift's `duration_hours` cadence:
     *   24h -> same 24h type; 8h/12h -> picks another type whose window contains `$timeHms`,
     *   otherwise advances to the next type by `start_time` (preventing early-close reopen of the same shift).
     * - When starting the very first shift (`$closingType === null`), prefers non-24h types
     *   whose window contains `$timeHms` so `D` (24h) does not shadow `A`/`B`/`C`.
     *
     * @param array<string, mixed>|null $closingType
     * @return array<string, mixed>|null
     */
    public function suggestShiftTypeForTime(string $timeHms, ?array $closingType = null): ?array
    {
        $active = ShiftType::activeTypes();
        if ($active === []) {
            return null;
        }

        if ($closingType !== null) {
            $closingId = (int) ($closingType['shift_type_id'] ?? 0);
            $closingDur = (int) ($closingType['duration_hours'] ?? 8);
            $sameDur = array_values(array_filter(
                $active,
                static fn(array $t): bool => (int) ($t['duration_hours'] ?? 0) === $closingDur
            ));
            if ($sameDur === []) {
                $sameDur = $active;
            }
            usort($sameDur, static fn(array $a, array $b): int => strcmp((string) $a['start_time'], (string) $b['start_time']));

            if ($closingDur === 24 || count($sameDur) === 1) {
                return $sameDur[0];
            }

            // If closing time already falls into a *different* shift window in the same cadence, pick it.
            foreach ($sameDur as $t) {
                if ((int) $t['shift_type_id'] === $closingId) {
                    continue;
                }
                if ($this->timeInWindow($timeHms, (string) $t['start_time'], (string) $t['end_time'])) {
                    return $t;
                }
            }

            // Otherwise advance circularly to the next shift after the closing shift (handles early handovers).
            foreach ($sameDur as $idx => $t) {
                if ((int) $t['shift_type_id'] === $closingId) {
                    return $sameDur[($idx + 1) % count($sameDur)];
                }
            }

            return $sameDur[0];
        }

        // First-ever shift: match non-24h windows first, then fallback by start_time.
        $subDay = array_values(array_filter(
            $active,
            static fn(array $t): bool => (int) ($t['duration_hours'] ?? 0) < 24
        ));
        $pool = $subDay !== [] ? $subDay : $active;
        usort($pool, static fn(array $a, array $b): int => strcmp((string) $a['start_time'], (string) $b['start_time']));

        foreach ($pool as $t) {
            if ($this->timeInWindow($timeHms, (string) $t['start_time'], (string) $t['end_time'])) {
                return $t;
            }
        }
        foreach ($pool as $t) {
            if (strcmp((string) $t['start_time'], $timeHms) > 0) {
                return $t;
            }
        }

        return $pool[0];
    }

    /**
     * One-time bootstrap: start the very first SYSTEM shift when `shift_sale` has no rows yet.
     *
     * @param array<string, mixed> $user
     * @return array<string, mixed>
     */
    public function startFirst(array $user, ?int $shiftTypeId = null): array
    {
        return $this->locked(function () use ($shiftTypeId): array {
            if (ShiftSale::hasAnyShift()) {
                throw new DomainException('A shift already exists. Close the active shift to open the next one.');
            }

            $now = date('Y-m-d H:i:s');
            $type = $this->resolveActiveShiftType($shiftTypeId, substr($now, 11, 8), null);
            if ($type === null) {
                throw new DomainException('No active shift types are configured.');
            }

            $newId = ShiftSale::create([
                'shift_type_id'          => (int) $type['shift_type_id'],
                'sale_type'              => 'SYSTEM',
                'shift_date'             => substr($now, 0, 10),
                'started_at'             => $now,
                'ended_at'               => null,
                'system_bill_count'      => 0,
                'system_cancelled_count' => 0,
                'system_cash_total'      => 0.00,
                'system_card_total'      => 0.00,
                'system_total_sales'     => 0.00,
                'bill_count'             => 0,
                'cancelled_count'        => 0,
                'cash_total'             => 0.00,
                'card_total'             => 0.00,
                'total_sales'            => 0.00,
                'status'                 => 'open',
            ]);

            $created = ShiftSale::findById($newId);
            if ($created === null) {
                throw new RuntimeException('Could not load the newly started shift.');
            }
            $enriched = $this->enrichShifts([$created]);
            return $enriched[0] ?? $created;
        });
    }

    /**
     * Close the currently open SYSTEM shift, snapshot its bill totals over `[started_at, ended_at)`,
     * optionally merge manual downtime sales for that same shift (`COMBINED` or `MANUAL`),
     * and atomically open the next SYSTEM shift starting at `ended_at`.
     *
     * @param array<string, mixed> $user
     * @param array<string, mixed>|null $manualInput Optional manual downtime sales payload
     * @return array{closed: array<string, mixed>, opened: array<string, mixed>}
     */
    public function closeShift(
        int $shiftSaleId,
        array $user,
        ?int $nextShiftTypeId = null,
        string $remark = '',
        ?array $manualInput = null
    ): array {
        $userId = (int) ($user['user_id'] ?? 0);
        if ($userId <= 0) {
            throw new DomainException('Invalid operator account.');
        }

        $cleanRemark = trim($remark);
        if (mb_strlen($cleanRemark) > 1000) {
            throw new DomainException('Closing remark must be 1000 characters or fewer.');
        }

        $manual = $manualInput !== null ? $this->validateManualFields($manualInput) : null;

        return $this->locked(function (PDO $db) use ($shiftSaleId, $userId, $nextShiftTypeId, $cleanRemark, $manual): array {
            $open = ShiftSale::findById($shiftSaleId);
            if ($open === null || (string) ($open['sale_type'] ?? '') !== ShiftSale::SYSTEM || (string) ($open['status'] ?? '') !== ShiftSale::OPEN) {
                throw new DomainException('That shift is no longer open. Refresh the page to see the current shift.');
            }

            $closingType = ShiftType::findById((int) ($open['shift_type_id'] ?? 0));
            $startedAt = (string) ($open['started_at'] ?? date('Y-m-d H:i:s'));
            $endedAt = date('Y-m-d H:i:s');
            if ($endedAt < $startedAt) {
                $endedAt = $startedAt;
            }

            $nextType = $this->resolveActiveShiftType($nextShiftTypeId, substr($endedAt, 11, 8), $closingType);
            if ($nextType === null) {
                throw new DomainException('No active shift type is available to open the next shift.');
            }

            $db->beginTransaction();
            try {
                $totals = $this->windowTotals($db, $startedAt, $endedAt);

                if ($manual !== null) {
                    $hasSystemBills = $totals['opening_bill_no'] !== null
                        || $totals['bill_count'] > 0
                        || $totals['cancelled_count'] > 0;
                    $saleType = $hasSystemBills ? ShiftSale::COMBINED : ShiftSale::MANUAL;

                    $updatePayload = [
                        'sale_type'              => $saleType,
                        'ended_at'               => $endedAt,
                        'opening_bill_no'        => $hasSystemBills ? $totals['opening_bill_no'] : null,
                        'closing_bill_no'        => $hasSystemBills ? $totals['closing_bill_no'] : null,
                        'system_bill_count'      => $hasSystemBills ? $totals['bill_count'] : 0,
                        'system_cancelled_count' => $hasSystemBills ? $totals['cancelled_count'] : 0,
                        'system_cash_total'      => $hasSystemBills ? $totals['cash_total'] : 0.00,
                        'system_card_total'      => $hasSystemBills ? $totals['card_total'] : 0.00,
                        'system_total_sales'     => $hasSystemBills ? $totals['total_sales'] : 0.00,
                        'manual_book_no'         => $manual['manual_book_no'],
                        'manual_opening_no'      => $manual['manual_opening_no'],
                        'manual_closing_no'      => $manual['manual_closing_no'],
                        'downtime_from'          => $manual['downtime_from'],
                        'downtime_to'            => $manual['downtime_to'],
                        'manual_reason'          => $manual['manual_reason'],
                        'manual_bill_count'      => $manual['manual_bill_count'],
                        'manual_cancelled_count' => $manual['manual_cancelled_count'],
                        'manual_cash_total'      => $manual['manual_cash_total'],
                        'manual_card_total'      => $manual['manual_card_total'],
                        'manual_total_sales'     => $manual['manual_total_sales'],
                        'bill_count'             => $totals['bill_count'] + $manual['manual_bill_count'],
                        'cancelled_count'        => $totals['cancelled_count'] + $manual['manual_cancelled_count'],
                        'cash_total'             => round($totals['cash_total'] + $manual['manual_cash_total'], 2),
                        'card_total'             => round($totals['card_total'] + $manual['manual_card_total'], 2),
                        'total_sales'            => round($totals['total_sales'] + $manual['manual_total_sales'], 2),
                        'status'                 => ShiftSale::CLOSED,
                        'closed_by'              => $userId,
                        'entered_by'             => $userId,
                        'entered_at'             => $endedAt,
                        'remark'                 => $cleanRemark !== '' ? $cleanRemark : ($open['remark'] ?? null),
                    ];
                } else {
                    $updatePayload = [
                        'ended_at'               => $endedAt,
                        'opening_bill_no'        => $totals['opening_bill_no'],
                        'closing_bill_no'        => $totals['closing_bill_no'],
                        'system_bill_count'      => $totals['bill_count'],
                        'system_cancelled_count' => $totals['cancelled_count'],
                        'system_cash_total'      => $totals['cash_total'],
                        'system_card_total'      => $totals['card_total'],
                        'system_total_sales'     => $totals['total_sales'],
                        'bill_count'             => $totals['bill_count'],
                        'cancelled_count'        => $totals['cancelled_count'],
                        'cash_total'             => $totals['cash_total'],
                        'card_total'             => $totals['card_total'],
                        'total_sales'            => $totals['total_sales'],
                        'status'                 => ShiftSale::CLOSED,
                        'closed_by'              => $userId,
                        'remark'                 => $cleanRemark !== '' ? $cleanRemark : ($open['remark'] ?? null),
                    ];
                }

                $affected = ShiftSale::updateWhere(
                    ['shift_sale_id' => $shiftSaleId, 'status' => ShiftSale::OPEN],
                    $updatePayload,
                    1
                );
                if ($affected !== 1) {
                    throw new DomainException('Shift was already closed by another operator.');
                }

                ShiftOperator::markShiftClosed($shiftSaleId, $endedAt);

                $nextId = ShiftSale::create([
                    'shift_type_id'          => (int) $nextType['shift_type_id'],
                    'sale_type'              => ShiftSale::SYSTEM,
                    'shift_date'             => substr($endedAt, 0, 10),
                    'started_at'             => $endedAt,
                    'ended_at'               => null,
                    'system_bill_count'      => 0,
                    'system_cancelled_count' => 0,
                    'system_cash_total'      => 0.00,
                    'system_card_total'      => 0.00,
                    'system_total_sales'     => 0.00,
                    'bill_count'             => 0,
                    'cancelled_count'        => 0,
                    'cash_total'             => 0.00,
                    'card_total'             => 0.00,
                    'total_sales'            => 0.00,
                    'status'                 => ShiftSale::OPEN,
                ]);

                $db->commit();
            } catch (Throwable $error) {
                if ($db->inTransaction()) {
                    $db->rollBack();
                }
                throw $error;
            }

            $closedRow = ShiftSale::findById($shiftSaleId);
            $openedRow = ShiftSale::findById($nextId);
            $enriched = $this->enrichShifts(array_values(array_filter([$closedRow, $openedRow])));

            return [
                'closed' => $enriched[0] ?? ($closedRow ?? []),
                'opened' => $enriched[1] ?? ($openedRow ?? []),
            ];
        });
    }

    /**
     * Record a MANUAL downtime sales summary row directly in `status = 'closed'`.
     *
     * @param array<string, mixed> $input
     * @param array<string, mixed> $user
     * @return array<string, mixed>
     */
    public function enterManual(array $input, array $user): array
    {
        $userId = (int) ($user['user_id'] ?? 0);
        if ($userId <= 0) {
            throw new DomainException('Invalid operator account.');
        }

        $shiftTypeId = (int) ($input['shift_type_id'] ?? 0);
        $shiftDate = trim((string) ($input['shift_date'] ?? ''));
        $remark = trim((string) ($input['remark'] ?? ''));

        $type = ShiftType::findById($shiftTypeId);
        if ($type === null || (int) ($type['is_active'] ?? 0) !== 1) {
            throw new DomainException('Select a valid Shift Type for the manual sales entry.');
        }
        if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $shiftDate) !== 1 || strtotime($shiftDate) === false) {
            throw new DomainException('Enter a valid Shift Date (YYYY-MM-DD).');
        }
        if (mb_strlen($remark) > 1000) {
            throw new DomainException('Remark must be 1000 characters or fewer.');
        }

        $manual = $this->validateManualFields($input);

        // Derive started_at / ended_at from downtime window if given, else shift_date + shift_type window.
        $startTime = (string) ($type['start_time'] ?? '06:00:00');
        $endTime = (string) ($type['end_time'] ?? '14:00:00');
        $startedAt = $manual['downtime_from'] ?? ($shiftDate . ' ' . $startTime);
        if ($manual['downtime_to'] !== null) {
            $endedAt = $manual['downtime_to'];
        } else {
            $endDate = ($endTime <= $startTime)
                ? date('Y-m-d', strtotime($shiftDate . ' +1 day'))
                : $shiftDate;
            $endedAt = $endDate . ' ' . $endTime;
        }

        $now = date('Y-m-d H:i:s');
        $newId = ShiftSale::create([
            'shift_type_id'          => $shiftTypeId,
            'sale_type'              => ShiftSale::MANUAL,
            'shift_date'             => $shiftDate,
            'started_at'             => $startedAt,
            'ended_at'               => $endedAt,
            'opening_bill_no'        => null,
            'closing_bill_no'        => null,
            'system_bill_count'      => 0,
            'system_cancelled_count' => 0,
            'system_cash_total'      => 0.00,
            'system_card_total'      => 0.00,
            'system_total_sales'     => 0.00,
            'manual_book_no'         => $manual['manual_book_no'],
            'manual_opening_no'      => $manual['manual_opening_no'],
            'manual_closing_no'      => $manual['manual_closing_no'],
            'downtime_from'          => $manual['downtime_from'],
            'downtime_to'            => $manual['downtime_to'],
            'manual_reason'          => $manual['manual_reason'],
            'manual_bill_count'      => $manual['manual_bill_count'],
            'manual_cancelled_count' => $manual['manual_cancelled_count'],
            'manual_cash_total'      => $manual['manual_cash_total'],
            'manual_card_total'      => $manual['manual_card_total'],
            'manual_total_sales'     => $manual['manual_total_sales'],
            'bill_count'             => $manual['manual_bill_count'],
            'cancelled_count'        => $manual['manual_cancelled_count'],
            'cash_total'             => $manual['manual_cash_total'],
            'card_total'             => $manual['manual_card_total'],
            'total_sales'            => $manual['manual_total_sales'],
            'status'                 => ShiftSale::CLOSED,
            'closed_by'              => null,
            'entered_by'             => $userId,
            'entered_at'             => $now,
            'remark'                 => $remark !== '' ? $remark : null,
        ]);

        $created = ShiftSale::findById($newId);
        if ($created === null) {
            throw new RuntimeException('Could not load saved manual shift sale.');
        }
        $enriched = $this->enrichShifts([$created]);
        return $enriched[0] ?? $created;
    }

    /**
     * Validate manual downtime book details, counts, and monetary totals.
     *
     * @param array<string, mixed> $input
     * @return array{
     *   manual_book_no: ?string,
     *   manual_opening_no: string,
     *   manual_closing_no: string,
     *   downtime_from: ?string,
     *   downtime_to: ?string,
     *   manual_reason: string,
     *   manual_bill_count: int,
     *   manual_cancelled_count: int,
     *   manual_cash_total: float,
     *   manual_card_total: float,
     *   manual_total_sales: float
     * }
     */
    private function validateManualFields(array $input): array
    {
        $bookNo = trim((string) ($input['manual_book_no'] ?? ''));
        $openNo = trim((string) ($input['manual_opening_no'] ?? ''));
        $closeNo = trim((string) ($input['manual_closing_no'] ?? ''));
        $reason = trim((string) ($input['manual_reason'] ?? ''));
        $downFrom = $this->normalizeDateTime((string) ($input['downtime_from'] ?? ''));
        $downTo = $this->normalizeDateTime((string) ($input['downtime_to'] ?? ''));

        $billCountRaw = $input['manual_bill_count'] ?? ($input['bill_count'] ?? 0);
        $cancelCountRaw = $input['manual_cancelled_count'] ?? ($input['cancelled_count'] ?? 0);
        $cashRaw = $input['manual_cash_total'] ?? ($input['cash_total'] ?? 0);
        $cardRaw = $input['manual_card_total'] ?? ($input['card_total'] ?? 0);

        if ($openNo === '' || $closeNo === '') {
            throw new DomainException('Manual Opening Bill No and Closing Bill No are required.');
        }
        if (mb_strlen($openNo) > 30 || mb_strlen($closeNo) > 30 || mb_strlen($bookNo) > 30) {
            throw new DomainException('Manual book / bill numbers must be 30 characters or fewer.');
        }
        if ($reason === '' || mb_strlen($reason) < 3) {
            throw new DomainException('Enter a reason for the manual sales entry (at least 3 characters).');
        }
        if (mb_strlen($reason) > 255) {
            throw new DomainException('Manual reason must be 255 characters or fewer.');
        }
        if ($downFrom !== null && $downTo !== null && $downTo < $downFrom) {
            throw new DomainException('Downtime To must be on or after Downtime From.');
        }

        if (!is_numeric($billCountRaw) || (int) $billCountRaw < 0 || (int) $billCountRaw != $billCountRaw) {
            throw new DomainException('Manual bill count must be a non-negative whole number.');
        }
        if (!is_numeric($cancelCountRaw) || (int) $cancelCountRaw < 0 || (int) $cancelCountRaw != $cancelCountRaw) {
            throw new DomainException('Manual cancelled count must be a non-negative whole number.');
        }
        foreach (['Manual cash total' => $cashRaw, 'Manual card total' => $cardRaw] as $lbl => $val) {
            if (!is_numeric($val) || (float) $val < 0) {
                throw new DomainException("{$lbl} must be a non-negative amount.");
            }
        }

        $cash = round((float) $cashRaw, 2);
        $card = round((float) $cardRaw, 2);

        return [
            'manual_book_no'         => $bookNo !== '' ? $bookNo : null,
            'manual_opening_no'      => $openNo,
            'manual_closing_no'      => $closeNo,
            'downtime_from'          => $downFrom,
            'downtime_to'            => $downTo,
            'manual_reason'          => $reason,
            'manual_bill_count'      => (int) $billCountRaw,
            'manual_cancelled_count' => (int) $cancelCountRaw,
            'manual_cash_total'      => $cash,
            'manual_card_total'      => $card,
            'manual_total_sales'     => round($cash + $card, 2),
        ];
    }

    /**
     * Advance a shift through its next approval step based on the caller's `access_level`.
     * Uses an atomic `WHERE status = :prev` update and enforces separation of duties.
     *
     * @param array<string, mixed> $user
     * @return array{shift: array<string, mixed>, from: string, to: string, label: string}
     */
    public function approve(int $shiftSaleId, array $user, string $remark = ''): array
    {
        $userId = (int) ($user['user_id'] ?? 0);
        $accessLevel = strtoupper(trim((string) ($user['access_level'] ?? '')));
        if ($userId <= 0 || !isset(self::APPROVAL_STEPS[$accessLevel])) {
            throw new DomainException('Your account role is not authorized to approve shift sales.');
        }

        $step = self::APPROVAL_STEPS[$accessLevel];
        $cleanRemark = trim($remark);
        if (mb_strlen($cleanRemark) > 1000) {
            throw new DomainException('Approval remark must be 1000 characters or fewer.');
        }

        $db = $this->db();
        $db->beginTransaction();
        try {
            $shift = ShiftSale::findById($shiftSaleId);
            if ($shift === null) {
                throw new DomainException("Shift sale #{$shiftSaleId} was not found.");
            }
            if ((string) ($shift['status'] ?? '') !== $step['from']) {
                $curLabel = self::STATUS_LABELS[(string) ($shift['status'] ?? '')] ?? (string) ($shift['status'] ?? '');
                throw new DomainException(
                    "Shift #{$shiftSaleId} is currently \"{$curLabel}\" and is not awaiting {$step['label']}."
                );
            }

            // Separation of duties: no user may approve their own closing, manual entry, or prior approval.
            $priorActors = array_filter([
                (int) ($shift['closed_by'] ?? 0),
                (int) ($shift['entered_by'] ?? 0),
                (int) ($shift['sup_approved_by'] ?? 0),
                (int) ($shift['mgr_approved_by'] ?? 0),
            ], static fn(int $id): bool => $id > 0);
            if (in_array($userId, $priorActors, true)) {
                throw new DomainException('You cannot approve a shift sale that you closed, entered, or previously approved.');
            }

            $now = date('Y-m-d H:i:s');
            $update = [
                'status'         => $step['to'],
                $step['by_col']  => $userId,
                $step['at_col']  => $now,
            ];
            if ($cleanRemark !== '') {
                $existingRemark = trim((string) ($shift['remark'] ?? ''));
                $tag = '[' . $accessLevel . '] ' . $cleanRemark;
                $update['remark'] = $existingRemark !== '' ? ($existingRemark . "\n" . $tag) : $tag;
            }

            $affected = ShiftSale::updateWhere(
                ['shift_sale_id' => $shiftSaleId, 'status' => $step['from']],
                $update,
                1
            );
            if ($affected !== 1) {
                throw new DomainException('This shift was already updated by another approver. Please refresh.');
            }

            $db->commit();
        } catch (Throwable $error) {
            if ($db->inTransaction()) {
                $db->rollBack();
            }
            throw $error;
        }

        $updated = ShiftSale::findById($shiftSaleId);
        $enriched = $updated !== null ? $this->enrichShifts([$updated]) : [];

        return [
            'shift' => $enriched[0] ?? ($updated ?? []),
            'from'  => $step['from'],
            'to'    => $step['to'],
            'label' => $step['label'],
        ];
    }

    /**
     * Send a supervisor-approved shift sale back to the ASA Supervisor (`sup_approved -> closed`)
     * with a mandatory reason appended to `remark` (zero schema changes).
     *
     * @param array<string, mixed> $user
     * @return array{shift: array<string, mixed>, reason: string}
     */
    public function sendBack(int $shiftSaleId, array $user, string $reason): array
    {
        $userId = (int) ($user['user_id'] ?? 0);
        $accessLevel = strtoupper(trim((string) ($user['access_level'] ?? '')));
        if ($userId <= 0 || $accessLevel !== 'DUTY_MANAGER') {
            throw new DomainException('Only a Duty Manager can send a shift back to the ASA Supervisor.');
        }

        $normalizedReason = preg_replace('/\r\n|\r|\n/', ' ', trim($reason));
        $cleanReason = trim($normalizedReason !== null ? $normalizedReason : $reason);
        if ($cleanReason === '') {
            throw new DomainException('Please enter a reason before sending the shift back.');
        }
        if (mb_strlen($cleanReason) > 255) {
            throw new DomainException('Send-back reason must be 255 characters or fewer.');
        }

        $actorName = trim((string) ($user['name'] ?? ''));
        $actorUsername = trim((string) ($user['username'] ?? ''));
        $actorLabel = $actorName !== '' ? $actorName : ($actorUsername !== '' ? $actorUsername : ('User #' . $userId));
        $actorLabel = str_replace(['[', ']'], '', $actorLabel);

        $db = $this->db();
        $db->beginTransaction();
        try {
            $shift = ShiftSale::findById($shiftSaleId);
            if ($shift === null) {
                throw new DomainException("Shift sale #{$shiftSaleId} was not found.");
            }
            if ((string) ($shift['status'] ?? '') !== ShiftSale::SUP_APPROVED) {
                $curLabel = self::STATUS_LABELS[(string) ($shift['status'] ?? '')] ?? (string) ($shift['status'] ?? '');
                throw new DomainException(
                    "Shift #{$shiftSaleId} is currently \"{$curLabel}\" and cannot be sent back."
                );
            }

            // Separation of duties: no user may send back a shift they closed, entered, or previously approved.
            $priorActors = array_filter([
                (int) ($shift['closed_by'] ?? 0),
                (int) ($shift['entered_by'] ?? 0),
                (int) ($shift['sup_approved_by'] ?? 0),
                (int) ($shift['mgr_approved_by'] ?? 0),
            ], static fn(int $id): bool => $id > 0);
            if (in_array($userId, $priorActors, true)) {
                throw new DomainException('You cannot send back a shift sale that you closed, entered, or previously approved.');
            }

            $existingRemark = trim((string) ($shift['remark'] ?? ''));
            $entry = '[DUTY_MANAGER SENT BACK · ' . date('d M Y, g:i A') . ' · ' . $actorLabel . '] ' . $cleanReason;
            $newRemark = $existingRemark !== '' ? ($existingRemark . "\n" . $entry) : $entry;

            $affected = ShiftSale::updateWhere(
                ['shift_sale_id' => $shiftSaleId, 'status' => ShiftSale::SUP_APPROVED],
                [
                    'status'          => ShiftSale::CLOSED,
                    'sup_approved_by' => null,
                    'sup_approved_at' => null,
                    'remark'          => $newRemark,
                ],
                1
            );
            if ($affected !== 1) {
                throw new DomainException('This shift was already updated by another user. Please refresh.');
            }

            $db->commit();
        } catch (Throwable $error) {
            if ($db->inTransaction()) {
                $db->rollBack();
            }
            throw $error;
        }

        $updated = ShiftSale::findById($shiftSaleId);
        $enriched = $updated !== null ? $this->enrichShifts([$updated]) : [];

        return [
            'shift'  => $enriched[0] ?? ($updated ?? []),
            'reason' => $cleanReason,
        ];
    }

    /**
     * Record that an operator issued a bill during `$shiftSaleId` (`INSERT IGNORE`).
     */
    public function recordOperator(int $shiftSaleId, int $operatorId): void
    {
        ShiftOperator::addIfMissing($shiftSaleId, $operatorId, date('Y-m-d H:i:s'));
    }

    /**
     * Returns true iff a SYSTEM shift is currently open and the bill's timestamp
     * falls within it (`TIMESTAMP(bdate, btime) >= openShift.started_at`).
     *
     * @param array<string, mixed> $bill
     */
    public function isBillInOpenShift(array $bill): bool
    {
        $open = ShiftSale::currentOpen();
        if ($open === null) {
            return false;
        }
        $bdate = trim((string) ($bill['bdate'] ?? ''));
        if ($bdate === '') {
            return false;
        }
        $btime = substr(trim((string) ($bill['btime'] ?? '00:00:00')), 0, 8);
        if ($btime === '') {
            $btime = '00:00:00';
        }
        $billTs = $bdate . ' ' . $btime;
        $openStart = substr((string) ($open['started_at'] ?? ''), 0, 19);

        return $openStart !== '' && $billTs >= $openStart;
    }

    public function pendingCountForAccessLevel(string $accessLevel): int
    {
        $key = strtoupper(trim($accessLevel));
        if (!isset(self::APPROVAL_STEPS[$key])) {
            return 0;
        }
        return ShiftSale::countByStatus(self::APPROVAL_STEPS[$key]['from']);
    }

    /**
     * Attach shift type info, operator lists, and staff display names to shift rows.
     *
     * @param array<int, array<string, mixed>> $rows
     * @return array<int, array<string, mixed>>
     */
    public function enrichShifts(array $rows): array
    {
        if ($rows === []) {
            return [];
        }

        $typeMap = ShiftType::mapById();

        $staffMap = [];
        foreach (AdminUserAccount::allAccounts() as $u) {
            $uid = (int) ($u['user_id'] ?? 0);
            if ($uid > 0) {
                $name = trim((string) ($u['name'] ?? ''));
                $uname = trim((string) ($u['username'] ?? ''));
                $staffMap[$uid] = $name !== '' ? $name : ($uname !== '' ? $uname : ('User #' . $uid));
            }
        }

        $ids = array_map(static fn(array $r): int => (int) ($r['shift_sale_id'] ?? 0), $rows);
        $opsByShift = ShiftOperator::forShiftIds($ids);

        foreach ($rows as $idx => $r) {
            $sid = (int) ($r['shift_sale_id'] ?? 0);
            $tid = (int) ($r['shift_type_id'] ?? 0);
            $t = $typeMap[$tid] ?? null;

            $rows[$idx]['type_code'] = $t !== null ? (string) ($t['code'] ?? '') : '';
            $rows[$idx]['type_name'] = $t !== null ? (string) ($t['name'] ?? 'Shift') : ('Shift #' . $tid);
            $rows[$idx]['duration_hours'] = $t !== null ? (int) ($t['duration_hours'] ?? 0) : 0;
            $rows[$idx]['start_time'] = $t !== null ? (string) ($t['start_time'] ?? '') : '';
            $rows[$idx]['end_time'] = $t !== null ? (string) ($t['end_time'] ?? '') : '';
            $rows[$idx]['status_label'] = self::STATUS_LABELS[(string) ($r['status'] ?? '')] ?? ucfirst((string) ($r['status'] ?? ''));
            $rows[$idx]['operators'] = $opsByShift[$sid] ?? [];

            $saleType = strtoupper(trim((string) ($r['sale_type'] ?? ShiftSale::SYSTEM)));
            $isManualOnly = $saleType === ShiftSale::MANUAL;
            $isCombined = $saleType === ShiftSale::COMBINED;
            $hasManual = $isManualOnly || $isCombined;
            $hasSystem = !$isManualOnly;

            if ($isManualOnly) {
                $hasStoredManual = (int) ($r['manual_bill_count'] ?? 0) > 0
                    || (int) ($r['manual_cancelled_count'] ?? 0) > 0
                    || (float) ($r['manual_cash_total'] ?? 0) > 0.0
                    || (float) ($r['manual_card_total'] ?? 0) > 0.0
                    || (float) ($r['manual_total_sales'] ?? 0) > 0.0;
                $manBills = $hasStoredManual ? (int) ($r['manual_bill_count'] ?? 0) : (int) ($r['bill_count'] ?? 0);
                $manCancelled = $hasStoredManual ? (int) ($r['manual_cancelled_count'] ?? 0) : (int) ($r['cancelled_count'] ?? 0);
                $manCash = round((float) ($hasStoredManual ? ($r['manual_cash_total'] ?? 0) : ($r['cash_total'] ?? 0)), 2);
                $manCard = round((float) ($hasStoredManual ? ($r['manual_card_total'] ?? 0) : ($r['card_total'] ?? 0)), 2);
                $manTotal = round((float) ($hasStoredManual ? ($r['manual_total_sales'] ?? 0) : ($r['total_sales'] ?? 0)), 2);

                $sysBills = 0;
                $sysCancelled = 0;
                $sysCash = 0.0;
                $sysCard = 0.0;
                $sysTotal = 0.0;
            } else {
                if ($isCombined) {
                    $manBills = (int) ($r['manual_bill_count'] ?? 0);
                    $manCancelled = (int) ($r['manual_cancelled_count'] ?? 0);
                    $manCash = round((float) ($r['manual_cash_total'] ?? 0), 2);
                    $manCard = round((float) ($r['manual_card_total'] ?? 0), 2);
                    $manTotal = round((float) ($r['manual_total_sales'] ?? 0), 2);
                } else {
                    $manBills = 0;
                    $manCancelled = 0;
                    $manCash = 0.0;
                    $manCard = 0.0;
                    $manTotal = 0.0;
                }

                $sysBills = (int) ($r['system_bill_count'] ?? 0);
                $sysCancelled = (int) ($r['system_cancelled_count'] ?? 0);
                $sysCash = round((float) ($r['system_cash_total'] ?? 0), 2);
                $sysCard = round((float) ($r['system_card_total'] ?? 0), 2);
                $sysTotal = round((float) ($r['system_total_sales'] ?? 0), 2);

                $hasStoredSystem = $sysBills > 0 || $sysCancelled > 0 || $sysCash > 0.0 || $sysCard > 0.0 || $sysTotal > 0.0;
                if (!$hasStoredSystem) {
                    $fallbackBills = max(0, (int) ($r['bill_count'] ?? 0) - $manBills);
                    $fallbackCancelled = max(0, (int) ($r['cancelled_count'] ?? 0) - $manCancelled);
                    $fallbackCash = round(max(0.0, (float) ($r['cash_total'] ?? 0) - $manCash), 2);
                    $fallbackCard = round(max(0.0, (float) ($r['card_total'] ?? 0) - $manCard), 2);
                    $fallbackTotal = round(max(0.0, (float) ($r['total_sales'] ?? 0) - $manTotal), 2);

                    if ($fallbackBills > 0 || $fallbackCancelled > 0 || $fallbackCash > 0.0 || $fallbackCard > 0.0 || $fallbackTotal > 0.0) {
                        $sysBills = $fallbackBills;
                        $sysCancelled = $fallbackCancelled;
                        $sysCash = $fallbackCash;
                        $sysCard = $fallbackCard;
                        $sysTotal = $fallbackTotal;
                    }
                }
            }

            $rows[$idx]['has_system'] = $hasSystem;
            $rows[$idx]['has_manual'] = $hasManual;
            $rows[$idx]['is_combined'] = $isCombined;
            $rows[$idx]['man_bill_count'] = $manBills;
            $rows[$idx]['man_cancelled_count'] = $manCancelled;
            $rows[$idx]['man_cash_total'] = $manCash;
            $rows[$idx]['man_card_total'] = $manCard;
            $rows[$idx]['man_total_sales'] = $manTotal;
            $rows[$idx]['sys_bill_count'] = $sysBills;
            $rows[$idx]['sys_cancelled_count'] = $sysCancelled;
            $rows[$idx]['sys_cash_total'] = $sysCash;
            $rows[$idx]['sys_card_total'] = $sysCard;
            $rows[$idx]['sys_total_sales'] = $sysTotal;

            $sentBack = ((string) ($r['status'] ?? '') === ShiftSale::CLOSED)
                ? $this->parseLatestSentBack(isset($r['remark']) ? (string) $r['remark'] : null)
                : ['reason' => null, 'meta' => null];
            $rows[$idx]['sent_back_reason'] = $sentBack['reason'];
            $rows[$idx]['sent_back_meta'] = $sentBack['meta'];

            foreach ([
                'closed_by'       => 'closed_by_name',
                'entered_by'      => 'entered_by_name',
                'sup_approved_by' => 'sup_approved_by_name',
                'mgr_approved_by' => 'mgr_approved_by_name',
                'synced_by'       => 'synced_by_name',
            ] as $idCol => $nameCol) {
                $uid = (int) ($r[$idCol] ?? 0);
                $rows[$idx][$nameCol] = $uid > 0 ? ($staffMap[$uid] ?? ('User #' . $uid)) : null;
            }
        }

        return $rows;
    }

    /**
     * Extract the latest `[DUTY_MANAGER SENT BACK ...]` tag and reason from a shift's `remark`.
     *
     * @return array{reason: ?string, meta: ?string}
     */
    private function parseLatestSentBack(?string $remark): array
    {
        if ($remark === null || trim($remark) === '') {
            return ['reason' => null, 'meta' => null];
        }

        $reason = null;
        $meta = null;
        $lines = preg_split('/\r\n|\r|\n/', $remark) ?: [];
        foreach ($lines as $line) {
            $trimmed = trim($line);
            if ($trimmed === '') {
                continue;
            }
            if (preg_match('/^\[(DUTY_MANAGER SENT BACK[^\]]*)\]\s*(.+)$/u', $trimmed, $matches) === 1) {
                $meta = trim($matches[1]);
                $reason = trim($matches[2]);
            }
        }

        return ['reason' => $reason, 'meta' => $meta];
    }

    /**
     * Aggregate `billdetail` over `[startedAt, endedAt)`.
     *
     * @return array{
     *   opening_bill_no: ?int,
     *   closing_bill_no: ?int,
     *   bill_count: int,
     *   cancelled_count: int,
     *   cash_total: float,
     *   card_total: float,
     *   total_sales: float
     * }
     */
    private function windowTotals(PDO $db, string $startedAt, string $endedAt): array
    {
        $stmt = $db->prepare(
            "SELECT
                MIN(refNo) AS opening_bill_no,
                MAX(refNo) AS closing_bill_no,
                COALESCE(SUM(CASE WHEN COALESCE(CancelState, 'N') <> 'Y' THEN 1 ELSE 0 END), 0) AS bill_count,
                COALESCE(SUM(CASE WHEN COALESCE(CancelState, 'N') = 'Y' THEN 1 ELSE 0 END), 0) AS cancelled_count,
                COALESCE(SUM(CASE WHEN COALESCE(CancelState, 'N') <> 'Y' THEN price ELSE 0 END), 0) AS total_sales,
                COALESCE(SUM(CASE WHEN COALESCE(CancelState, 'N') <> 'Y' AND UPPER(TRIM(COALESCE(BillType, ''))) = 'CASH' THEN price ELSE 0 END), 0) AS cash_total,
                COALESCE(SUM(CASE WHEN COALESCE(CancelState, 'N') <> 'Y' AND UPPER(TRIM(COALESCE(BillType, ''))) = 'CARD' THEN price ELSE 0 END), 0) AS card_total
             FROM billdetail
             WHERE bdate IS NOT NULL
               AND TIMESTAMP(bdate, COALESCE(btime, '00:00:00')) >= ?
               AND TIMESTAMP(bdate, COALESCE(btime, '00:00:00')) < ?"
        );
        $stmt->execute([$startedAt, $endedAt]);
        $row = $stmt->fetch() ?: [];

        $openNo = isset($row['opening_bill_no']) && $row['opening_bill_no'] !== null ? (int) $row['opening_bill_no'] : null;
        $closeNo = isset($row['closing_bill_no']) && $row['closing_bill_no'] !== null ? (int) $row['closing_bill_no'] : null;

        return [
            'opening_bill_no' => $openNo,
            'closing_bill_no' => $closeNo,
            'bill_count'      => (int) ($row['bill_count'] ?? 0),
            'cancelled_count' => (int) ($row['cancelled_count'] ?? 0),
            'cash_total'      => round((float) ($row['cash_total'] ?? 0), 2),
            'card_total'      => round((float) ($row['card_total'] ?? 0), 2),
            'total_sales'     => round((float) ($row['total_sales'] ?? 0), 2),
        ];
    }

    /**
     * @param array<string, mixed>|null $closingType
     * @return array<string, mixed>|null
     */
    private function resolveActiveShiftType(?int $requestedId, string $timeHms, ?array $closingType): ?array
    {
        if ($requestedId !== null && $requestedId > 0) {
            $picked = ShiftType::findById($requestedId);
            if ($picked === null || (int) ($picked['is_active'] ?? 0) !== 1) {
                throw new DomainException('Selected shift type is not valid or inactive.');
            }
            return $picked;
        }
        return $this->suggestShiftTypeForTime($timeHms, $closingType);
    }

    private function timeInWindow(string $timeHms, string $startHms, string $endHms): bool
    {
        if ($startHms === $endHms) {
            return true; // 24-hour shift
        }
        if ($startHms < $endHms) {
            return $timeHms >= $startHms && $timeHms < $endHms;
        }
        // Overnight shift crossing midnight (e.g., 22:00:00 -> 06:00:00)
        return $timeHms >= $startHms || $timeHms < $endHms;
    }

    private function normalizeDateTime(string $raw): ?string
    {
        $clean = trim($raw);
        if ($clean === '') {
            return null;
        }
        $clean = str_replace('T', ' ', $clean);
        if (strlen($clean) === 16) {
            $clean .= ':00';
        }
        $ts = strtotime($clean);
        if ($ts === false) {
            throw new DomainException("Invalid date/time value: {$raw}");
        }
        return date('Y-m-d H:i:s', $ts);
    }

    private function db(): PDO
    {
        return Database::connection() ?? throw new RuntimeException('Database unavailable.');
    }

    /** Share the `taxi_dispatch` advisory lock with CycleService so billing, cancel, and close never race. */
    private function locked(callable $work): mixed
    {
        $db = $this->db();
        if ((int) $db->query("SELECT GET_LOCK('taxi_dispatch', 5)")->fetchColumn() !== 1) {
            throw new DomainException('Another counter operation is in progress. Please try again.');
        }
        try {
            return $work($db);
        } finally {
            $db->query("SELECT RELEASE_LOCK('taxi_dispatch')")->fetchColumn();
        }
    }
}
