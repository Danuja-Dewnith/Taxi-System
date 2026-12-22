-- ============================================================
-- Migration 013: Widen existing NIC columns (NO new columns added)
-- so each existing `nic_number` / `payer_nic` column can hold the
-- packed HMAC-SHA-512 value: `<masked>$<128-char-hmac-sha512>`
-- (e.g. `********4512$a94f3c...`, max ~149 chars).
--
-- Safe to run multiple times on MySQL 8.0+ / 9.x / MariaDB.
-- After running this SQL migration, run:
--     php scripts/migrate-nics.php
-- to convert existing plaintext NIC rows into HMAC-SHA-512 form.
-- ============================================================

USE `taxi_f`;

ALTER TABLE `owner`     MODIFY COLUMN `nic_number` VARCHAR(160) NOT NULL;
ALTER TABLE `driver`    MODIFY COLUMN `nic_number` VARCHAR(160) NOT NULL;
ALTER TABLE `payments`  MODIFY COLUMN `payer_nic`  VARCHAR(160) NOT NULL;
ALTER TABLE `passenger` MODIFY COLUMN `nic_number` VARCHAR(160) DEFAULT NULL;
