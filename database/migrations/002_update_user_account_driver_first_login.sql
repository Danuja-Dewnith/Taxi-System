-- Migration 002: Link `user_account` to `driver` and track mandatory first-login credential setup.
-- Run against the `taxi` database after renewing `driver` and `user_account`.

USE `taxi`;

ALTER TABLE `user_account`
    ADD COLUMN `driver_id` INT NULL UNIQUE AFTER `access_level`,
    ADD COLUMN `must_change_credentials` TINYINT(1) NOT NULL DEFAULT 0 AFTER `is_active`,
    ADD CONSTRAINT `fk_user_account_driver`
        FOREIGN KEY (`driver_id`)
        REFERENCES `driver`(`driver_id`)
        ON UPDATE CASCADE
        ON DELETE SET NULL;
