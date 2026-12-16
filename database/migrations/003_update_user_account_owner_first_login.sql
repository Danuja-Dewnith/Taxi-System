-- Migration 003: Link `user_account` to `owner` for Owner Portal login & first-login credential setup.
-- Run against the `taxi` database after Migration 002.

USE `taxi`;

ALTER TABLE `user_account`
    ADD COLUMN `owner_id` INT NULL UNIQUE AFTER `driver_id`,
    ADD CONSTRAINT `fk_user_account_owner`
        FOREIGN KEY (`owner_id`)
        REFERENCES `owner`(`owner_id`)
        ON UPDATE CASCADE
        ON DELETE SET NULL;
