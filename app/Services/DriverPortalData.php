<?php

declare(strict_types=1);

namespace App\Services;

use App\Models\VehiclePayments;
use PDOException;
use RuntimeException;

/**
 * Data for the mobile driver portal pages.
 *
 * There are no trip or payment-history tables in the schema yet, so trips are
 * sample data and payment history is sample data plus any payments made in the
 * current session through /pay. Replace these methods when real tables exist.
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
        $plate = (string) ($vehicle['registration_no'] ?? $user['vehicle_no'] ?? 'WP CAB-1234');
        $nic = strtoupper((string) ($user['nic'] ?? ''));
        $driverId = (int) ($user['driver_id'] ?? 0);
        $vehicleId = (int) ($vehicle['vehicle_id'] ?? 0);

        $rows = [];
        $seenRefs = [];

        if (VehiclePayments::isAvailable()) {
            try {
                foreach (VehiclePayments::recentAll(100) as $dbPay) {
                    $pNic = strtoupper(preg_replace('/\s+/', '', (string) ($dbPay['payer_nic'] ?? '')) ?? '');
                    $pDriverId = (int) ($dbPay['driver_id'] ?? 0);
                    $pVehicleId = (int) ($dbPay['vehicle_id'] ?? 0);
                    $pPlate = strtoupper(trim((string) ($dbPay['vehicle_no'] ?? '')));

                    $matches = ($nic !== '' && $pNic === $nic)
                        || ($driverId > 0 && $pDriverId === $driverId)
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
                        'channel' => (string) ($dbPay['payment_method'] ?: 'PayHere'),
                        'total_amount' => (float) ($dbPay['amount'] ?? 0),
                        'created_at' => (string) ($dbPay['paid_at'] ?? $dbPay['created_at'] ?? date('Y-m-d H:i:s')),
                        'receipt' => $st === 'success',
                    ];
                }
            } catch (PDOException|RuntimeException $e) {
                // Fall back to sample rows if payments table is unavailable
            }
        }

        // [days ago, status, channel, amount, reference]
        $seed = [
            [3, 'pending', 'Online Bank', 4000.00, 'TXN-MG-8392'],
            [39, 'failed', 'Debit Card', 4000.00, 'TXN-MG-8205'],
            [177, 'success', 'Credit Card', 4000.00, 'TXN-MG-8410'],
            [310, 'success', 'Cash', 4000.00, 'TXN-MG-8001'],
        ];

        foreach ($seed as [$days, $status, $channel, $amount, $ref]) {
            $rows[] = [
                'reference' => $ref,
                'status' => $status,
                'vehicle' => $plate,
                'channel' => $channel,
                'total_amount' => $amount,
                'created_at' => date('Y-m-d H:i:s', strtotime('-' . $days . ' days')),
                'receipt' => false,
            ];
        }

        $receipts = $_SESSION['_sample_receipts'] ?? [];
        if (is_array($receipts)) {
            foreach ($receipts as $reference => $receipt) {
                if (!is_array($receipt) || isset($seenRefs[(string) $reference]) || strtoupper((string) ($receipt['driver']['nic'] ?? '')) !== $nic) {
                    continue;
                }
                $ts = strtotime((string) ($receipt['paid_at_label'] ?? ''));
                $rows[] = [
                    'reference' => (string) $reference,
                    'status' => 'success',
                    'vehicle' => $plate,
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
     * @return array<int, array<string, mixed>>
     */
    public static function trips(): array
    {
        // [id, days ago, origin, destination, km, status]
        $seed = [
            [9042, 2, 'Colombo Fort', 'Katunayake Airport', 34.2, 'completed'],
            [9041, 2, 'Nugegoda', 'Bambalapitiya', 8.4, 'in_progress'],
            [9038, 4, 'Dehiwala', 'Kaduwela', 19.6, 'completed'],
            [9031, 9, 'Katunayake Airport', 'Negombo', 11.8, 'completed'],
            [9027, 14, 'Maharagama', 'Colombo Fort', 14.1, 'cancelled'],
            [9019, 21, 'Battaramulla', 'Katunayake Airport', 39.5, 'completed'],
            [9004, 48, 'Mount Lavinia', 'Rajagiriya', 12.3, 'completed'],
            [8990, 70, 'Colombo Fort', 'Kandy Road', 21.0, 'completed'],
        ];

        $trips = [];
        foreach ($seed as [$id, $days, $from, $to, $km, $status]) {
            $trips[] = [
                'id' => $id,
                'trip_no' => 'TRP-' . $id,
                'trip_date' => date('Y-m-d', strtotime('-' . $days . ' days')),
                'origin' => $from,
                'destination' => $to,
                'distance_km' => number_format($km, 1),
                'km' => $km,
                'status' => $status,
            ];
        }
        return $trips;
    }

    /**
     * @param array<int, array<string, mixed>> $trips
     * @return array{total: int, completed: int, km: float}
     */
    public static function tripStats(array $trips): array
    {
        $stats = ['total' => count($trips), 'completed' => 0, 'km' => 0.0];
        foreach ($trips as $t) {
            if ($t['status'] === 'completed') {
                $stats['completed']++;
            }
            $stats['km'] += (float) $t['km'];
        }
        return $stats;
    }
}
