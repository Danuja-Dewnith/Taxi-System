<?php

declare(strict_types=1);

namespace App\Services;

use App\Models\Driver;
use App\Models\TaxiGroup;
use App\Models\Turn;
use App\Models\Vehicle;
use App\Models\VehiclePayments;
use PDOException;
use RuntimeException;

/**
 * Aggregates fleet vehicles, drivers, and licence payment data for the Owner Portal.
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
        $groupMap = [];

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
                        $turnMap[$tId] = (string) ($t['turn_name'] ?? ('T-' . (int) ($t['turn_no'] ?? 0)));
                    }
                }
            } catch (PDOException|RuntimeException $e) {
                $turnMap = [];
            }

            try {
                foreach (TaxiGroup::allGroups() as $g) {
                    $gId = (int) ($g['GroupID'] ?? 0);
                    if ($gId > 0) {
                        $groupMap[$gId] = (string) ($g['Name'] ?? '');
                    }
                }
            } catch (PDOException|RuntimeException $e) {
                $groupMap = [];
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
            $gId = (int) ($v['taxi_group_id'] ?? 0);
            $isActive = (int) ($v['is_active'] ?? 1) === 1;
            $isSuspended = (int) ($v['is_suspended'] ?? 0) === 1;

            $statusKey = $isSuspended ? 'suspended' : ($isActive ? 'active' : 'inactive');
            $vehicleStats['total']++;
            $vehicleStats[$statusKey]++;

            $drv = $driverMap[$dId] ?? null;
            $turnName = $turnMap[$tId] ?? ($tId > 0 ? 'Turn #' . $tId : '—');
            $groupName = $groupMap[$gId] ?? '';

            $item = $v + [
                'vehicle_id' => $vId,
                'status_key' => $statusKey,
                'status_label' => $isSuspended ? 'Suspended' : ($isActive ? 'Active' : 'Inactive'),
                'turn_name' => $turnName,
                'taxi_group_name' => $groupName,
                'driver_name' => $drv !== null ? (string) ($drv['name'] ?? '') : 'Unassigned',
                'driver_nic' => $drv !== null ? (string) ($drv['nic_number'] ?? '') : '',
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
            $isActive = (int) ($d['is_active'] ?? 1) === 1;
            $driverStats['total']++;
            $driverStats[$isActive ? 'active' : 'inactive']++;

            $assigned = $vehiclesByDriver[$dId] ?? null;
            $drivers[] = $d + [
                'driver_id' => $dId,
                'status_key' => $isActive ? 'active' : 'inactive',
                'status_label' => $isActive ? 'Active' : 'Inactive',
                'vehicle_no' => $assigned !== null ? (string) ($assigned['registration_no'] ?? '') : '',
                'vehicle_type' => $assigned !== null ? (string) ($assigned['vehicle_type'] ?? '') : '',
                'turn_name' => $assigned !== null ? (string) ($assigned['turn_name'] ?? '') : '',
            ];
        }

        return [
            'vehicles' => $vehicles,
            'drivers' => $drivers,
            'vehicleStats' => $vehicleStats,
            'driverStats' => $driverStats,
        ];
    }

    /**
     * Build fleet payment history for an owner's vehicles & drivers, including any
     * session receipts recorded via /pay for the owner's NIC or any of their drivers.
     *
     * @param array<int, array<string, mixed>> $vehicles
     * @param array<int, array<string, mixed>> $drivers
     * @return array<int, array<string, mixed>>
     */
    public static function payments(array $vehicles, array $drivers, int $ownerId = 0, string $ownerNic = ''): array
    {
        $cleanOwnerNic = strtoupper(preg_replace('/\s+/', '', trim($ownerNic)) ?? '');
        $driverByNic = [];
        foreach ($drivers as $d) {
            $nic = strtoupper(preg_replace('/\s+/', '', (string) ($d['nic_number'] ?? '')) ?? '');
            if ($nic !== '') {
                $driverByNic[$nic] = $d;
            }
        }
        $vehiclePlates = [];
        foreach ($vehicles as $v) {
            $plate = strtoupper(trim((string) ($v['registration_no'] ?? '')));
            if ($plate !== '') {
                $vehiclePlates[$plate] = $v;
            }
        }

        $rows = [];
        $seenRefs = [];

        // Real payment rows from the `payments` table in MySQL
        if (VehiclePayments::isAvailable()) {
            try {
                foreach (VehiclePayments::recentAll(100) as $dbPay) {
                    $pOwnerId = (int) ($dbPay['owner_id'] ?? 0);
                    $pNic = strtoupper(preg_replace('/\s+/', '', (string) ($dbPay['payer_nic'] ?? '')) ?? '');
                    $pPlate = strtoupper(trim((string) ($dbPay['vehicle_no'] ?? '')));

                    $belongs = ($ownerId > 0 && $pOwnerId === $ownerId)
                        || ($cleanOwnerNic !== '' && $pNic === $cleanOwnerNic)
                        || ($pNic !== '' && isset($driverByNic[$pNic]))
                        || ($pPlate !== '' && isset($vehiclePlates[$pPlate]));

                    if (!$belongs) {
                        continue;
                    }

                    $ref = (string) ($dbPay['reference'] ?? '');
                    $seenRefs[$ref] = true;
                    $st = (string) ($dbPay['status'] ?? 'pending');
                    $rows[] = [
                        'reference' => $ref,
                        'status' => $st === 'cancelled' ? 'failed' : $st,
                        'vehicle' => (string) ($dbPay['vehicle_no'] ?? 'Unassigned'),
                        'driver_name' => (string) ($dbPay['payer_name'] ?? ''),
                        'driver_nic' => $pNic,
                        'channel' => (string) ($dbPay['payment_method'] ?: 'PayHere'),
                        'total_amount' => (float) ($dbPay['amount'] ?? 0),
                        'created_at' => (string) ($dbPay['paid_at'] ?? $dbPay['created_at'] ?? date('Y-m-d H:i:s')),
                        'receipt' => $st === 'success',
                    ];
                }
            } catch (PDOException|RuntimeException $e) {
                // Fall back cleanly if payments table is unavailable
            }
        }

        // Session receipts created through /pay for this owner or any driver under this owner
        $receipts = $_SESSION['_sample_receipts'] ?? [];
        if (is_array($receipts)) {
            foreach ($receipts as $reference => $receipt) {
                if (!is_array($receipt) || isset($seenRefs[(string) $reference])) {
                    continue;
                }
                $rDriver = is_array($receipt['driver'] ?? null) ? $receipt['driver'] : [];
                $rNic = strtoupper(preg_replace('/\s+/', '', (string) ($rDriver['nic'] ?? '')) ?? '');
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
                    'driver_nic' => $rNic,
                    'channel' => 'Online',
                    'total_amount' => (float) ($receipt['amount'] ?? 0),
                    'created_at' => date('Y-m-d H:i:s', $ts !== false ? $ts : time()),
                    'receipt' => true,
                ];
            }
        }

        // Starter sample history anchored to the owner's real vehicles/drivers when available
        $plates = [];
        foreach ($vehicles as $v) {
            $plates[] = [
                'vehicle' => (string) ($v['registration_no'] ?? 'Unassigned'),
                'driver_name' => (string) ($v['driver_name'] ?? ''),
                'driver_nic' => (string) ($v['driver_nic'] ?? ''),
            ];
        }
        if ($plates === [] && $drivers !== []) {
            foreach ($drivers as $d) {
                $plates[] = [
                    'vehicle' => 'Unassigned',
                    'driver_name' => (string) ($d['name'] ?? ''),
                    'driver_nic' => (string) ($d['nic_number'] ?? ''),
                ];
            }
        }

        if ($plates !== []) {
            $seed = [
                [4, 'pending', 'Online Bank', 9000.00, 'TXN-OW-9104'],
                [35, 'success', 'Credit Card', 4500.00, 'TXN-OW-8942'],
                [68, 'success', 'Online Bank', 9000.00, 'TXN-OW-8715'],
                [124, 'failed', 'Debit Card', 4500.00, 'TXN-OW-8501'],
            ];

            $countPlates = count($plates);
            foreach ($seed as $idx => [$days, $status, $channel, $amount, $ref]) {
                $slot = $plates[$idx % $countPlates];
                $rows[] = [
                    'reference' => $ref,
                    'status' => $status,
                    'vehicle' => $slot['vehicle'],
                    'driver_name' => $slot['driver_name'],
                    'driver_nic' => $slot['driver_nic'],
                    'channel' => $channel,
                    'total_amount' => $amount,
                    'created_at' => date('Y-m-d H:i:s', strtotime('-' . $days . ' days')),
                    'receipt' => false,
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
