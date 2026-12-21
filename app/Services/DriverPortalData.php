<?php

declare(strict_types=1);

namespace App\Services;

use App\Models\BillDetail;
use App\Models\Pasenger;
use App\Models\VehiclePayments;
use PDOException;
use RuntimeException;

/**
 * Data helpers for Driver Portal desktop & mobile views.
 * Pulls real `taxi_f` data with clean empty states when no rows exist.
 */
final class DriverPortalData
{
    /**
     * @param array<string, mixed> $user    session user
     * @param array<string, mixed>|null $vehicle
     * @return array<int, array<string, mixed>>
     */
    public static function payments(array $user, ?array $vehicle): array
    {
        $plate = (string) ($vehicle['registration_no'] ?? $user['vehicle_no'] ?? '');
        $nic = strtoupper((string) ($user['nic'] ?? ''));
        $vehicleId = (int) ($vehicle['vehicle_id'] ?? 0);

        $rows = [];
        $seenRefs = [];

        if (VehiclePayments::isAvailable()) {
            try {
                foreach (VehiclePayments::recentAll(100) as $dbPay) {
                    $pNic = strtoupper(preg_replace('/\s+/', '', (string) ($dbPay['payer_nic'] ?? '')) ?? '');
                    $pVehicleId = (int) ($dbPay['vehicle_id'] ?? 0);
                    $pPlate = strtoupper(trim((string) ($dbPay['vehicle_no'] ?? '')));

                    $matches = ($nic !== '' && $pNic === $nic)
                        || ($vehicleId > 0 && $pVehicleId === $vehicleId)
                        || ($plate !== '' && $pPlate === strtoupper($plate));

                    if (!$matches) {
                        continue;
                    }

                    $ref = (string) ($dbPay['reference'] ?? '');
                    $seenRefs[$ref] = true;
                    $st = (string) ($dbPay['status'] ?? 'pending');
                    $rows[] = [
                        'reference' => $ref,
                        'status' => $st === 'cancelled' ? 'failed' : $st,
                        'vehicle' => (string) ($dbPay['vehicle_no'] ?: $plate),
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

        usort($rows, static fn(array $a, array $b): int => strcmp((string) $b['created_at'], (string) $a['created_at']));
        return $rows;
    }

    /**
     * @param array<int, array<string, mixed>> $payments
     * @return array{total: int, success: int, pending: int, paid: float}
     */
    public static function paymentStats(array $payments): array
    {
        $stats = ['total' => count($payments), 'success' => 0, 'pending' => 0, 'paid' => 0.0];
        foreach ($payments as $p) {
            if ($p['status'] === 'success') {
                $stats['success']++;
                $stats['paid'] += (float) $p['total_amount'];
            } elseif ($p['status'] === 'pending') {
                $stats['pending']++;
            }
        }
        return $stats;
    }

    /**
     * Load real trip/turn history for the driver's assigned vehicle turn from `billdetail` + `passenger`.
     *
     * @param array<string, mixed>|null $vehicle
     * @return array<int, array<string, mixed>>
     */
    public static function trips(?array $vehicle = null): array
    {
        $turnId = (int) ($vehicle['turn_id'] ?? 0);
        if ($turnId <= 0 || !BillDetail::isAvailable()) {
            return [];
        }

        $rawBills = [];
        $passengerMap = [];
        try {
            $rawBills = BillDetail::forTurnIds([$turnId], 150);
            $refNos = array_values(array_map(static fn(array $b): int => (int) ($b['refNo'] ?? 0), $rawBills));
            $passengerMap = Pasenger::mapByRefNos($refNos);
        } catch (PDOException|RuntimeException $e) {
            return [];
        }

        $turnNo = trim((string) ($vehicle['turn_no'] ?? ''));
        $turnName = $turnNo !== '' && $turnNo !== '—'
            ? $turnNo
            : (string) ($vehicle['turn_name'] ?? ('Turn #' . $turnId));
        $vehicleNo = (string) ($vehicle['registration_no'] ?? '—');

        $trips = [];
        foreach ($rawBills as $b) {
            $refNo = (int) ($b['refNo'] ?? 0);
            $pax = $passengerMap[$refNo] ?? null;
            $cancelled = strtoupper(trim((string) ($b['CancelState'] ?? 'N'))) === 'Y';
            $bdate = (string) ($b['bdate'] ?? '');
            $btime = substr((string) ($b['btime'] ?? ''), 0, 8);

            $trips[] = [
                'ref_no' => $refNo,
                'trip_no' => 'BL-' . $refNo,
                'turn_id' => $turnId,
                'turn_name' => $turnName,
                'vehicle_no' => $vehicleNo,
                'destination' => (string) ($b['DesNO'] ?? '—'),
                'passenger_name' => $pax !== null && trim((string) ($pax['passenger_name'] ?? '')) !== ''
                    ? (string) $pax['passenger_name']
                    : '—',
                'trip_date' => $bdate,
                'trip_time' => $btime,
                'actype' => strtoupper(trim((string) ($b['actype'] ?? ''))),
                'capacity' => (string) ($b['capacity'] ?? ($vehicle['capacity'] ?? '')),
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
}
