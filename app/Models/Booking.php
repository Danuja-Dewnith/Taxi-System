<?php

declare(strict_types=1);

namespace App\Models;

use Core\Database;
use PDOException;

class Booking
{
    public const STATUSES = ['pending', 'confirmed', 'completed', 'cancelled'];

    public const VEHICLE_TYPES = [
        'mini' => 'Mini',
        'sedan' => 'Sedan',
        'suv' => 'SUV',
        'van' => 'Van',
    ];

    public const BASE_FARES = [
        'mini' => 2500.00,
        'sedan' => 4000.00,
        'suv' => 5800.00,
        'van' => 5200.00,
    ];

    private bool $usingSampleData = false;

    public function isUsingSampleData(): bool
    {
        return $this->usingSampleData;
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    public function all(?string $status = null): array
    {
        $pdo = Database::connection();

        if ($pdo !== null) {
            try {
                if ($status !== null && in_array($status, self::STATUSES, true)) {
                    $stmt = $pdo->prepare('SELECT * FROM bookings WHERE status = :status ORDER BY pickup_time DESC, id DESC');
                    $stmt->execute(['status' => $status]);
                } else {
                    $stmt = $pdo->query('SELECT * FROM bookings ORDER BY pickup_time DESC, id DESC');
                }

                $this->usingSampleData = false;
                return $stmt->fetchAll();
            } catch (PDOException $exception) {
                // Fall back to sample data if the bookings table is not yet imported.
            }
        }

        $this->usingSampleData = true;
        $items = $this->sampleBookings();

        if ($status !== null && in_array($status, self::STATUSES, true)) {
            $items = array_values(array_filter(
                $items,
                static fn(array $booking): bool => ($booking['status'] ?? '') === $status
            ));
        }

        return $items;
    }

    /**
     * @return array<string, mixed>|null
     */
    public function find(int $id): ?array
    {
        $pdo = Database::connection();

        if ($pdo !== null) {
            try {
                $stmt = $pdo->prepare('SELECT * FROM bookings WHERE id = :id LIMIT 1');
                $stmt->execute(['id' => $id]);
                $row = $stmt->fetch();

                $this->usingSampleData = false;
                return $row !== false ? $row : null;
            } catch (PDOException $exception) {
                // Fall back to sample data below.
            }
        }

        $this->usingSampleData = true;
        foreach ($this->sampleBookings() as $booking) {
            if ((int) $booking['id'] === $id) {
                return $booking;
            }
        }

        return null;
    }

    /**
     * @param array<string, mixed> $data
     */
    public function create(array $data): int
    {
        $vehicleType = (string) ($data['vehicle_type'] ?? 'sedan');
        $fareEstimate = isset($data['fare_estimate']) && is_numeric($data['fare_estimate'])
            ? (float) $data['fare_estimate']
            : (self::BASE_FARES[$vehicleType] ?? 4000.00);

        $record = [
            'booking_code' => $this->generateBookingCode(),
            'passenger_name' => (string) $data['passenger_name'],
            'passenger_phone' => (string) $data['passenger_phone'],
            'pickup_location' => (string) $data['pickup_location'],
            'dropoff_location' => (string) $data['dropoff_location'],
            'vehicle_type' => $vehicleType,
            'pickup_time' => (string) $data['pickup_time'],
            'fare_estimate' => $fareEstimate,
            'status' => 'pending',
            'notes' => $data['notes'] !== '' ? (string) $data['notes'] : null,
        ];

        $pdo = Database::connection();

        if ($pdo !== null) {
            try {
                $sql = 'INSERT INTO bookings
                    (booking_code, passenger_name, passenger_phone, pickup_location, dropoff_location,
                     vehicle_type, pickup_time, fare_estimate, status, notes)
                    VALUES
                    (:booking_code, :passenger_name, :passenger_phone, :pickup_location, :dropoff_location,
                     :vehicle_type, :pickup_time, :fare_estimate, :status, :notes)';

                $stmt = $pdo->prepare($sql);
                $stmt->execute($record);

                $this->usingSampleData = false;
                return (int) $pdo->lastInsertId();
            } catch (PDOException $exception) {
                // Fall back to session sample storage below.
            }
        }

        $this->usingSampleData = true;
        $bookings = $this->sampleBookings();
        $nextId = 1;
        foreach ($bookings as $booking) {
            $nextId = max($nextId, ((int) $booking['id']) + 1);
        }

        $now = date('Y-m-d H:i:s');
        $newBooking = array_merge(['id' => $nextId], $record, [
            'created_at' => $now,
            'updated_at' => $now,
        ]);

        array_unshift($bookings, $newBooking);
        $_SESSION['_sample_bookings'] = $bookings;

        return $nextId;
    }

    /**
     * @return array<string, int>
     */
    public function summaryCounts(): array
    {
        $all = $this->all();
        $counts = [
            'total' => count($all),
            'pending' => 0,
            'confirmed' => 0,
            'completed' => 0,
            'cancelled' => 0,
        ];

        foreach ($all as $booking) {
            $status = (string) ($booking['status'] ?? '');
            if (isset($counts[$status])) {
                $counts[$status]++;
            }
        }

        return $counts;
    }

    private function generateBookingCode(): string
    {
        return 'TX-' . random_int(100000, 999999);
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    private function sampleBookings(): array
    {
        if (!isset($_SESSION['_sample_bookings']) || !is_array($_SESSION['_sample_bookings'])) {
            $_SESSION['_sample_bookings'] = [
                [
                    'id' => 1,
                    'booking_code' => 'TX-1001',
                    'passenger_name' => 'Nimal Perera',
                    'passenger_phone' => '+94 77 123 4567',
                    'pickup_location' => 'Arrival Terminal Gate 2',
                    'dropoff_location' => 'Colombo Fort Station',
                    'vehicle_type' => 'sedan',
                    'pickup_time' => '2026-12-10 15:30:00',
                    'fare_estimate' => 4800.00,
                    'status' => 'confirmed',
                    'notes' => 'Flight UL-226, 2 suitcases',
                    'created_at' => '2026-12-10 12:00:00',
                    'updated_at' => '2026-12-10 12:05:00',
                ],
                [
                    'id' => 2,
                    'booking_code' => 'TX-1002',
                    'passenger_name' => 'Amaya Fernando',
                    'passenger_phone' => '+94 71 987 6543',
                    'pickup_location' => 'Departure Curbside Zone A',
                    'dropoff_location' => 'Negombo Beach Hotel',
                    'vehicle_type' => 'van',
                    'pickup_time' => '2026-12-10 16:45:00',
                    'fare_estimate' => 3200.00,
                    'status' => 'pending',
                    'notes' => 'Family of 5 with stroller',
                    'created_at' => '2026-12-10 12:20:00',
                    'updated_at' => '2026-12-10 12:20:00',
                ],
                [
                    'id' => 3,
                    'booking_code' => 'TX-1003',
                    'passenger_name' => 'Kasun Silva',
                    'passenger_phone' => '+94 76 555 0199',
                    'pickup_location' => 'VIP Lounge Exit',
                    'dropoff_location' => 'Galle Face Hotel, Colombo',
                    'vehicle_type' => 'suv',
                    'pickup_time' => '2026-12-10 13:15:00',
                    'fare_estimate' => 6500.00,
                    'status' => 'completed',
                    'notes' => 'Corporate voucher #AASL-88',
                    'created_at' => '2026-12-10 10:10:00',
                    'updated_at' => '2026-12-10 13:55:00',
                ],
            ];
        }

        return $_SESSION['_sample_bookings'];
    }
}
