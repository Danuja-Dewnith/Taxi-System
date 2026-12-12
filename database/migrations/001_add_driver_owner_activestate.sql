-- Optional migration for MySQL Workbench (`taxi` database):
-- Adds `activestate` (1 = Active, 0 = Inactive) to `Driver` and `Owner` tables
-- so Activate / Deactivate actions persist directly on Drivers & Owners.
-- Run once in MySQL Workbench (File -> Open SQL Script -> Execute).

USE `taxi`;

ALTER TABLE `Driver`
    ADD COLUMN `activestate` TINYINT(1) NOT NULL DEFAULT 1;

ALTER TABLE `Owner`
    ADD COLUMN `activestate` TINYINT(1) NOT NULL DEFAULT 1;
