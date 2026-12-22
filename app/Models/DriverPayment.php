<?php

declare(strict_types=1);

namespace App\Models;

use Core\Security;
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
    public const MISSING_MONTHLY_FEE_ERROR = 'Monthly licence fee is not configured for this account. Please contact AASL Administration.';
    public const LATE_FEE_PER_MONTH = 0.00;
    public const GATEWAY_FEE = 0.00;

    private bool $usingSampleData = false;

    public function isUsingSampleData(): bool
    {
        return $this->usingSampleData;
    }

    public function normalizeNic(string $nic): string
    {
        return Security::normalizeNic($nic);
    }

    public function isValidNic(string $nic): bool
    {
        return preg_match('/^(\d{9}[VX]|\d{12})$/', $nic) === 1;
    }

    /**
     * Resolve the currently signed-in Driver or Owner directly by their DB ID (no NIC in URL/body needed).
     *
     * @return array<string, mixed>|null
     */
    public function findPayerBySession(
        string $role,
        int $ownerId,
        string $driverId,
        int $requestedVehicleId = 0
    ): ?array {
        if (!Driver::isAvailable()) {
            return null;
        }

        try {
            $this->usingSampleData = false;
            if ($role === 'driver' && $driverId !== '') {
                $driverRow = Driver::findById($driverId);
                return $driverRow !== null ? $this->buildDriverPayer($driverRow) : null;
            }
            if ($role === 'owner' && $ownerId > 0) {
                $ownerRow = Owner::findById($ownerId);
                return $ownerRow !== null ? $this->buildOwnerPayer($ownerRow, $requestedVehicleId) : null;
            }
        } catch (PDOException|RuntimeException $exception) {
            return null;
        }

        return null;
    }

    /**
     * Look up a Driver OR Owner by Sri Lankan NIC (HMAC-SHA-512) using QueryBuilder models.
     *
     * @return array<string, mixed>|null
     */
    public function findDriverByNic(string $nic, int $requestedVehicleId = 0): ?array
    {
        $trimmed = trim($nic);
        $normalized = Security::isHashedNic($trimmed) ? Security::hashNic($trimmed) : $this->normalizeNic($trimmed);

        if (Driver::isAvailable()) {
            try {
                $this->usingSampleData = false;

                // 1. Check Driver table first
                $driverRow = Driver::findByNic($normalized);
                if ($driverRow !== null) {
                    return $this->buildDriverPayer($driverRow);
                }

                // 2. Fall back to Owner table so owners can pay with their own NIC too
                $ownerRow = Owner::findByNic($normalized);
                if ($ownerRow !== null) {
                    return $this->buildOwnerPayer($ownerRow, $requestedVehicleId);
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
        $payer['nic_hash'] = Security::hashNic($normalized);
        $payer['nic'] = Security::maskNic($normalized);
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
    /**
     * Validate a single calendar month (YYYY-MM) and return its range, or null when invalid
     * or outside the selectable window (current month up to December of next year).
     *
     * @return array<string, string>|null
     */
    public function parseMonth(string $monthYm): ?array
    {
        $monthYm = trim($monthYm);
        if (preg_match('/^(\d{4})-(0[1-9]|1[0-2])$/', $monthYm) !== 1) {
            return null;
        }
        $first = new DateTimeImmutable($monthYm . '-01');
        $currentFirst = new DateTimeImmutable('first day of this month today');
        $lastAllowed = new DateTimeImmutable((((int) $currentFirst->format('Y')) + 1) . '-12-01');
        if ($first < $currentFirst || $first > $lastAllowed) {
            return null;
        }
        $last = $first->modify('last day of this month');

        return [
            'month'        => $monthYm,
            'month_label'  => $first->format('F Y'),
            'valid_from'   => $first->format('Y-m-d'),
            'valid_until'  => $last->format('Y-m-d'),
            'period_label' => $first->format('d M Y') . ' – ' . $last->format('d M Y'),
        ];
    }

    /**
     * Selectable month grid (current + next year) with paid / locked flags for a vehicle.
     *
     * @return array<string, mixed>
     */
    public function buildMonthCalendar(int $vehicleId): array
    {
        $paid = [];
        if ($vehicleId > 0 && VehiclePayments::isAvailable()) {
            try {
                $paid = VehiclePayments::paidMonthsForVehicle($vehicleId);
            } catch (PDOException|RuntimeException $exception) {
                $paid = [];
            }
        }

        $currentFirst = new DateTimeImmutable('first day of this month today');
        $year = (int) $currentFirst->format('Y');
        $years = [];
        $default = '';
        foreach ([$year, $year + 1] as $y) {
            $items = [];
            for ($m = 1; $m <= 12; $m++) {
                $first = new DateTimeImmutable(sprintf('%04d-%02d-01', $y, $m));
                $ym = $first->format('Y-m');
                if (in_array($ym, $paid, true)) {
                    $state = 'paid';
                } elseif ($first < $currentFirst) {
                    $state = 'locked';
                } else {
                    $state = 'available';
                    if ($default === '') {
                        $default = $ym;
                    }
                }
                $items[] = [
                    'month' => $ym,
                    'short' => $first->format('M'),
                    'label' => $first->format('F Y'),
                    'state' => $state,
                ];
            }
            $years[] = ['year' => $y, 'months' => $items];
        }

        return ['years' => $years, 'paid' => $paid, 'default' => $default];
    }

    /**
     * Resolve the positive monthly licence fee (LKR) configured on the owner record,
     * or null when no valid fee is set.
     *
     * @param array<string, mixed> $payer
     */
    public function resolveMonthlyFee(array $payer): ?float
    {
        if (array_key_exists('monthly_fee', $payer)) {
            $raw = $payer['monthly_fee'];
            if ($raw === null || $raw === '' || !is_numeric($raw)) {
                return null;
            }
            $val = round((float) $raw, 2);
            return $val > 0.0 ? $val : null;
        }

        if (!$this->usingSampleData && !empty($payer['owner_id']) && Owner::isAvailable()) {
            try {
                return Owner::monthlyFeeForOwner((int) $payer['owner_id']);
            } catch (PDOException|RuntimeException $exception) {
                return null;
            }
        }

        return null;
    }

    public function buildCycleQuote(array $payer, int $requestedVehicleId = 0, string $monthYm = ''): array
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

        $monthlyFee = $this->resolveMonthlyFee($resolvedPayer);
        if ($monthlyFee === null) {
            return ['error' => self::MISSING_MONTHLY_FEE_ERROR, 'status' => 422];
        }

        $month = $this->parseMonth($monthYm);
        if ($month === null) {
            return ['error' => 'Please select a valid month to pay for.', 'status' => 422];
        }

        $quoteVehicleId = (int) ($resolvedPayer['vehicle_id'] ?? 0);
        if ($quoteVehicleId > 0 && VehiclePayments::isAvailable()) {
            try {
                if (VehiclePayments::isMonthPaidForVehicle($quoteVehicleId, $month['month'])) {
                    return ['error' => $month['month_label'] . ' is already paid for this vehicle.', 'status' => 409];
                }
            } catch (PDOException|RuntimeException $exception) {
                // DB unavailable: sample mode, skip duplicate check
            }
        }

        return [
            'driver' => $resolvedPayer,
            'month' => $month['month'],
            'month_label' => $month['month_label'],
            'valid_from' => $month['valid_from'],
            'valid_until' => $month['valid_until'],
            'period_label' => $month['period_label'],
            'lines' => [
                'unit_fee' => $monthlyFee,
                'fee' => $monthlyFee,
            ],
            'total' => $monthlyFee,
        ];
    }

    /**
     * Activate vehicle, driver, owner, and their linked portal accounts after a successful payment,
     * UNLESS the record is currently suspended (`status = 'suspended'`).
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
        if ($vehicle !== null && strtolower((string) ($vehicle['status'] ?? '')) === 'suspended') {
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

            // 1. Activate vehicle & set 1-month eligibility dates
            $today = date('Y-m-d');
            $curActive = (string) ($vehicle['active_date'] ?? '');
            $curExpiry = (string) ($vehicle['expiry_date'] ?? '');
            $stillValid = $curExpiry !== '' && $curExpiry >= $today;

            // Keep an earlier, still-valid active_date; never shorten a later expiry.
            $newActive = ($stillValid && $curActive !== '' && $curActive <= $validFrom) ? $curActive : $validFrom;
            $newExpiry = ($stillValid && $curExpiry > $validUntil) ? $curExpiry : $validUntil;

            Vehicle::updateVehicle($vehicleId, [
                'expiry_date' => $newExpiry,
                'active_date' => $newActive,
                'status'      => 'active',
            ]);
        }

        // 2. Activate driver & linked driver login account (only if driver is NOT suspended)
        if ($driverId > 0) {
            $drv = Driver::findById($driverId);
            if ($drv === null || strtolower((string) ($drv['status'] ?? '')) !== 'suspended') {
                Driver::setActiveState($driverId, 1);
                UserAccount::setActiveByDriverId($driverId, 1);
            }
        }

        // 3. Activate owner & linked owner login account (only if owner is NOT suspended)
        if ($ownerId > 0) {
            $own = Owner::findById($ownerId);
            if ($own === null || strtolower((string) ($own['status'] ?? '')) !== 'suspended') {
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
                            'nic'          => Security::displayNic($row['payer_nic'] ?? null, 'Protected'),
                            'vehicle_no'   => (string) ($row['vehicle_no'] ?? 'Unassigned'),
                        ],
                        'valid_from'   => $from,
                        'valid_until'  => $until,
                        'month_label'  => date('F Y', strtotime($from)),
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
     * @param array<string, mixed> $driverRow
     * @return array<string, mixed>
     */
    private function buildDriverPayer(array $driverRow): array
    {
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
        if ($ownerId <= 0 && $vehicle !== null && !empty($vehicle['owner_id'])) {
            $ownerId = (int) $vehicle['owner_id'];
        }
        $ownerMonthlyFee = null;
        if ($ownerId > 0) {
            try {
                $ownerMonthlyFee = Owner::monthlyFeeForOwner($ownerId);
            } catch (PDOException|RuntimeException $exception) {
                $ownerMonthlyFee = null;
            }
        }

        $driverStatus = strtolower(trim((string) ($driverRow['status'] ?? 'active')));
        $status = in_array($driverStatus, ['active', 'inactive', 'suspended'], true) ? $driverStatus : 'active';
        if ($status !== 'suspended' && $selected !== null && $selected['status'] !== 'active') {
            $status = $selected['status'];
        }

        return [
            'account_role' => 'driver',
            'driver_id' => $driverId,
            'owner_id' => $ownerId,
            'name' => (string) $driverRow['name'],
            'nic' => Security::displayNic($driverRow['nic_number'] ?? null, 'Protected'),
            'nic_hash' => (string) ($driverRow['nic_number'] ?? ''),
            'status' => $status,
            'vehicle_id' => $selected !== null ? (int) $selected['vehicle_id'] : 0,
            'vehicle_no' => $selected !== null ? (string) $selected['registration_no'] : 'Unassigned',
            'vehicle_type' => $selected !== null ? (string) $selected['vehicle_type'] : 'Taxi',
            'expiry_date' => $selected !== null ? (string) $selected['expiry_date'] : '',
            'phone' => (string) ($driverRow['contact'] ?? ''),
            'monthly_fee' => $ownerMonthlyFee,
            'vehicles' => $vehicles,
        ];
    }

    /**
     * @param array<string, mixed> $ownerRow
     * @return array<string, mixed>
     */
    private function buildOwnerPayer(array $ownerRow, int $requestedVehicleId = 0): array
    {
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
        $ownerStatus = strtolower(trim((string) ($ownerRow['status'] ?? 'active')));
        $status = in_array($ownerStatus, ['active', 'inactive', 'suspended'], true) ? $ownerStatus : 'active';
        if ($status !== 'suspended' && $selected !== null && $selected['status'] !== 'active') {
            $status = $selected['status'];
        }

        return [
            'account_role' => 'owner',
            'driver_id' => '',
            'owner_id' => $ownerId,
            'name' => (string) $ownerRow['name'],
            'nic' => Security::displayNic($ownerRow['nic_number'] ?? null, 'Protected'),
            'nic_hash' => (string) ($ownerRow['nic_number'] ?? ''),
            'status' => $status,
            'vehicle_id' => $selected !== null ? (int) $selected['vehicle_id'] : 0,
            'vehicle_no' => $selected !== null ? (string) $selected['registration_no'] : 'No vehicle registered',
            'vehicle_type' => $selected !== null ? (string) $selected['vehicle_type'] : 'Taxi',
            'expiry_date' => $selected !== null ? (string) $selected['expiry_date'] : '',
            'phone' => (string) ($ownerRow['contact'] ?? ''),
            'monthly_fee' => Owner::monthlyFeeFromRow($ownerRow),
            'vehicles' => $ownerVehicles,
        ];
    }

    /**
     * @param array<string, mixed> $vehicle
     * @return array<string, mixed>
     */
    private function formatVehicleEntry(array $vehicle): array
    {
        $rawStatus = strtolower(trim((string) ($vehicle['status'] ?? 'active')));
        $status = in_array($rawStatus, ['active', 'inactive', 'suspended'], true) ? $rawStatus : 'active';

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
                'vehicle_type' => 'Car',
                'expiry_date' => '',
                'phone' => '+94 77 412 8890',
                'monthly_fee' => self::MONTHLY_FEE,
                'vehicles' => [
                    [
                        'vehicle_id' => 1,
                        'registration_no' => 'WP CAB-4821',
                        'vehicle_type' => 'Car',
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
                'vehicle_type' => 'Wagon',
                'expiry_date' => '',
                'phone' => '+94 71 234 5678',
                'monthly_fee' => self::MONTHLY_FEE,
                'vehicles' => [
                    [
                        'vehicle_id' => 2,
                        'registration_no' => 'WP CAE-9034',
                        'vehicle_type' => 'Wagon',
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
                'vehicle_type' => 'Car',
                'expiry_date' => '',
                'phone' => '+94 77 111 2201',
                'monthly_fee' => self::MONTHLY_FEE,
                'vehicles' => [
                    [
                        'vehicle_id' => 1,
                        'registration_no' => 'WP CAB-4821',
                        'vehicle_type' => 'Car',
                        'expiry_date' => '',
                        'status' => 'active',
                    ],
                ],
            ],
        ];
    }
}
