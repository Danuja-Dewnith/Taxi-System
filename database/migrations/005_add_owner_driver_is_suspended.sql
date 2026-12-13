-- Migration 005: Add `is_suspended` to `owner` and `driver` so Activate/Deactivate and Suspend/Unsuspend are separate states across Owner, Driver, and Vehicle.

USE `taxi`;

ALTER TABLE `owner`
    ADD COLUMN `is_suspended` TINYINT(1) NOT NULL DEFAULT 0 AFTER `is_active`;

ALTER TABLE `driver`
    ADD COLUMN `is_suspended` TINYINT(1) NOT NULL DEFAULT 0 AFTER `is_active`;
