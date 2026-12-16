<?php

declare(strict_types=1);

namespace App\Models;

use PDOException;
use RuntimeException;

/**
 * Driver Revenue Licence Payment domain model.
 * Uses QueryBuilder-backed Driver & Vehicle models (zero raw SQL) to verify
 * drivers directly against the `taxi` MySQL Workbench database, with automatic
 * session fallback if MySQL is offline.
 */
class DriverPayment
{
    public const MONTHLY_FEE = 4500.00;
    public const LATE_FEE_PER_MONTH = 500.00;
    public const GATEWAY_FEE = 150.00;

    private const MONTH_NAMES = [
        1 => 'Jan',
        2 => 'Feb',
        3 => 'Mar',
        4 => 'Apr',
        5 => 'May',
        6 => 'Jun',
        7 => 'Jul',
        8 => 'Aug',
        9 => 'Sep',
        10 => 'Oct',
        11 => 'Nov',
        12 => 'Dec',
    ];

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
     * Look up a driver by Sri Lankan NIC using the QueryBuilder Driver & Vehicle models.
     *
     * @return array<string, mixed>|null
     */
    public function findDriverByNic(string $nic): ?array
    {
        $normalized = $this->normalizeNic($nic);

        if (Driver::isAvailable()) {
            try {
                $row = Driver::findByNic($normalized);
                $this->usingSampleData = false;

                if ($row === null) {
                    return null;
                }

                $driverId = (string) ($row['driver_id'] ?? '');
                $vehicle = null;
                try {
                    if ($driverId !== '') {
                        $vehicle = Vehicle::findByDriverId($driverId);
                    }
                } catch (PDOException|RuntimeException $exception) {
                    // Vehicle optional
                }

                $status = (int) ($row['is_active'] ?? 1) === 0 ? 'inactive' : 'active';
                if ($vehicle !== null) {
                    if ((int) ($vehicle['is_suspended'] ?? $vehicle['suspendState'] ?? 0) === 1) {
                        $status = 'suspended';
                    } elseif ((int) ($vehicle['is_active'] ?? $vehicle['activestate'] ?? 1) === 0) {
                        $status = 'inactive';
                    }
                }

                return [
                    'driver_id' => $driverId,
                    'name' => (string) $row['name'],
                    'nic' => (string) ($row['nic_number'] ?? $normalized),
                    'status' => $status,
                    'vehicle_no' => $vehicle !== null ? (string) ($vehicle['registration_no'] ?? $vehicle['Vnumber'] ?? 'Unassigned') : 'Unassigned',
                    'vehicle_type' => $vehicle !== null ? (string) ($vehicle['vehicle_type'] ?? $vehicle['Vtype'] ?? 'Taxi') : 'Taxi',
                    'phone' => (string) ($row['contact'] ?? ''),
                ];
            } catch (PDOException|RuntimeException $exception) {
                // Fall back to sample data if the Driver table is not imported yet.
            }
        }

        $this->usingSampleData = true;
        $drivers = $this->sampleDrivers();
        return $drivers[$normalized] ?? null;
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    public function sampleDriverList(): array
    {
        return array_values($this->sampleDrivers());
    }

    /**
     * @param array<string, mixed> $driver
     * @return array{years: array<int, int>, fee: float, months: array<int, array<string, mixed>>}
     */
    public function getMonthGrid(array $driver, int $year): array
    {
        $normalized = $this->normalizeNic((string) $driver['nic']);
        $currentYear = (int) date('Y');
        $currentMonth = (int) date('n');

        $years = array_values(array_unique([$currentYear - 1, $currentYear, $currentYear + 1]));
        if (!in_array($year, $years, true)) {
            $years[] = $year;
            sort($years);
        }

        $paidMonths = $this->paidMonthsFor($normalized);
        $months = [];

        for ($m = 1; $m <= 12; $m++) {
            $key = sprintf('%04d-%02d', $year, $m);
            $state = $this->resolveMonthState($year, $m, $currentYear, $currentMonth, $paidMonths);

            $months[] = [
                'key' => $key,
                'label' => self::MONTH_NAMES[$m],
                'state' => $state,
                'amount' => self::MONTHLY_FEE,
            ];
        }

        return [
            'years' => $years,
            'fee' => self::MONTHLY_FEE,
            'months' => $months,
        ];
    }

    /**
     * @param array<string, mixed> $driver
     * @param array<int, string> $monthKeys
     * @return array<string, mixed>
     */
    public function buildQuote(array $driver, array $monthKeys): array
    {
        $cleanKeys = $this->sanitizeMonthKeys($monthKeys);
        $paidMonths = $this->paidMonthsFor((string) $driver['nic']);
        $currentYear = (int) date('Y');
        $currentMonth = (int) date('n');

        $payable = [];
        $expired = [];

        foreach ($cleanKeys as $key) {
            [$yStr, $mStr] = explode('-', $key);
            $state = $this->resolveMonthState((int) $yStr, (int) $mStr, $currentYear, $currentMonth, $paidMonths);

            if ($state === 'paid' || $state === 'unavailable') {
                continue;
            }

            $payable[] = $key;
            if ($state === 'expired') {
                $expired[] = $key;
            }
        }

        $count = count($payable);
        $fee = $count * self::MONTHLY_FEE;
        $lateFee = count($expired) * self::LATE_FEE_PER_MONTH;
        $gatewayFee = $count > 0 ? self::GATEWAY_FEE : 0.0;
        $total = $fee + $lateFee + $gatewayFee;

        return [
            'driver' => $driver,
            'months' => $payable,
            'expired' => $expired,
            'lines' => [
                'unit_fee' => self::MONTHLY_FEE,
                'count' => $count,
                'fee' => $fee,
                'late_fee' => $lateFee,
                'gateway_fee' => $gatewayFee,
            ],
            'total' => $total,
        ];
    }

    /**
<<<<<<< Updated upstream
     * @param array<string, mixed> $quote
     * @return array<string, mixed>
     */
    public function recordPayment(array $quote): array
    {
        $nic = $this->normalizeNic((string) $quote['driver']['nic']);
        $months = $quote['months'];
        $reference = 'MG-' . date('Ymd') . '-' . random_int(100000, 999999);
        $paidAtLabel = date('d M Y, h:i A');

        $paid = $this->paidMonthsFor($nic);
        foreach ($months as $key) {
            if (!empty($paid[$key])) {
                throw new RuntimeException('One or more selected months have already been paid.');
            }
            $paid[$key] = true;
        }
        $_SESSION['_sample_paid_months'][$nic] = $paid;

        $receipt = [
            'reference' => $reference,
            'paid_at_label' => $paidAtLabel,
            'driver' => $quote['driver'],
            'months' => $months,
            'fee' => (float) $quote['lines']['fee'],
            'late_fee' => (float) $quote['lines']['late_fee'],
            'gateway_fee' => (float) $quote['lines']['gateway_fee'],
            'amount' => (float) $quote['total'],
        ];

        if (!isset($_SESSION['_sample_receipts']) || !is_array($_SESSION['_sample_receipts'])) {
            $_SESSION['_sample_receipts'] = [];
        }
        $_SESSION['_sample_receipts'][$reference] = $receipt;

        return $receipt;
=======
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
            Vehicle::updateVehicle($vehicleId, [
                'expiry_date' => $validUntil,
                'active_date' => $validFrom,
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
>>>>>>> Stashed changes
    }

    /**
     * @return array<string, mixed>|null
     */
    public function findReceipt(string $reference): ?array
    {
        if (!isset($_SESSION['_sample_receipts'][$reference]) || !is_array($_SESSION['_sample_receipts'][$reference])) {
            return null;
        }

        return $_SESSION['_sample_receipts'][$reference];
    }

    /**
     * @param array<int, string> $keys
     * @return array<int, string>
     */
    private function sanitizeMonthKeys(array $keys): array
    {
        $valid = [];
        foreach ($keys as $key) {
            if (is_string($key) && preg_match('/^\d{4}-(0[1-9]|1[0-2])$/', $key) === 1) {
                $valid[$key] = true;
            }
        }
        $list = array_keys($valid);
        sort($list);
        return $list;
    }

    /**
     * @param array<string, bool> $paidMonths
     */
    private function resolveMonthState(int $year, int $month, int $currentYear, int $currentMonth, array $paidMonths): string
    {
        $key = sprintf('%04d-%02d', $year, $month);
        if (!empty($paidMonths[$key])) {
            return 'paid';
        }

        $targetIndex = ($year * 12) + $month;
        $currentIndex = ($currentYear * 12) + $currentMonth;

        if ($targetIndex > $currentIndex + 3) {
            return 'unavailable';
        }

        if ($targetIndex < $currentIndex) {
            return 'expired';
        }

        return 'available';
    }

    /**
     * @return array<string, bool>
     */
    private function paidMonthsFor(string $nic): array
    {
        if (!isset($_SESSION['_sample_paid_months']) || !is_array($_SESSION['_sample_paid_months'])) {
            $_SESSION['_sample_paid_months'] = [];
        }

        if (!isset($_SESSION['_sample_paid_months'][$nic]) || !is_array($_SESSION['_sample_paid_months'][$nic])) {
            $_SESSION['_sample_paid_months'][$nic] = $this->defaultPaidMonths($nic);
        }

        return $_SESSION['_sample_paid_months'][$nic];
    }

    /**
     * @return array<string, bool>
     */
    private function defaultPaidMonths(string $nic): array
    {
        $year = (int) date('Y');
        $month = (int) date('n');
        $paid = [];

        for ($m = 1; $m <= 11; $m++) {
            $paid[sprintf('%04d-%02d', $year - 1, $m)] = true;
        }
        if ($nic !== '881234567V') {
            $paid[sprintf('%04d-12', $year - 1)] = true;
        }

        $leaveUnpaidBeforeCurrent = $nic === '881234567V' ? 2 : 1;
        $paidThrough = max(0, $month - 1 - $leaveUnpaidBeforeCurrent);
        for ($m = 1; $m <= $paidThrough; $m++) {
            $paid[sprintf('%04d-%02d', $year, $m)] = true;
        }

        return $paid;
    }

    /**
     * @return array<string, array<string, mixed>>
     */
    private function sampleDrivers(): array
    {
        return [
            '199421801452' => [
                'driver_id' => 'DRV001',
                'name' => 'Kamal Perera',
                'nic' => '199421801452',
                'status' => 'active',
                'vehicle_no' => 'WP CAB-4821',
                'vehicle_type' => 'Sedan',
                'phone' => '+94 77 412 8890',
            ],
            '881234567V' => [
                'driver_id' => 'DRV002',
                'name' => 'Nimal Silva',
                'nic' => '881234567V',
                'status' => 'active',
                'vehicle_no' => 'WP CAE-9034',
                'vehicle_type' => 'Mini',
                'phone' => '+94 71 234 5678',
            ],
            '199012345678' => [
                'driver_id' => 'DRV003',
                'name' => 'Saman Kumara',
                'nic' => '199012345678',
                'status' => 'active',
                'vehicle_no' => 'WP KQ-7712',
                'vehicle_type' => 'Van',
                'phone' => '+94 76 890 1234',
            ],
        ];
    }
}
