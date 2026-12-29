-- ============================================================
-- Migration 017: Remove voucher_total column from shift_sale
-- ============================================================

USE `taxi_f`;

ALTER TABLE `shift_sale`
    DROP COLUMN `voucher_total`;
