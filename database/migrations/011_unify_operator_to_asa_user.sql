-- ============================================================
-- Migration 011: Consolidate legacy `OPERATOR` role into `ASA_USER`
-- Counter operators share the single `ASA_USER` access_level.
-- Safe to run multiple times on MySQL 8.0+ / 9.x.
-- ============================================================

USE `taxi_f`;

UPDATE `admin_user_account`
SET `access_level` = 'ASA_USER'
WHERE UPPER(TRIM(`access_level`)) = 'OPERATOR';
