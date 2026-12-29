-- ============================================================
-- Migration 018: Store System Shift Sale Totals Separately
-- Adds explicit `system_*` breakdown columns to `shift_sale`
-- alongside `manual_*` and combined grand total columns.
-- Existing records are NOT modified.
-- ============================================================

USE `taxi_f`;

ALTER TABLE `shift_sale`
    ADD COLUMN `system_bill_count`      INT           NOT NULL DEFAULT 0    AFTER `closing_bill_no`,
    ADD COLUMN `system_cancelled_count` INT           NOT NULL DEFAULT 0    AFTER `system_bill_count`,
    ADD COLUMN `system_cash_total`      DECIMAL(14,2) NOT NULL DEFAULT 0.00 AFTER `system_cancelled_count`,
    ADD COLUMN `system_card_total`      DECIMAL(14,2) NOT NULL DEFAULT 0.00 AFTER `system_cash_total`,
    ADD COLUMN `system_total_sales`     DECIMAL(14,2) NOT NULL DEFAULT 0.00 AFTER `system_card_total`;
