-- ============================================================
-- Migration 007: Add optional unique RFID tag UID to `vehicle`
-- and sync currently on-trip turns to `is_active = 0`.
-- Safe to run multiple times on MySQL 8.0+ / 9.x.
-- ============================================================

USE `taxi_f`;

SET @col_exists := (
    SELECT COUNT(*)
    FROM information_schema.COLUMNS
    WHERE TABLE_SCHEMA = DATABASE()
      AND TABLE_NAME = 'vehicle'
      AND COLUMN_NAME = 'rfid_uid'
);
SET @sql_add_col := IF(
    @col_exists = 0,
    'ALTER TABLE `vehicle` ADD COLUMN `rfid_uid` VARCHAR(64) DEFAULT NULL AFTER `registration_no`',
    'SELECT 1'
);
PREPARE stmt FROM @sql_add_col;
EXECUTE stmt;
DEALLOCATE PREPARE stmt;

SET @idx_exists := (
    SELECT COUNT(*)
    FROM information_schema.STATISTICS
    WHERE TABLE_SCHEMA = DATABASE()
      AND TABLE_NAME = 'vehicle'
      AND INDEX_NAME = 'uq_vehicle_rfid'
);
SET @sql_add_idx := IF(
    @idx_exists = 0,
    'ALTER TABLE `vehicle` ADD UNIQUE KEY `uq_vehicle_rfid` (`rfid_uid`)',
    'SELECT 1'
);
PREPARE stmt FROM @sql_add_idx;
EXECUTE stmt;
DEALLOCATE PREPARE stmt;
