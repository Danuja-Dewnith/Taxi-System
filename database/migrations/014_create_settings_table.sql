-- ============================================================
-- Migration 014: Create `settings` table (`id`, `parameter`, `value`)
-- Stores configurable PAX billing rates and limits previously
-- hardcoded in `App\Services\BillPricing`.
-- Safe to run multiple times on MySQL 8.0+ / 9.x / MariaDB.
-- ============================================================

USE `taxi_f`;

CREATE TABLE IF NOT EXISTS `settings` (
    `id`        INT          NOT NULL AUTO_INCREMENT,
    `parameter` VARCHAR(100) NOT NULL,
    `value`     VARCHAR(255) NOT NULL,
    PRIMARY KEY (`id`),
    UNIQUE KEY `uq_settings_parameter` (`parameter`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

INSERT IGNORE INTO `settings` (`parameter`, `value`) VALUES
    ('extra_drop_rate', '300.00'),
    ('extra_km_rate',   '130.00'),
    ('f3_surcharge',    '1000.00'),
    ('max_passengers',  '8'),
    ('max_extra_drops', '20'),
    ('max_extra_km',    '500'),
    ('max_bags',        '20');
