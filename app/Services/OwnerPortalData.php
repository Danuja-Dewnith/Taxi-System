<?php

declare(strict_types=1);

namespace App\Services;

use App\Models\BillDetail;
use App\Models\Driver;
use App\Models\MonthIncome;
use App\Models\MonthlyIncomeLimit;
use App\Models\Pasenger;
use App\Models\Turn;
use App\Models\Vehicle;
use App\Models\VehiclePayments;
use Core\Security;
use DateTimeImmutable;
use PDOException;
use RuntimeException;

/**
 * Aggregates fleet vehicles, drivers, turn/trip history, monthly income, and licence payment data
 * for the Owner Portal (all real `taxi_f` data — clean empty states when no rows exist).
 */
final class OwnerPortalData
{
    /**
     * Load enriched vehicles and drivers belonging strictly to `$ownerId`.
     *
     * @return array{
     *     vehicles: array<int, array<string, mixed>>,
     *     drivers: array<int, array<string, mixed>>,
     *     vehicleStats: array{total: int, active: int, inactive: int, suspended: int},
     *     driverStats: array{total: int, active: int, inactive: int}
     * }
     */
    public static function fleet(int $ownerId): array
    {
        $rawDrivers = [];
        $rawVehicles = [];
        $turnMap = [];

        if ($ownerId > 0) {
            try {
                $rawDrivers = Driver::findByOwnerId($ownerId);
            } catch (PDOException|RuntimeException $e) {
                $rawDrivers = [];
            }

            try {
                $rawVehicles = Vehicle::findByOwnerId($ownerId);
            } catch (PDOException|RuntimeException $e) {
                $rawVehicles = [];
            }

            try {
                foreach (Turn::allTurns() as $t) {
                    $tId = (int) ($t['turn_id'] ?? 0);
                    if ($tId > 0) {
                        $turnMap[$tId] = Turn::displayNo($t, '#' . $tId);
                    }
                }
            } catch (PDOException|RuntimeException $e) {
                $turnMap = [];
            }
        }

        $driverMap = [];
        foreach ($rawDrivers as $d) {
            $dId = (int) ($d['driver_id'] ?? 0);
            if ($dId > 0) {
                $driverMap[$dId] = $d;
            }
        }

        $vehiclesByDriver = [];
        $vehicles = [];
        $vehicleStats = ['total' => 0, 'active' => 0, 'inactive' => 0, 'suspended' => 0];

        foreach ($rawVehicles as $v) {
            $vId = (int) ($v['vehicle_id'] ?? 0);
            $dId = (int) ($v['driver_id'] ?? 0);
            $tId = (int) ($v['turn_id'] ?? 0);
            $rawStatus = strtolower(trim((string) ($v['status'] ?? 'active')));
            $statusKey = in_array($rawStatus, ['active', 'inactive', 'suspended'], true) ? $rawStatus : 'active';
            $isSuspended = $statusKey === 'suspended';
            $isActive = $statusKey === 'active';

            $vehicleStats['total']++;
            $vehicleStats[$statusKey]++;

            $drv = $driverMap[$dId] ?? null;
            $turnName = $turnMap[$tId] ?? ($tId > 0 ? 'Turn #' . $tId : '—');

            $item = $v + [
                'vehicle_id' => $vId,
                'status_key' => $statusKey,
                'status_label' => $isSuspended ? 'Suspended' : ($isActive ? 'Active' : 'Inactive'),
                'turn_name' => $turnName,
                'driver_name' => $drv !== null ? (string) ($drv['name'] ?? '') : 'Unassigned',
                'driver_nic' => $drv !== null ? Security::displayNic($drv['nic_number'] ?? null, '') : '',
                'driver_contact' => $drv !== null ? (string) ($drv['contact'] ?? '') : '',
            ];
            $vehicles[] = $item;

            if ($dId > 0 && !isset($vehiclesByDriver[$dId])) {
                $vehiclesByDriver[$dId] = $item;
            }
        }

        $drivers = [];
        $driverStats = ['total' => 0, 'active' => 0, 'inactive' => 0];

        foreach ($rawDrivers as $d) {
            $dId = (int) ($d['driver_id'] ?? 0);
            $rawStatus = strtolower(trim((string) ($d['status'] ?? 'active')));
            $statusKey = in_array($rawStatus, ['active', 'inactive', 'suspended'], true) ? $rawStatus : 'active';
            $isActive = $statusKey === 'active';
            $driverStats['total']++;
            $driverStats[$isActive ? 'active' : 'inactive']++;

            $assigned = $vehiclesByDriver[$dId] ?? null;
            $maskedNic = Security::displayNic($d['nic_number'] ?? null, '—');
            $drivers[] = array_merge($d, [
                'driver_id' => $dId,
                'nic_hash' => (string) ($d['nic_number'] ?? ''),
                'nic_number' => $maskedNic,
                'status_key' => $statusKey,
                'status_label' => $statusKey === 'suspended' ? 'Suspended' : ($isActive ? 'Active' : 'Inactive'),
                'vehicle_id' => $assigned !== null ? (int) ($assigned['vehicle_id'] ?? 0) : 0,
                'vehicle_no' => $assigned !== null ? (string) ($assigned['registration_no'] ?? '') : '',
                'vehicle_type' => $assigned !== null ? (string) ($assigned['vehicle_type'] ?? '') : '',
                'turn_name' => $assigned !== null ? (string) ($assigned['turn_name'] ?? '') : '',
            ]);
        }

        return [
            'vehicles' => $vehicles,
            'drivers' => $drivers,
            'vehicleStats' => $vehicleStats,
            'driverStats' => $driverStats,
        ];
    }

    /**
     * Load real turn/trip history from `billdetail` + `passenger` for all turns linked to the owner's vehicles.
     *
     * @param array<int, array<string, mixed>> $vehicles
     * @return array<int, array<string, mixed>>
     */
    public static function trips(array $vehicles): array
    {
        $turnIds = [];
        $vehicleByTurn = [];
        foreach ($vehicles as $v) {
            $tId = (int) ($v['turn_id'] ?? 0);
            if ($tId > 0) {
                $turnIds[] = $tId;
                if (!isset($vehicleByTurn[$tId])) {
                    $vehicleByTurn[$tId] = $v;
                }
            }
        }

        if ($turnIds === [] || !BillDetail::isAvailable()) {
            return [];
        }

        $rawBills = [];
        $passengerMap = [];
        try {
            $rawBills = BillDetail::forTurnIds($turnIds, 150);
            $refNos = array_values(array_map(static fn(array $b): int => (int) ($b['refNo'] ?? 0), $rawBills));
            $passengerMap = Pasenger::mapByRefNos($refNos);
        } catch (PDOException|RuntimeException $e) {
            return [];
        }

        $trips = [];
        foreach ($rawBills as $b) {
            $refNo = (int) ($b['refNo'] ?? 0);
            $tId = (int) ($b['turn_id'] ?? 0);
            $veh = $vehicleByTurn[$tId] ?? null;
            $pax = $passengerMap[$refNo] ?? null;
            $cancelled = strtoupper(trim((string) ($b['CancelState'] ?? 'N'))) === 'Y';
            $bdate = (string) ($b['bdate'] ?? '');
            $btime = substr((string) ($b['btime'] ?? ''), 0, 8);

            $trips[] = [
                'ref_no' => $refNo,
                'trip_no' => 'BL-' . $refNo,
                'turn_id' => $tId,
                'turn_name' => $veh !== null ? (string) ($veh['turn_name'] ?? ('Turn #' . $tId)) : ('Turn #' . $tId),
                'vehicle_no' => $veh !== null ? (string) ($veh['registration_no'] ?? '—') : '—',
                'driver_name' => $veh !== null ? (string) ($veh['driver_name'] ?? '—') : '—',
                'destination' => (string) ($b['DesNO'] ?? '—'),
                'passenger_name' => $pax !== null && trim((string) ($pax['passenger_name'] ?? '')) !== ''
                    ? (string) $pax['passenger_name']
                    : '—',
                'trip_date' => $bdate,
                'trip_time' => $btime,
                'actype' => strtoupper(trim((string) ($b['actype'] ?? ''))),
                'capacity' => (string) ($b['capacity'] ?? ($veh['capacity'] ?? '')),
                'passengers_count' => (int) ($b['NoOfPassenger'] ?? 0),
                'bill_type' => strtoupper(trim((string) ($b['BillType'] ?? 'CASH'))),
                'amount' => (float) ($b['price'] ?? 0.0),
                'status' => $cancelled ? 'cancelled' : 'completed',
                'remarks' => (string) ($b['Remarks'] ?? ''),
            ];
        }

        return $trips;
    }

    /**
     * @param array<int, array<string, mixed>> $trips
     * @return array{total: int, completed: int, cancelled: int, revenue: float}
     */
    public static function tripStats(array $trips): array
    {
        $stats = ['total' => count($trips), 'completed' => 0, 'cancelled' => 0, 'revenue' => 0.0];
        foreach ($trips as $t) {
            if (($t['status'] ?? '') === 'cancelled') {
                $stats['cancelled']++;
            } else {
                $stats['completed']++;
                $stats['revenue'] += (float) ($t['amount'] ?? 0.0);
            }
        }
        return $stats;
    }

    /**
     * Compute monthly income card summary from `month_income` (falling back to current-month
     * completed `billdetail` trips if `month_income` has no entry yet for the current month).
     *
     * @param array<int, array<string, mixed>> $vehicles
     * @param array<int, array<string, mixed>> $trips
     * @return array{
     *     current_month_label: string,
     *     current_total: float,
     *     previous_month_label: string,
     *     previous_total: float,
     *     all_time_total: float,
     *     by_vehicle: array<int, array{vehicle_no: string, vehicle_type: string, amount: float}>,
     *     recent_months: array<int, array{month_key: string, month_label: string, amount: float}>,
     *     has_data: bool
     * }
     */
    public static function monthlyIncome(array $vehicles, array $trips = []): array
    {
        $now = new DateTimeImmutable('first day of this month');
        $prev = $now->modify('-1 month');
        $currentKey = $now->format('Y-m-01');
        $currentPrefix = $now->format('Y-m');
        $prevKey = $prev->format('Y-m-01');

        $vehicleMap = [];
        $vehicleIds = [];
        foreach ($vehicles as $v) {
            $vId = (int) ($v['vehicle_id'] ?? 0);
            if ($vId > 0) {
                $vehicleIds[] = $vId;
                $vehicleMap[$vId] = $v;
            }
        }

        $rows = [];
        if ($vehicleIds !== [] && MonthIncome::isAvailable()) {
            try {
                $rows = MonthIncome::forVehicleIds($vehicleIds, 200);
            } catch (PDOException|RuntimeException $e) {
                $rows = [];
            }
        }

        $monthTotals = [];
        $currentByVehicle = [];
        $allTime = 0.0;

        foreach ($rows as $row) {
            $mDate = substr((string) ($row['income_month'] ?? ''), 0, 10);
            if ($mDate === '') {
                continue;
            }
            $mKey = substr($mDate, 0, 7) . '-01';
            $amt = (float) ($row['amount'] ?? 0.0);
            $vId = (int) ($row['vehicle_id'] ?? 0);

            $monthTotals[$mKey] = ($monthTotals[$mKey] ?? 0.0) + $amt;
            $allTime += $amt;

            if ($mKey === $currentKey && $vId > 0) {
                $currentByVehicle[$vId] = ($currentByVehicle[$vId] ?? 0.0) + $amt;
            }
        }

        // If `month_income` has no current-month row yet, derive current month from completed trips
        if (!isset($monthTotals[$currentKey]) && $trips !== []) {
            $derivedCurrent = 0.0;
            foreach ($trips as $t) {
                if (($t['status'] ?? '') !== 'completed') {
                    continue;
                }
                if (strpos((string) ($t['trip_date'] ?? ''), $currentPrefix) === 0) {
                    $derivedCurrent += (float) ($t['amount'] ?? 0.0);
                }
            }
            if ($derivedCurrent > 0.0) {
                $monthTotals[$currentKey] = $derivedCurrent;
                $allTime += $derivedCurrent;
            }
        }

        $currentTotal = (float) ($monthTotals[$currentKey] ?? 0.0);
        $previousTotal = (float) ($monthTotals[$prevKey] ?? 0.0);

        $byVehicle = [];
        foreach ($currentByVehicle as $vId => $amt) {
            $v = $vehicleMap[$vId] ?? null;
            $byVehicle[] = [
                'vehicle_no' => $v !== null ? (string) ($v['registration_no'] ?? ('Vehicle #' . $vId)) : ('Vehicle #' . $vId),
                'vehicle_type' => $v !== null ? (string) ($v['vehicle_type'] ?? '') : '',
                'amount' => $amt,
            ];
        }

        krsort($monthTotals);
        $recentMonths = [];
        foreach (array_slice($monthTotals, 0, 6, true) as $mKey => $amt) {
            $ts = strtotime($mKey);
            $recentMonths[] = [
                'month_key' => $mKey,
                'month_label' => $ts !== false ? date('M Y', $ts) : $mKey,
                'amount' => (float) $amt,
            ];
        }

        $monthlyCap = null;
        try {
            $monthlyCap = MonthlyIncomeLimit::currentLimit();
        } catch (PDOException|RuntimeException $e) {
            $monthlyCap = null;
        }
        $remainingCap = $monthlyCap !== null ? round(max(0.0, $monthlyCap - $currentTotal), 2) : null;
        $capReached = $monthlyCap !== null && $currentTotal >= $monthlyCap;

        return [
            'current_month_label' => $now->format('F Y'),
            'current_total' => $currentTotal,
            'previous_month_label' => $prev->format('F Y'),
            'previous_total' => $previousTotal,
            'all_time_total' => $allTime,
            'monthly_cap' => $monthlyCap,
            'remaining_cap' => $remainingCap,
            'cap_reached' => $capReached,
            'by_vehicle' => $byVehicle,
            'recent_months' => $recentMonths,
            'has_data' => $allTime > 0.0 || $rows !== [],
        ];
    }

    /**
     * Build fleet payment history for an owner's vehicles & drivers from real `payments` rows
     * plus any session receipts recorded via /pay (clean empty array when no payments exist).
     *
     * @param array<int, array<string, mixed>> $vehicles
     * @param array<int, array<string, mixed>> $drivers
     * @return array<int, array<string, mixed>>
     */
    public static function payments(array $vehicles, array $drivers, int $ownerId = 0, string $ownerNic = ''): array
    {
        $cleanOwnerNic = strtolower(trim($ownerNic));
        $driverByNic = [];
        foreach ($drivers as $d) {
            $nicKey = strtolower(trim((string) ($d['nic_hash'] ?? $d['nic_number'] ?? '')));
            if ($nicKey !== '' && $nicKey !== '—') {
                $driverByNic[$nicKey] = $d;
            }
        }
        $vehiclePlates = [];
        $vehicleIds = [];
        foreach ($vehicles as $v) {
            $plate = strtoupper(trim((string) ($v['registration_no'] ?? '')));
            if ($plate !== '') {
                $vehiclePlates[$plate] = $v;
            }
            $vId = (int) ($v['vehicle_id'] ?? 0);
            if ($vId > 0) {
                $vehicleIds[$vId] = true;
            }
        }

        $rows = [];
        $seenRefs = [];

        if (VehiclePayments::isAvailable()) {
            try {
                foreach (VehiclePayments::recentAll(150) as $dbPay) {
                    $pOwnerId = (int) ($dbPay['owner_id'] ?? 0);
                    $pVehicleId = (int) ($dbPay['vehicle_id'] ?? 0);
                    $pNic = strtolower(trim((string) ($dbPay['payer_nic'] ?? '')));
                    $pPlate = strtoupper(trim((string) ($dbPay['vehicle_no'] ?? '')));

                    $belongs = ($ownerId > 0 && $pOwnerId === $ownerId)
                        || ($pVehicleId > 0 && isset($vehicleIds[$pVehicleId]))
                        || ($cleanOwnerNic !== '' && $pNic === $cleanOwnerNic)
                        || ($pNic !== '' && isset($driverByNic[$pNic]))
                        || ($pPlate !== '' && isset($vehiclePlates[$pPlate]));

                    if (!$belongs) {
                        continue;
                    }

                    $ref = (string) ($dbPay['reference'] ?? '');
                    $seenRefs[$ref] = true;
                    $st = (string) ($dbPay['status'] ?? 'pending');
                    $validFrom = (string) ($dbPay['valid_from'] ?? '');
                    $validUntil = (string) ($dbPay['valid_until'] ?? '');
                    $rows[] = [
                        'reference' => $ref,
                        'status' => $st === 'cancelled' ? 'failed' : $st,
                        'vehicle' => (string) ($dbPay['vehicle_no'] ?? 'Unassigned'),
                        'driver_name' => (string) ($dbPay['payer_name'] ?? ''),
                        'driver_nic' => Security::displayNic($dbPay['payer_nic'] ?? null, ''),
                        'valid_from' => $validFrom,
                        'valid_until' => $validUntil,
                        'channel' => VehiclePayments::methodLabel($dbPay['payment_method'] ?? null),
                        'total_amount' => (float) ($dbPay['amount'] ?? 0),
                        'created_at' => (string) ($dbPay['paid_at'] ?? $dbPay['created_at'] ?? date('Y-m-d H:i:s')),
                        'receipt' => $st === 'success',
                    ];
                }
            } catch (PDOException|RuntimeException $e) {
                // Keep resilient if payments table is unavailable
            }
        }

        // Session receipts created through /pay for this owner or their drivers
        $receipts = $_SESSION['_sample_receipts'] ?? [];
        if (is_array($receipts)) {
            foreach ($receipts as $reference => $receipt) {
                if (!is_array($receipt) || isset($seenRefs[(string) $reference])) {
                    continue;
                }
                $rDriver = is_array($receipt['driver'] ?? null) ? $receipt['driver'] : [];
                $rNic = strtolower(trim((string) ($rDriver['nic_hash'] ?? $rDriver['nic'] ?? '')));
                $rOwnerId = (int) ($rDriver['owner_id'] ?? 0);
                $rPlate = strtoupper(trim((string) ($rDriver['vehicle_no'] ?? '')));

                $belongsToOwner = ($ownerId > 0 && $rOwnerId === $ownerId)
                    || ($cleanOwnerNic !== '' && $rNic === $cleanOwnerNic)
                    || ($rNic !== '' && isset($driverByNic[$rNic]))
                    || ($rPlate !== '' && isset($vehiclePlates[$rPlate]));

                if (!$belongsToOwner) {
                    continue;
                }

                $d = $driverByNic[$rNic] ?? null;
                $ts = strtotime((string) ($receipt['paid_at_label'] ?? ''));
                $rows[] = [
                    'reference' => (string) $reference,
                    'status' => 'success',
                    'vehicle' => (string) ($rDriver['vehicle_no'] ?? ($d['vehicle_no'] ?? 'Unassigned')),
                    'driver_name' => (string) ($rDriver['name'] ?? ($d['name'] ?? '')),
                    'driver_nic' => Security::displayNic((string) ($rDriver['nic'] ?? ''), ''),
                    'valid_from' => (string) ($receipt['valid_from'] ?? ''),
                    'valid_until' => (string) ($receipt['valid_until'] ?? ''),
                    'channel' => 'Online',
                    'total_amount' => (float) ($receipt['amount'] ?? 0),
                    'created_at' => date('Y-m-d H:i:s', $ts !== false ? $ts : time()),
                    'receipt' => true,
                ];
            }
        }

        usort($rows, static fn(array $a, array $b): int => strcmp((string) $b['created_at'], (string) $a['created_at']));
        return $rows;
    }

    /**
     * @param array<int, array<string, mixed>> $payments
     * @return array{total: int, success: int, pending: int, paid: float}
     */
    public static function paymentStats(array $payments): array
    {
        return DriverPortalData::paymentStats($payments);
    }
}
