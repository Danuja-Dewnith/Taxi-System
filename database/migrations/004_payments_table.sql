-- Migration 004: Create `payments` table for PayHere vehicle licence payments (rolling 1-month cycles).

USE `taxi`;

CREATE TABLE IF NOT EXISTS `payments` (
    `payment_id`          INT           NOT NULL AUTO_INCREMENT,
    `reference`           VARCHAR(40)   NOT NULL,
    `account_role`        VARCHAR(20)   NOT NULL DEFAULT 'driver',
    `driver_id`           INT           DEFAULT NULL,
    `owner_id`            INT           DEFAULT NULL,
    `vehicle_id`          INT           DEFAULT NULL,
    `payer_nic`           VARCHAR(20)   NOT NULL,
    `payer_name`          VARCHAR(150)  NOT NULL,
    `vehicle_no`          VARCHAR(50)   DEFAULT NULL,
    `valid_from`          DATE          NOT NULL,
    `valid_until`         DATE          NOT NULL,
    `amount`              DECIMAL(10,2) NOT NULL,
    `currency`            VARCHAR(10)   NOT NULL DEFAULT 'LKR',
    `status`              ENUM('pending','success','failed','cancelled','chargedback') NOT NULL DEFAULT 'pending',
    `payhere_payment_id`  VARCHAR(100)  DEFAULT NULL,
    `payhere_status_code` VARCHAR(20)   DEFAULT NULL,
    `payment_method`      VARCHAR(50)   DEFAULT NULL,
    `paid_at`             DATETIME      DEFAULT NULL,
    `created_at`          DATETIME      NOT NULL DEFAULT CURRENT_TIMESTAMP,
    `updated_at`          DATETIME      NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (`payment_id`),
    UNIQUE KEY `uq_payments_ref` (`reference`),
    KEY `idx_payments_nic_status` (`payer_nic`, `status`),
    KEY `idx_payments_vehicle` (`vehicle_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
