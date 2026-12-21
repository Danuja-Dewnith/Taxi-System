-- ============================================================
-- Migration 010: Add `service_no` to `admin_user_account`
-- Supports operator provisioning with Service Number as initial
-- username & password, mandatory first-login setup, and admin
-- password reset back to Service Number.
-- Safe to run on MySQL 8.0+ / 9.x.
-- ============================================================

USE `taxi_f`;

SET @col_exists := (
    SELECT COUNT(*)
    FROM information_schema.COLUMNS
    WHERE TABLE_SCHEMA = DATABASE()
      AND TABLE_NAME = 'admin_user_account'
      AND COLUMN_NAME = 'service_no'
);
SET @sql := IF(
    @col_exists = 0,
    'ALTER TABLE `admin_user_account` ADD COLUMN `service_no` VARCHAR(50) DEFAULT NULL AFTER `user_id`, ADD UNIQUE KEY `uq_admin_account_service_no` (`service_no`)',
    'SELECT ''service_no already exists'' AS status'
);
PREPARE stmt FROM @sql;
EXECUTE stmt;
DEALLOCATE PREPARE stmt;
