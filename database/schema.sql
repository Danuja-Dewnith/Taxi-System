-- Example starter schema for the Taxi System database (MySQL / MariaDB)
CREATE DATABASE IF NOT EXISTS `taxi_system`
    CHARACTER SET utf8mb4
    COLLATE utf8mb4_unicode_ci;

USE `taxi_system`;

CREATE TABLE IF NOT EXISTS `bookings` (
    `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
    `booking_code` VARCHAR(20) NOT NULL,
    `passenger_name` VARCHAR(120) NOT NULL,
    `passenger_phone` VARCHAR(30) NOT NULL,
    `pickup_location` VARCHAR(255) NOT NULL,
    `dropoff_location` VARCHAR(255) NOT NULL,
    `vehicle_type` ENUM('sedan', 'van', 'suv', 'mini') NOT NULL DEFAULT 'sedan',
    `pickup_time` DATETIME NOT NULL,
    `fare_estimate` DECIMAL(10, 2) NOT NULL DEFAULT 0.00,
    `status` ENUM('pending', 'confirmed', 'completed', 'cancelled') NOT NULL DEFAULT 'pending',
    `notes` TEXT NULL,
    `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    `updated_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    UNIQUE KEY `uq_bookings_code` (`booking_code`),
    KEY `idx_bookings_status` (`status`),
    KEY `idx_bookings_pickup_time` (`pickup_time`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

INSERT IGNORE INTO `bookings`
    (`booking_code`, `passenger_name`, `passenger_phone`, `pickup_location`, `dropoff_location`, `vehicle_type`, `pickup_time`, `fare_estimate`, `status`, `notes`)
VALUES
    ('TX-1001', 'Nimal Perera', '+94 77 123 4567', 'Arrival Terminal Gate 2', 'Colombo Fort Station', 'sedan', '2026-12-10 15:30:00', 4800.00, 'confirmed', 'Flight UL-226, 2 suitcases'),
    ('TX-1002', 'Amaya Fernando', '+94 71 987 6543', 'Departure Curbside Zone A', 'Negombo Beach Hotel', 'van', '2026-12-10 16:45:00', 3200.00, 'pending', 'Family of 5 with stroller'),
    ('TX-1003', 'Kasun Silva', '+94 76 555 0199', 'VIP Lounge Exit', 'Galle Face Hotel, Colombo', 'suv', '2026-12-10 13:15:00', 6500.00, 'completed', 'Corporate voucher #AASL-88');
