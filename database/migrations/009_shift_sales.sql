-- ============================================================
-- Migration 009: Shift Sales (Sale End), Manual Sales & Approvals
-- Tables: shift_type, shift_sale, shift_operator
-- Also seeds default shift types (A, B, C, D) and a `sync01` (`SYNC`) staff account.
-- Safe to run multiple times on MySQL 8.0+ / 9.x.
-- ============================================================

USE `taxi_f`;

CREATE TABLE IF NOT EXISTS `shift_type` (
    `shift_type_id`  INT          NOT NULL AUTO_INCREMENT,
    `code`           VARCHAR(10)  NOT NULL,
    `name`           VARCHAR(100) NOT NULL,
    `duration_hours` TINYINT      NOT NULL,
    `start_time`     TIME         NOT NULL,
    `end_time`       TIME         NOT NULL,
    `is_active`      TINYINT(1)   NOT NULL DEFAULT 1,
    `created_at`     DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
    `updated_at`     DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (`shift_type_id`),
    UNIQUE KEY `uq_shift_type_code` (`code`),
    CONSTRAINT `chk_shift_hours` CHECK (`duration_hours` IN (8, 12, 24))
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `shift_sale` (
    `shift_sale_id`     BIGINT        NOT NULL AUTO_INCREMENT,
    `shift_type_id`     INT           NOT NULL,
    `sale_type`         ENUM('SYSTEM','MANUAL') NOT NULL DEFAULT 'SYSTEM',
    `shift_date`        DATE          NOT NULL,
    `started_at`        DATETIME      NOT NULL,
    `ended_at`          DATETIME      DEFAULT NULL,
    `opening_bill_no`   INT           DEFAULT NULL,
    `closing_bill_no`   INT           DEFAULT NULL,
    `manual_book_no`    VARCHAR(30)   DEFAULT NULL,
    `manual_opening_no` VARCHAR(30)   DEFAULT NULL,
    `manual_closing_no` VARCHAR(30)   DEFAULT NULL,
    `downtime_from`     DATETIME      DEFAULT NULL,
    `downtime_to`       DATETIME      DEFAULT NULL,
    `manual_reason`     VARCHAR(255)  DEFAULT NULL,
    `bill_count`        INT           NOT NULL DEFAULT 0,
    `cancelled_count`   INT           NOT NULL DEFAULT 0,
    `cash_total`        DECIMAL(14,2) NOT NULL DEFAULT 0.00,
    `card_total`        DECIMAL(14,2) NOT NULL DEFAULT 0.00,
    `voucher_total`     DECIMAL(14,2) NOT NULL DEFAULT 0.00,
    `total_sales`       DECIMAL(14,2) NOT NULL DEFAULT 0.00,
    `status`            ENUM('open','closed','sup_approved','manager_approved','synced') NOT NULL DEFAULT 'open',
    `closed_by`         INT           DEFAULT NULL,
    `entered_by`        INT           DEFAULT NULL,
    `entered_at`        DATETIME      DEFAULT NULL,
    `sup_approved_by`   INT           DEFAULT NULL,
    `sup_approved_at`   DATETIME      DEFAULT NULL,
    `mgr_approved_by`   INT           DEFAULT NULL,
    `mgr_approved_at`   DATETIME      DEFAULT NULL,
    `synced_by`         INT           DEFAULT NULL,
    `synced_at`         DATETIME      DEFAULT NULL,
    `remark`            TEXT          DEFAULT NULL,
    -- Only one SYSTEM shift can be open at any time
    `open_flag`         TINYINT GENERATED ALWAYS AS (IF(`status` = 'open' AND `sale_type` = 'SYSTEM', 1, NULL)) STORED,
    `created_at`        DATETIME      NOT NULL DEFAULT CURRENT_TIMESTAMP,
    `updated_at`        DATETIME      NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (`shift_sale_id`),
    UNIQUE KEY `uq_one_open_shift` (`open_flag`),
    KEY `idx_shift_sale_date` (`shift_date`),
    KEY `idx_shift_sale_status` (`status`),
    KEY `idx_shift_sale_type_status` (`sale_type`, `status`),
    CONSTRAINT `fk_shift_sale_type`   FOREIGN KEY (`shift_type_id`)   REFERENCES `shift_type` (`shift_type_id`) ON UPDATE CASCADE ON DELETE RESTRICT,
    CONSTRAINT `fk_shift_sale_open`   FOREIGN KEY (`opening_bill_no`) REFERENCES `billdetail` (`refNo`) ON UPDATE RESTRICT ON DELETE RESTRICT,
    CONSTRAINT `fk_shift_sale_close`  FOREIGN KEY (`closing_bill_no`) REFERENCES `billdetail` (`refNo`) ON UPDATE RESTRICT ON DELETE RESTRICT,
    CONSTRAINT `fk_shift_sale_closer` FOREIGN KEY (`closed_by`)       REFERENCES `admin_user_account` (`user_id`) ON UPDATE CASCADE ON DELETE RESTRICT,
    CONSTRAINT `fk_shift_sale_entry`  FOREIGN KEY (`entered_by`)      REFERENCES `admin_user_account` (`user_id`) ON UPDATE CASCADE ON DELETE RESTRICT,
    CONSTRAINT `fk_shift_sale_sup`    FOREIGN KEY (`sup_approved_by`) REFERENCES `admin_user_account` (`user_id`) ON UPDATE CASCADE ON DELETE RESTRICT,
    CONSTRAINT `fk_shift_sale_mgr`    FOREIGN KEY (`mgr_approved_by`) REFERENCES `admin_user_account` (`user_id`) ON UPDATE CASCADE ON DELETE RESTRICT,
    CONSTRAINT `fk_shift_sale_sync`   FOREIGN KEY (`synced_by`)       REFERENCES `admin_user_account` (`user_id`) ON UPDATE CASCADE ON DELETE RESTRICT,
    CONSTRAINT `chk_sale_type_cols` CHECK (
        (`sale_type` = 'SYSTEM' AND `manual_opening_no` IS NULL AND `manual_closing_no` IS NULL)
     OR (`sale_type` = 'MANUAL' AND `opening_bill_no` IS NULL AND `closing_bill_no` IS NULL
         AND `manual_opening_no` IS NOT NULL AND `manual_closing_no` IS NOT NULL
         AND `manual_reason` IS NOT NULL)
    )
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `shift_operator` (
    `shift_sale_id` BIGINT   NOT NULL,
    `operator_id`   INT      NOT NULL,
    `joined_at`     DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    `left_at`       DATETIME DEFAULT NULL,
    PRIMARY KEY (`shift_sale_id`, `operator_id`),
    KEY `idx_shift_operator_user` (`operator_id`),
    CONSTRAINT `fk_shift_op_sale` FOREIGN KEY (`shift_sale_id`) REFERENCES `shift_sale` (`shift_sale_id`) ON UPDATE CASCADE ON DELETE CASCADE,
    CONSTRAINT `fk_shift_op_user` FOREIGN KEY (`operator_id`)   REFERENCES `admin_user_account` (`user_id`) ON UPDATE CASCADE ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

INSERT IGNORE INTO `shift_type` (`code`, `name`, `duration_hours`, `start_time`, `end_time`) VALUES
    ('A', 'Morning',   8,  '06:00:00', '14:00:00'),
    ('B', 'Afternoon', 8,  '14:00:00', '22:00:00'),
    ('C', 'Night',     8,  '22:00:00', '06:00:00'),
    ('D', 'Full Day',  24, '06:00:00', '06:00:00');

-- Seed Sync officer login: sync01 / sync123 (auto-upgraded to salted SHA-512 on first login)
INSERT IGNORE INTO `admin_user_account` (
    `name`, `username`, `password`, `access_level`, `is_active`, `must_change_credentials`, `last_login`
) VALUES (
    'ERP Sync Officer',
    'sync01',
    'pbkdf2_sha256$100000$6d5968f3d04356de3b34a0ea873925eb$e1cc519e93e6cec2b2f8a76e4ab8126b100e0c3cc5116eabfe5c7888b19856b8',
    'SYNC',
    1,
    0,
    NULL
);
