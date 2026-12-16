-- Migration 006: Create `vehicle_type` master table (Car, Wagon, Van) with capacity rules
-- and update `vehicle` to reference `vehicle_type.vehicle_type_id` via foreign key.
--
-- Capacity mapping:
--   F0 - Car / Wagon
--   F1 - Van / Wagon
--   F2 - Van
--   F3 - Van
--
-- Run once in MySQL Workbench or CLI against the `taxi` database.

USE `taxi`;

-- 1. Create `vehicle_type` master table
CREATE TABLE IF NOT EXISTS `vehicle_type` (
    `vehicle_type_id`    INT          NOT NULL AUTO_INCREMENT,
    `type_name`          VARCHAR(50)  NOT NULL,
    `allowed_capacities` VARCHAR(50)  NOT NULL DEFAULT 'F0,F1,F2,F3',
    `is_active`          TINYINT(1)   NOT NULL DEFAULT 1,
    `created_at`         DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
    `updated_at`         DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (`vehicle_type_id`),
    UNIQUE KEY `uq_vehicle_type_name` (`type_name`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 2. Seed master vehicle types (only Car, Wagon, Van)
INSERT INTO `vehicle_type` (`type_name`, `allowed_capacities`, `is_active`) VALUES
    ('Car',   'F0',       1),
    ('Wagon', 'F0,F1',    1),
    ('Van',   'F1,F2,F3', 1)
ON DUPLICATE KEY UPDATE
    `allowed_capacities` = VALUES(`allowed_capacities`),
    `is_active`          = VALUES(`is_active`);

-- 3. Add nullable `vehicle_type_id` column to `vehicle` for safe backfill
ALTER TABLE `vehicle`
    ADD COLUMN `vehicle_type_id` INT DEFAULT NULL AFTER `capacity`;

-- 4. Backfill `vehicle.vehicle_type_id` from legacy `vehicle.vehicle_type` text
-- 4a. Exact match (Car, Wagon, Van)
UPDATE `vehicle` AS v
INNER JOIN `vehicle_type` AS vt
    ON LOWER(TRIM(v.`vehicle_type`)) = LOWER(vt.`type_name`)
SET v.`vehicle_type_id` = vt.`vehicle_type_id`
WHERE v.`vehicle_id` > 0
  AND v.`vehicle_type_id` IS NULL;

-- 4b. Map legacy van/bus labels to Van
UPDATE `vehicle` AS v
INNER JOIN `vehicle_type` AS vt
    ON vt.`type_name` = 'Van'
SET v.`vehicle_type_id` = vt.`vehicle_type_id`
WHERE v.`vehicle_id` > 0
  AND v.`vehicle_type_id` IS NULL
  AND LOWER(TRIM(v.`vehicle_type`)) IN ('mini bus', 'minibus', 'van');

-- 4c. Map legacy wagon/SUV labels to Wagon
UPDATE `vehicle` AS v
INNER JOIN `vehicle_type` AS vt
    ON vt.`type_name` = 'Wagon'
SET v.`vehicle_type_id` = vt.`vehicle_type_id`
WHERE v.`vehicle_id` > 0
  AND v.`vehicle_type_id` IS NULL
  AND LOWER(TRIM(v.`vehicle_type`)) IN ('suv', 'station wagon', 'wagon');

-- 4d. Map all remaining legacy labels (e.g. Sedan, Mini) to Car
UPDATE `vehicle` AS v
INNER JOIN `vehicle_type` AS vt
    ON vt.`type_name` = 'Car'
SET v.`vehicle_type_id` = vt.`vehicle_type_id`
WHERE v.`vehicle_id` > 0
  AND v.`vehicle_type_id` IS NULL;

-- 5. Enforce NOT NULL + Foreign Key and drop legacy free-text `vehicle_type` column
ALTER TABLE `vehicle`
    MODIFY COLUMN `vehicle_type_id` INT NOT NULL,
    ADD KEY `idx_vehicle_type` (`vehicle_type_id`),
    ADD CONSTRAINT `fk_vehicle_type`
        FOREIGN KEY (`vehicle_type_id`)
        REFERENCES `vehicle_type` (`vehicle_type_id`)
        ON UPDATE CASCADE
        ON DELETE RESTRICT,
    DROP COLUMN `vehicle_type`;
