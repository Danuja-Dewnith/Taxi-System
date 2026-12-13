<?php

declare(strict_types=1);

namespace App\Models;

use DateTimeImmutable;
use PDOException;
use RuntimeException;

/**
 * Vehicle Revenue Licence Payment domain model (rolling 1-month cycle, zero late/gateway fees).
 * Supports both Drivers (by driver NIC) and Owners (by owner NIC, including multi-vehicle selection).
 * Uses QueryBuilder-backed Driver, Owner & Vehicle models (zero raw SQL), with automatic
 * session fallback if MySQL is offline.
 */
class DriverPayment
{
    public const MONTHLY_FEE = 4000.00;
    public const LATE_FEE_PER_MONTH = 0.00;
    public const GATEWAY_FEE = 0.00;

    private bool $usingSampleData = false;

    public function isUsingSampleData(): bool
    {
        return $this->usingSampleData;
    }

    public function normalizeNic(string $nic): string
    {
        return strtoupper(preg_replace('/\s+/', '', trim($nic)) ?? '');
    }

    public function isValidNic(string $nic): bool
    {
        return preg_match('/^(\d{9}[VX]|\d{12})$/', $nic) === 1;
    }

    /**
     * Look up a Driver OR Owner by Sri Lankan NIC using QueryBuilder models.
     *
     * @return array<string, mixed>|null
     */
    public function findDriverByNic(string $nic, int $requestedVehicleId = 0): ?array
    {
        $normalized = $this->normalizeNic($nic);

        if (Driver::isAvailable()) {
            try {
                $this->usingSampleData = false;

                // 1. Check Driver table first
                $driverRow = Driver::findByNic($normalized);
                if ($driverRow !== null) {
                    $driverId = (string) ($driverRow['driver_id'] ?? '');
                    $ownerId = (int) ($driverRow['owner_id'] ?? 0);
                    $vehicle = null;
                    try {
                        if ($driverId !== '') {
                            $vehicle = Vehicle::findByDriverId($driverId);
                        }
                    } catch (PDOException|RuntimeException $exception) {
                        $vehicle = null;
                    }

                    $vehicles = [];
                    if ($vehicle !== null) {
                        $vehicles[] = $this->formatVehicleEntry($vehicle);
                    }

                    $selected = $vehicles[0] ?? null;
                    $status = (int) ($driverRow['is_suspended'] ?? 0) === 1
                        ? 'suspended'
                        : ((int) ($driverRow['is_active'] ?? 1) === 0 ? 'inactive' : 'active');
                    if ($status !== 'suspended' && $selected !== null && $selected['status'] !== 'active') {
                        $status = $selected['status'];
                    }

                    return [
                        'account_role' => 'driver',
                        'driver_id' => $driverId,
                        'owner_id' => $ownerId,
                        'name' => (string) $driverRow['name'],
                        'nic' => (string) ($driverRow['nic_number'] ?? $normalized),
                        'status' => $status,
                        'vehicle_id' => $selected !== null ? (int) $selected['vehicle_id'] : 0,
                        'vehicle_no' => $selected !== null ? (string) $selected['registration_no'] : 'Unassigned',
                        'vehicle_type' => $selected !== null ? (string) $selected['vehicle_type'] : 'Taxi',
                        'expiry_date' => $selected !== null ? (string) $selected['expiry_date'] : '',
                        'phone' => (string) ($driverRow['contact'] ?? ''),
                        'vehicles' => $vehicles,
                    ];
                }

                // 2. Fall back to Owner table so owners can pay with their own NIC too
                $ownerRow = Owner::findByNic($normalized);
                if ($ownerRow !== null) {
                    $ownerId = (int) ($ownerRow['owner_id'] ?? 0);
                    $ownerVehicles = [];
                    try {
                        if ($ownerId > 0) {
                            foreach (Vehicle::findByOwnerId($ownerId) as $vRow) {
                                $ownerVehicles[] = $this->formatVehicleEntry($vRow);
                            }
                        }
                    } catch (PDOException|RuntimeException $exception) {
                        $ownerVehicles = [];
                    }

                    $selected = $this->selectVehicle($ownerVehicles, $requestedVehicleId);
                    $status = (int) ($ownerRow['is_suspended'] ?? 0) === 1
                        ? 'suspended'
                        : ((int) ($ownerRow['is_active'] ?? 1) === 0 ? 'inactive' : 'active');
                    if ($status !== 'suspended' && $selected !== null && $selected['status'] !== 'active') {
                        $status = $selected['status'];
                    }

                    return [
                        'account_role' => 'owner',
                        'driver_id' => '',
                        'owner_id' => $ownerId,
                        'name' => (string) $ownerRow['name'],
                        'nic' => (string) ($ownerRow['nic_number'] ?? $normalized),
                        'status' => $status,
                        'vehicle_id' => $selected !== null ? (int) $selected['vehicle_id'] : 0,
                        'vehicle_no' => $selected !== null ? (string) $selected['registration_no'] : 'No vehicle registered',
                        'vehicle_type' => $selected !== null ? (string) $selected['vehicle_type'] : 'Taxi',
                        'expiry_date' => $selected !== null ? (string) $selected['expiry_date'] : '',
                        'phone' => (string) ($ownerRow['contact'] ?? ''),
                        'vehicles' => $ownerVehicles,
                    ];
                }

                return null;
            } catch (PDOException|RuntimeException $exception) {
                // Fall back to sample data if tables are not imported yet.
            }
        }

        $this->usingSampleData = true;
        $samples = $this->sampleDrivers();
        if (!isset($samples[$normalized])) {
            return null;
        }
        $payer = $samples[$normalized];
        if (!empty($payer['vehicles']) && $requestedVehicleId > 0) {
            $picked = $this->selectVehicle($payer['vehicles'], $requestedVehicleId);
            if ($picked !== null) {
                $payer['vehicle_id'] = (int) $picked['vehicle_id'];
                $payer['vehicle_no'] = (string) $picked['registration_no'];
                $payer['vehicle_type'] = (string) $picked['vehicle_type'];
                $payer['expiry_date'] = (string) $picked['expiry_date'];
            }
        }
        return $payer;
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    public function sampleDriverList(): array
    {
        return array_values($this->sampleDrivers());
    }

    /**
     * Build a 1-month rolling cycle quote starting from today (e.g. 2026-12-13 -> 2027-01-13).
     * No late fee and no gateway service charge.
     *
     * @param array<string, mixed> $payer
     * @return array<string, mixed>
     */
    public function buildCycleQuote(array $payer, int $requestedVehicleId = 0): array
    {
        $resolvedPayer = $payer;
        $vehicles = isset($payer['vehicles']) && is_array($payer['vehicles']) ? $payer['vehicles'] : [];
        if ($vehicles !== []) {
            $picked = $this->selectVehicle($vehicles, $requestedVehicleId);
            if ($picked !== null) {
                $resolvedPayer['vehicle_id'] = (int) $picked['vehicle_id'];
                $resolvedPayer['vehicle_no'] = (string) $picked['registration_no'];
                $resolvedPayer['vehicle_type'] = (string) $picked['vehicle_type'];
                $resolvedPayer['expiry_date'] = (string) $picked['expiry_date'];
                $resolvedPayer['status'] = (string) $picked['status'];
            }
        }

        $start = new DateTimeImmutable('today');
        $end = $start->modify('+1 month');

        $validFrom = $start->format('Y-m-d');
        $validUntil = $end->format('Y-m-d');
        $periodLabel = $start->format('d M Y') . ' – ' . $end->format('d M Y');

        return [
            'driver' => $resolvedPayer,
            'valid_from' => $validFrom,
            'valid_until' => $validUntil,
            'period_label' => $periodLabel,
            'lines' => [
                'unit_fee' => self::MONTHLY_FEE,
                'fee' => self::MONTHLY_FEE,
            ],
            'total' => self::MONTHLY_FEE,
        ];
    }

    /**
     * Record a 1-month cycle payment and activate the vehicle for that 1-month window.
     *
     * @param array<string, mixed> $quote
     * @return array<string, mixed>
     */
    public function recordPayment(array $quote): array
    {
        $reference = 'MG-' . date('Ymd') . '-' . random_int(100000, 999999);
        $paidAtLabel = date('d M Y, h:i A');
        $validFrom = (string) ($quote['valid_from'] ?? date('Y-m-d'));
        $validUntil = (string) ($quote['valid_until'] ?? date('Y-m-d', strtotime('+1 month')));
        $periodLabel = (string) ($quote['period_label'] ?? ($validFrom . ' – ' . $validUntil));

        if (Vehicle::isAvailable()) {
            try {
                $this->activateAfterSuccess(
                    (int) ($quote['driver']['vehicle_id'] ?? 0),
                    (int) ($quote['driver']['driver_id'] ?? 0),
                    (int) ($quote['driver']['owner_id'] ?? 0),
                    $validFrom,
                    $validUntil
                );
            } catch (PDOException|RuntimeException $exception) {
                // Keep receipt generation resilient even if DB write fails
            }
        }

        $receipt = [
            'reference' => $reference,
            'paid_at_label' => $paidAtLabel,
            'driver' => $quote['driver'],
            'valid_from' => $validFrom,
            'valid_until' => $validUntil,
            'period_label' => $periodLabel,
            'fee' => (float) ($quote['lines']['fee'] ?? self::MONTHLY_FEE),
            'amount' => (float) ($quote['total'] ?? self::MONTHLY_FEE),
        ];

        if (!isset($_SESSION['_sample_receipts']) || !is_array($_SESSION['_sample_receipts'])) {
            $_SESSION['_sample_receipts'] = [];
        }
        $_SESSION['_sample_receipts'][$reference] = $receipt;

        return $receipt;
    }

    /**
     * Activate vehicle, driver, owner, and their linked portal accounts after a successful payment,
     * UNLESS the vehicle is currently suspended (`is_suspended = 1`).
     */
    public function activateAfterSuccess(
        int $vehicleId,
        int $driverId,
        int $ownerId,
        string $validFrom,
        string $validUntil
    ): void {
        $vehicle = $vehicleId > 0 ? Vehicle::findById($vehicleId) : null;

        // Rule: Never activate if the vehicle is suspended
        if ($vehicle !== null && (int) ($vehicle['is_suspended'] ?? 0) === 1) {
            return;
        }

        // Resolve missing driver_id / owner_id from the vehicle record
        if ($vehicle !== null) {
            if ($driverId <= 0 && !empty($vehicle['driver_id'])) {
                $driverId = (int) $vehicle['driver_id'];
            }
            if ($ownerId <= 0 && !empty($vehicle['owner_id'])) {
                $ownerId = (int) $vehicle['owner_id'];
            }

            // 1. Activate vehicle & set 1-month eligibility dates (keep is_suspended untouched)
            Vehicle::updateVehicle($vehicleId, [
                'issue_date'  => $validFrom,
                'expiry_date' => $validUntil,
                'active_date' => $validFrom,
                'active_time' => date('H:i:s'),
                'is_active'   => 1,
            ]);
        }

        // 2. Activate driver & linked driver login account (only if driver is NOT suspended)
        if ($driverId > 0) {
            $drv = Driver::findById($driverId);
            if ($drv === null || (int) ($drv['is_suspended'] ?? 0) !== 1) {
                Driver::setActiveState($driverId, 1);
                UserAccount::setActiveByDriverId($driverId, 1);
            }
        }

        // 3. Activate owner & linked owner login account (only if owner is NOT suspended)
        if ($ownerId > 0) {
            $own = Owner::findById($ownerId);
            if ($own === null || (int) ($own['is_suspended'] ?? 0) !== 1) {
                Owner::setActiveState($ownerId, 1);
                UserAccount::setActiveByOwnerId($ownerId, 1);
            }
        }
    }

    /**
     * @return array<string, mixed>|null
     */
    public function findReceipt(string $reference): ?array
    {
        if (VehiclePayments::isAvailable()) {
            try {
                $row = VehiclePayments::findByReference($reference);
                if ($row !== null && ($row['status'] ?? '') === 'success') {
                    $from = (string) $row['valid_from'];
                    $until = (string) $row['valid_until'];
                    $paidAt = (string) ($row['paid_at'] ?? $row['updated_at'] ?? '');
                    return [
                        'reference'     => (string) $row['reference'],
                        'paid_at_label' => $paidAt !== '' ? date('d M Y, h:i A', strtotime($paidAt)) : date('d M Y, h:i A'),
                        'driver' => [
                            'account_role' => (string) ($row['account_role'] ?? 'driver'),
                            'name'         => (string) ($row['payer_name'] ?? ''),
                            'nic'          => (string) ($row['payer_nic'] ?? ''),
                            'vehicle_no'   => (string) ($row['vehicle_no'] ?? 'Unassigned'),
                        ],
                        'valid_from'   => $from,
                        'valid_until'  => $until,
                        'period_label' => date('d M Y', strtotime($from)) . ' – ' . date('d M Y', strtotime($until)),
                        'fee'          => (float) $row['amount'],
                        'amount'       => (float) $row['amount'],
                    ];
                }
            } catch (PDOException|RuntimeException $exception) {
                // Fall back to session receipt
            }
        }

        if (!isset($_SESSION['_sample_receipts'][$reference]) || !is_array($_SESSION['_sample_receipts'][$reference])) {
            return null;
        }
        return $_SESSION['_sample_receipts'][$reference];
    }

    /**
     * @param array<string, mixed> $vehicle
     * @return array<string, mixed>
     */
    private function formatVehicleEntry(array $vehicle): array
    {
        $status = 'active';
        if ((int) ($vehicle['is_suspended'] ?? 0) === 1) {
            $status = 'suspended';
        } elseif ((int) ($vehicle['is_active'] ?? 1) === 0) {
            $status = 'inactive';
        }

        return [
            'vehicle_id' => (int) ($vehicle['vehicle_id'] ?? 0),
            'registration_no' => (string) ($vehicle['registration_no'] ?? 'Unassigned'),
            'vehicle_type' => (string) ($vehicle['vehicle_type'] ?? 'Taxi'),
            'expiry_date' => (string) ($vehicle['expiry_date'] ?? ''),
            'status' => $status,
        ];
    }

    /**
     * @param array<int, array<string, mixed>> $vehicles
     * @return array<string, mixed>|null
     */
    private function selectVehicle(array $vehicles, int $requestedVehicleId): ?array
    {
        if ($vehicles === []) {
            return null;
        }
        if ($requestedVehicleId > 0) {
            foreach ($vehicles as $v) {
                if ((int) ($v['vehicle_id'] ?? 0) === $requestedVehicleId) {
                    return $v;
                }
            }
        }
        return $vehicles[0];
    }

    /**
     * @return array<string, array<string, mixed>>
     */
    private function sampleDrivers(): array
    {
        return [
            '199421801452' => [
                'account_role' => 'driver',
                'driver_id' => 'DRV001',
                'owner_id' => 1,
                'name' => 'Kamal Perera',
                'nic' => '199421801452',
                'status' => 'active',
                'vehicle_id' => 1,
                'vehicle_no' => 'WP CAB-4821',
                'vehicle_type' => 'Sedan',
                'expiry_date' => '',
                'phone' => '+94 77 412 8890',
                'vehicles' => [
                    [
                        'vehicle_id' => 1,
                        'registration_no' => 'WP CAB-4821',
                        'vehicle_type' => 'Sedan',
                        'expiry_date' => '',
                        'status' => 'active',
                    ],
                ],
            ],
            '881234567V' => [
                'account_role' => 'driver',
                'driver_id' => 'DRV002',
                'owner_id' => 2,
                'name' => 'Nimal Silva',
                'nic' => '881234567V',
                'status' => 'active',
                'vehicle_id' => 2,
                'vehicle_no' => 'WP CAE-9034',
                'vehicle_type' => 'Mini',
                'expiry_date' => '',
                'phone' => '+94 71 234 5678',
                'vehicles' => [
                    [
                        'vehicle_id' => 2,
                        'registration_no' => 'WP CAE-9034',
                        'vehicle_type' => 'Mini',
                        'expiry_date' => '',
                        'status' => 'active',
                    ],
                ],
            ],
            '197512304512' => [
                'account_role' => 'owner',
                'driver_id' => '',
                'owner_id' => 1,
                'name' => 'Sunil Jayawardena',
                'nic' => '197512304512',
                'status' => 'active',
                'vehicle_id' => 1,
                'vehicle_no' => 'WP CAB-4821',
                'vehicle_type' => 'Sedan',
                'expiry_date' => '',
                'phone' => '+94 77 111 2201',
                'vehicles' => [
                    [
                        'vehicle_id' => 1,
                        'registration_no' => 'WP CAB-4821',
                        'vehicle_type' => 'Sedan',
                        'expiry_date' => '',
                        'status' => 'active',
                    ],
                ],
            ],
        ];
    }
}
