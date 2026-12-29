-- ============================================================
-- Migration 015: Remove `f3_surcharge` from `settings`
-- Vehicle type / capacity (`F0`–`F3`) no longer adds any extra surcharge.
-- Safe to run multiple times on MySQL 8.0+ / 9.x / MariaDB.
-- ============================================================

USE `taxi_f`;

DELETE FROM `settings` WHERE `parameter` = 'f3_surcharge';
