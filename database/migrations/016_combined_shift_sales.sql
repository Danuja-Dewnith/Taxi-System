-- ============================================================
-- Migration 016: Combined (System + Manual) Shift Sales
-- Allows a single shift closed via Sale End to store BOTH system
-- bills and manual downtime book totals on the same `shift_sale` row.
-- Existing records are NOT modified.
-- ============================================================

USE `taxi_f`;

ALTER TABLE `shift_sale`
    DROP CHECK `chk_sale_type_cols`;

ALTER TABLE `shift_sale`
    MODIFY COLUMN `sale_type` ENUM('SYSTEM','MANUAL','COMBINED') NOT NULL DEFAULT 'SYSTEM',
    ADD COLUMN `manual_bill_count`      INT           NOT NULL DEFAULT 0    AFTER `manual_reason`,
    ADD COLUMN `manual_cancelled_count` INT           NOT NULL DEFAULT 0    AFTER `manual_bill_count`,
    ADD COLUMN `manual_cash_total`      DECIMAL(14,2) NOT NULL DEFAULT 0.00 AFTER `manual_cancelled_count`,
    ADD COLUMN `manual_card_total`      DECIMAL(14,2) NOT NULL DEFAULT 0.00 AFTER `manual_cash_total`,
    ADD COLUMN `manual_total_sales`     DECIMAL(14,2) NOT NULL DEFAULT 0.00 AFTER `manual_card_total`,
    ADD CONSTRAINT `chk_sale_type_cols` CHECK (
        (`sale_type` = 'SYSTEM' AND `manual_opening_no` IS NULL AND `manual_closing_no` IS NULL)
     OR (`sale_type` = 'MANUAL' AND `opening_bill_no` IS NULL AND `closing_bill_no` IS NULL
         AND `manual_opening_no` IS NOT NULL AND `manual_closing_no` IS NOT NULL
         AND `manual_reason` IS NOT NULL)
     OR (`sale_type` = 'COMBINED'
         AND `manual_opening_no` IS NOT NULL AND `manual_closing_no` IS NOT NULL
         AND `manual_reason` IS NOT NULL)
    );
