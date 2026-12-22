-- ============================================================
-- Migration 012: Add `monthly_fee` to `owner`
-- Stores each owner's monthly vehicle revenue licence fee (LKR),
-- managed fleet-wide by System Admin (`ADMIN`) and ASA Supervisor (`ASA_SUP`).
-- Safe to run multiple times on MySQL 8.0+ / 9.x.
-- ============================================================

USE `taxi_f`;

SET @col_exists := (
    SELECT COUNT(*)
    FROM information_schema.COLUMNS
    WHERE TABLE_SCHEMA = DATABASE()
      AND TABLE_NAME = 'owner'
      AND COLUMN_NAME = 'monthly_fee'
);
SET @sql := IF(
    @col_exists = 0,
    'ALTER TABLE `owner` ADD COLUMN `monthly_fee` DECIMAL(10,2) DEFAULT NULL AFTER `contact2`',
    'SELECT ''monthly_fee already exists'' AS status'
);
PREPARE stmt FROM @sql;
EXECUTE stmt;
DEALLOCATE PREPARE stmt;
