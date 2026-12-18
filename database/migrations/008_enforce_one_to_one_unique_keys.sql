-- ============================================================
-- Migration 008: Enforce 1:1 owner/driver/vehicle/turn uniqueness
-- at the database level so concurrent registrations cannot race.
-- Safe to run multiple times on MySQL 8.0+ / 9.x.
-- ============================================================

USE `taxi_f`;

-- 1. driver.owner_id (one owner -> one driver)
SET @idx := (
    SELECT COUNT(*) FROM information_schema.STATISTICS
    WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'driver' AND INDEX_NAME = 'uq_driver_owner'
);
SET @sql := IF(@idx = 0, 'ALTER TABLE `driver` ADD UNIQUE KEY `uq_driver_owner` (`owner_id`)', 'SELECT 1');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

-- 2. vehicle.owner_id (one owner -> one vehicle)
SET @idx := (
    SELECT COUNT(*) FROM information_schema.STATISTICS
    WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'vehicle' AND INDEX_NAME = 'uq_vehicle_owner'
);
SET @sql := IF(@idx = 0, 'ALTER TABLE `vehicle` ADD UNIQUE KEY `uq_vehicle_owner` (`owner_id`)', 'SELECT 1');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

-- 3. vehicle.driver_id (one driver -> one vehicle)
SET @idx := (
    SELECT COUNT(*) FROM information_schema.STATISTICS
    WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'vehicle' AND INDEX_NAME = 'uq_vehicle_driver'
);
SET @sql := IF(@idx = 0, 'ALTER TABLE `vehicle` ADD UNIQUE KEY `uq_vehicle_driver` (`driver_id`)', 'SELECT 1');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

-- 4. vehicle.turn_id (one turn -> one vehicle; multiple NULLs remain allowed)
SET @idx := (
    SELECT COUNT(*) FROM information_schema.STATISTICS
    WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'vehicle' AND INDEX_NAME = 'uq_vehicle_turn'
);
SET @sql := IF(@idx = 0, 'ALTER TABLE `vehicle` ADD UNIQUE KEY `uq_vehicle_turn` (`turn_id`)', 'SELECT 1');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;
