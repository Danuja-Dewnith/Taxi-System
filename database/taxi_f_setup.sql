-- ============================================================
-- TAXI MANAGEMENT DATABASE (`taxi_f`) — Full Setup & Seed Script
-- MySQL 8.0+
-- ============================================================
-- IMPORTANT:
-- This is a CREATE/RESET script. It DROPS the tables listed below.
-- Back up your existing database before running this script.
--
-- Auth Architecture:
--   - `admin_user_account` : Admin & Operator staff credentials
--   - `user_account`       : Driver & Owner portal credentials
--
-- Seeded Login Accounts (salted SHA-512 `$6$rounds=100000` hashes, a unique random salt per account; `sync01` uses PBKDF2 and auto-upgrades on login):
--   /admin/login  (Operator portal): operator   / oper123   (access_level: ASA_USER)
--   /admin/login  (Operator portal): asa001     / oper123   (access_level: ASA_USER)
--   /admin/login  (Admin portal)   : Admin      / Admin123  (access_level: ADMIN)
--   /admin/login  (Admin portal)   : asa_sup01  / admin123  (access_level: ASA_SUP)
--   /admin/login  (Duty Manager)   : manager01  / admin123  (access_level: DUTY_MANAGER -> /duty/approvals)
--   /admin/login  (ERP Sync)       : sync01     / sync123   (access_level: SYNC)
--   /driver/login (Active driver)  : kamal      / driver123 (or NIC 199421801452)
--   /driver/login (Active driver)  : nimal      / driver123 (or NIC 881234567V)
--   /driver/login (First-login)    : DRV-00003  / 199012345678 (or NIC 199012345678 -> /driver/first-login)
--   /driver/login (Suspended)      : dinesh     / driver123 (or NIC 198734509876; blocked: suspended vehicle)
--   /owner/login  (Active owner)   : sunil      / owner123  (or NIC 197512304512)
--   /owner/login  (Active owner)   : rohan      / owner123  (or NIC 782345671V)
--   /owner/login  (First-login)    : OWN-00003  / 198109803344 (or NIC 198109803344 -> /owner/first-login)
--   /owner/login  (Suspended veh.) : mahesh     / owner123  (or NIC 801456789V; vehicle WP PH-5540)
--   /pay          (No login needed): NIC + vehicle plate (e.g. 199421801452 + WP CAB-4821)
--
-- Post-import steps:
--   1. Set `NIC_HASH_KEY` (64 random hex chars) in `.env` and run `php scripts/migrate-nics.php`.
--   2. Configure each owner's `monthly_fee` via `/admin/monthly-fee` before testing `/pay` or `/operator/manual-payment`.
--   3. Verify setup with `php scripts/test-db.php`.
-- ============================================================

CREATE DATABASE IF NOT EXISTS `taxi_f`
    CHARACTER SET utf8mb4
    COLLATE utf8mb4_unicode_ci;

USE `taxi_f`;

-- ============================================================
-- 1. DROP EXISTING TABLES
-- Child tables are dropped before their parent tables.
-- ============================================================

SET FOREIGN_KEY_CHECKS = 0;

DROP TABLE IF EXISTS `settings`;
DROP TABLE IF EXISTS `user_activity_log`;
DROP TABLE IF EXISTS `shift_operator`;
DROP TABLE IF EXISTS `shift_sale`;
DROP TABLE IF EXISTS `shift_type`;
DROP TABLE IF EXISTS `taxicomplaint_table`;
DROP TABLE IF EXISTS `monthlyincome`;
DROP TABLE IF EXISTS `month_income`;
DROP TABLE IF EXISTS `cancelbill`;
DROP TABLE IF EXISTS `passenger`;
DROP TABLE IF EXISTS `billdetail`;
DROP TABLE IF EXISTS `destination`;
DROP TABLE IF EXISTS `activation_log`;
DROP TABLE IF EXISTS `payments`;
DROP TABLE IF EXISTS `vehicle_run_cycle`;
DROP TABLE IF EXISTS `admin_user_account`;
DROP TABLE IF EXISTS `driver_user_account`;
DROP TABLE IF EXISTS `user_account`;
DROP TABLE IF EXISTS `vehicle`;
DROP TABLE IF EXISTS `turn`;
DROP TABLE IF EXISTS `vehicle_type`;
DROP TABLE IF EXISTS `driver`;
DROP TABLE IF EXISTS `owner`;

SET FOREIGN_KEY_CHECKS = 1;

-- ============================================================
-- 2. OWNER
-- ============================================================

CREATE TABLE `owner` (
    `owner_id`   INT                                 NOT NULL AUTO_INCREMENT,
    `name`       VARCHAR(150)                        NOT NULL,
    `nic_number` VARCHAR(160)                        NOT NULL,
    `address`    VARCHAR(255)                        NOT NULL,
    `contact`    VARCHAR(20)                         NOT NULL,
    `contact2`    VARCHAR(20)                         DEFAULT NULL,
    `monthly_fee` DECIMAL(10,2)                       DEFAULT NULL,
    `status`      ENUM('active','inactive','suspended') NOT NULL DEFAULT 'active',
    `remark`     TEXT                                DEFAULT NULL,
    `created_at` DATETIME                            NOT NULL DEFAULT CURRENT_TIMESTAMP,
    `updated_at` DATETIME                            NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (`owner_id`),
    UNIQUE KEY `uq_owner_nic` (`nic_number`),
    KEY `idx_owner_status` (`status`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ============================================================
-- 3. DRIVER
-- Each driver is associated with one owner.
-- ============================================================

CREATE TABLE `driver` (
    `driver_id`  INT                                 NOT NULL AUTO_INCREMENT,
    `owner_id`   INT                                 NOT NULL,
    `name`       VARCHAR(150)                        NOT NULL,
    `nic_number` VARCHAR(160)                        NOT NULL,
    `address`    VARCHAR(255)                        NOT NULL,
    `contact`    VARCHAR(20)                         NOT NULL,
    `contact2`   VARCHAR(20)                         DEFAULT NULL,
    `status`     ENUM('active','inactive','suspended') NOT NULL DEFAULT 'active',
    `remark`     TEXT                                DEFAULT NULL,
    `created_at` DATETIME                            NOT NULL DEFAULT CURRENT_TIMESTAMP,
    `updated_at` DATETIME                            NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (`driver_id`),
    UNIQUE KEY `uq_driver_nic` (`nic_number`),
    UNIQUE KEY `uq_driver_owner` (`owner_id`),
    UNIQUE KEY `uq_driver_id_owner` (`driver_id`, `owner_id`),
    KEY `idx_driver_status` (`status`),
    CONSTRAINT `fk_driver_owner`
        FOREIGN KEY (`owner_id`) REFERENCES `owner` (`owner_id`)
        ON UPDATE CASCADE ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ============================================================
-- 4. VEHICLE TYPE
-- Option A normalized master table (one row per valid type + capacity):
--   Car (F0), Wagon (F0, F1), Van (F1, F2, F3).
-- ============================================================

CREATE TABLE `vehicle_type` (
    `vehicle_type_id` INT                       NOT NULL AUTO_INCREMENT,
    `type_name`       VARCHAR(50)               NOT NULL,
    `capacity`        ENUM('F0','F1','F2','F3') NOT NULL,
    `is_active`       TINYINT(1)                NOT NULL DEFAULT 1,
    `created_at`      DATETIME                  NOT NULL DEFAULT CURRENT_TIMESTAMP,
    `updated_at`      DATETIME                  NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (`vehicle_type_id`),
    UNIQUE KEY `uq_vehicle_type_capacity` (`type_name`, `capacity`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ============================================================
-- 5. TURN
-- Each turn is assigned to at most one vehicle.
-- ============================================================

CREATE TABLE `turn` (
    `turn_id`    INT          NOT NULL AUTO_INCREMENT,
    `turn_no`    VARCHAR(20)  NOT NULL,
    `turn_name`  VARCHAR(150) NOT NULL,
    `is_active`  TINYINT(1)   NOT NULL DEFAULT 1,
    `created_at` DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
    `updated_at` DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (`turn_id`),
    UNIQUE KEY `uq_turn_no` (`turn_no`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ============================================================
-- 6. VEHICLE
-- turn_id is optional; capacity is derived via vehicle_type_id -> vehicle_type.
-- SRC/VRC/src_count live in vehicle_run_cycle.
-- ============================================================

CREATE TABLE `vehicle` (
    `vehicle_id`        INT                                 NOT NULL AUTO_INCREMENT,
    `registration_no`   VARCHAR(50)                         NOT NULL,
    `rfid_uid`          VARCHAR(64)                         DEFAULT NULL,
    `actype`            VARCHAR(10)                         NOT NULL,
    `vehicle_type_id`   INT                                 NOT NULL,
    `owner_id`          INT                                 NOT NULL,
    `driver_id`         INT                                 NOT NULL,
    `turn_id`           INT                                 DEFAULT NULL,
    `status`            ENUM('active','inactive','suspended') NOT NULL DEFAULT 'active',
    `active_date`       DATE                                DEFAULT NULL,
    `expiry_date`       DATE                                DEFAULT NULL,
    `registration_date` DATE                                DEFAULT NULL,
    `area`              ENUM('R','D')                       DEFAULT NULL,
    `remark`            TEXT                                DEFAULT NULL,
    `created_at`        DATETIME                            NOT NULL DEFAULT CURRENT_TIMESTAMP,
    `updated_at`        DATETIME                            NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (`vehicle_id`),
    UNIQUE KEY `uq_vehicle_registration` (`registration_no`),
    UNIQUE KEY `uq_vehicle_rfid` (`rfid_uid`),
    UNIQUE KEY `uq_vehicle_owner` (`owner_id`),
    UNIQUE KEY `uq_vehicle_driver` (`driver_id`),
    UNIQUE KEY `uq_vehicle_turn` (`turn_id`),
    KEY `idx_vehicle_type` (`vehicle_type_id`),
    KEY `idx_vehicle_driver_owner` (`driver_id`, `owner_id`),
    KEY `idx_vehicle_status` (`status`),
    CONSTRAINT `fk_vehicle_type`
        FOREIGN KEY (`vehicle_type_id`) REFERENCES `vehicle_type` (`vehicle_type_id`)
        ON UPDATE CASCADE ON DELETE RESTRICT,
    CONSTRAINT `fk_vehicle_owner`
        FOREIGN KEY (`owner_id`) REFERENCES `owner` (`owner_id`)
        ON UPDATE CASCADE ON DELETE RESTRICT,
    CONSTRAINT `fk_vehicle_driver_owner`
        FOREIGN KEY (`driver_id`, `owner_id`) REFERENCES `driver` (`driver_id`, `owner_id`)
        ON UPDATE CASCADE ON DELETE RESTRICT,
    CONSTRAINT `fk_vehicle_turn`
        FOREIGN KEY (`turn_id`) REFERENCES `turn` (`turn_id`)
        ON UPDATE CASCADE ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ============================================================
-- 7. VEHICLE RUN CYCLE
-- ============================================================

CREATE TABLE `vehicle_run_cycle` (
    `run_cycle_id` BIGINT   NOT NULL AUTO_INCREMENT,
    `vehicle_id`   INT      NOT NULL,
    `src`          INT      DEFAULT NULL,
    `vrc`          INT      DEFAULT NULL,
    `src_count`    INT      DEFAULT NULL,
    `recorded_at`  DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (`run_cycle_id`),
    KEY `idx_run_cycle_vehicle` (`vehicle_id`),
    KEY `idx_run_cycle_recorded_at` (`recorded_at`),
    CONSTRAINT `fk_run_cycle_vehicle`
        FOREIGN KEY (`vehicle_id`) REFERENCES `vehicle` (`vehicle_id`)
        ON UPDATE CASCADE ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ============================================================
-- 8. USER ACCOUNT (Drivers & Owners)
-- Stores portal login credentials for Drivers and Owners.
-- Initial usernames use non-sensitive IDs (`OWN-00001` / `DRV-00001`) so
-- plaintext NICs are never stored in `user_account.username`. Drivers and
-- owners can still sign in using their NIC (verified via HMAC-SHA-512).
-- ============================================================

CREATE TABLE `user_account` (
    `user_id`                 INT                    NOT NULL AUTO_INCREMENT,
    `username`                VARCHAR(100)           NOT NULL,
    `password`                VARCHAR(255)           NOT NULL,
    `access_level`            ENUM('DRIVER','OWNER') NOT NULL,
    `driver_id`               INT                    DEFAULT NULL,
    `owner_id`                INT                    DEFAULT NULL,
    `is_active`               TINYINT(1)             NOT NULL DEFAULT 1,
    `must_change_credentials` TINYINT(1)             NOT NULL DEFAULT 1,
    `last_login`              DATETIME               DEFAULT NULL,
    `created_at`              DATETIME               NOT NULL DEFAULT CURRENT_TIMESTAMP,
    `updated_at`              DATETIME               NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (`user_id`),
    UNIQUE KEY `uq_user_account_username` (`username`),
    UNIQUE KEY `uq_user_account_driver` (`driver_id`),
    UNIQUE KEY `uq_user_account_owner` (`owner_id`),
    CONSTRAINT `fk_user_account_driver`
        FOREIGN KEY (`driver_id`) REFERENCES `driver` (`driver_id`)
        ON UPDATE CASCADE ON DELETE RESTRICT,
    CONSTRAINT `fk_user_account_owner`
        FOREIGN KEY (`owner_id`) REFERENCES `owner` (`owner_id`)
        ON UPDATE CASCADE ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ============================================================
-- 9. ADMIN USER ACCOUNT (Admins & Operators)
-- ============================================================

CREATE TABLE `admin_user_account` (
    `user_id`                 INT          NOT NULL AUTO_INCREMENT,
    `service_no`              VARCHAR(50)  DEFAULT NULL,
    `name`                    VARCHAR(150) NOT NULL,
    `username`                VARCHAR(100) NOT NULL,
    `password`                VARCHAR(255) NOT NULL,
    `access_level`            VARCHAR(50)  NOT NULL DEFAULT 'ADMIN',
    `is_active`               TINYINT(1)   NOT NULL DEFAULT 1,
    `must_change_credentials` TINYINT(1)   NOT NULL DEFAULT 0,
    `last_login`              DATETIME     DEFAULT NULL,
    `created_at`              DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
    `updated_at`              DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (`user_id`),
    UNIQUE KEY `uq_admin_account_service_no` (`service_no`),
    UNIQUE KEY `uq_admin_account_username` (`username`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ============================================================
-- 9B. DESTINATION
-- ============================================================

CREATE TABLE `destination` (
    `desNO`    VARCHAR(50)   NULL,
    `name`     VARCHAR(50)   NULL,
    `price`    DECIMAL(19,4) NULL,
    `acprice`  DECIMAL(19,4) NULL,
    `desttype` VARCHAR(4)    NULL,
    `names`    VARCHAR(50)   NULL,
    `namet`    VARCHAR(50)   NULL,
    `id`       INT           AUTO_INCREMENT NOT NULL,
    PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ============================================================
-- 10. BILL DETAIL
-- ============================================================

CREATE TABLE `billdetail` (
    `refNo`         INT           NOT NULL,
    `price`         DECIMAL(19,4) NOT NULL,
    `operator`      VARCHAR(50)   NOT NULL,
    `extMiles`      DECIMAL(10,2) DEFAULT NULL,
    `extDrops`      INT           DEFAULT NULL,
    `actype`        CHAR(10)      NOT NULL,
    `DesNO`         VARCHAR(50)   NOT NULL,
    `btime`         TIME(6)       DEFAULT NULL,
    `bdate`         DATE          DEFAULT NULL,
    `BillType`      VARCHAR(10)   DEFAULT NULL,
    `turn_id`       INT           DEFAULT NULL,
    `CancelState`   VARCHAR(2)    DEFAULT NULL,
    `NoOfPassenger` INT           DEFAULT NULL,
    `NoOfBages`     INT           DEFAULT NULL,
    `Remarks`       TEXT          DEFAULT NULL,
    `capacity`      VARCHAR(50)   DEFAULT NULL,
    PRIMARY KEY (`refNo`),
    KEY `idx_billdetail_turn` (`turn_id`),
    KEY `idx_billdetail_bdate` (`bdate`),
    CONSTRAINT `fk_billdetail_turn`
        FOREIGN KEY (`turn_id`) REFERENCES `turn` (`turn_id`)
        ON UPDATE CASCADE ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ============================================================
-- 11. PASSENGER
-- ============================================================

CREATE TABLE `passenger` (
    `passenger_id`   INT          NOT NULL AUTO_INCREMENT,
    `passenger_name` VARCHAR(100) NOT NULL,
    `nic_number`     VARCHAR(160) DEFAULT NULL,
    `refNo`          INT          NOT NULL,
    PRIMARY KEY (`passenger_id`),
    KEY `idx_passenger_refno` (`refNo`),
    CONSTRAINT `fk_passenger_bill`
        FOREIGN KEY (`refNo`) REFERENCES `billdetail` (`refNo`)
        ON UPDATE CASCADE ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ============================================================
-- 12. CANCEL BILL
-- ============================================================

CREATE TABLE `cancelbill` (
    `refNo`        INT          NOT NULL,
    `userId`       VARCHAR(50)  NOT NULL,
    `reason`       TEXT         NOT NULL,
    `approved_by`  VARCHAR(150) DEFAULT NULL,
    `cancelled_at` DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (`refNo`),
    CONSTRAINT `fk_cancelbill_bill`
        FOREIGN KEY (`refNo`) REFERENCES `billdetail` (`refNo`)
        ON UPDATE CASCADE ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ============================================================
-- 13. PAYMENTS
-- ============================================================

CREATE TABLE `payments` (
    `payment_id`          INT           NOT NULL AUTO_INCREMENT,
    `reference`           VARCHAR(40)   NOT NULL,
    `account_role`        VARCHAR(20)   NOT NULL DEFAULT 'driver',
    `owner_id`            INT           DEFAULT NULL,
    `vehicle_id`          INT           DEFAULT NULL,
    `payer_nic`           VARCHAR(160)  NOT NULL,
    `payer_name`          VARCHAR(150)  NOT NULL,
    `vehicle_no`          VARCHAR(50)   DEFAULT NULL,
    `valid_from`          DATE          NOT NULL,
    `valid_until`         DATE          NOT NULL,
    `amount`              DECIMAL(10,2) NOT NULL,
    `currency`            CHAR(3)       NOT NULL DEFAULT 'LKR',
    `status`              ENUM('pending','success','failed','cancelled','chargedback') NOT NULL DEFAULT 'pending',
    `payhere_payment_id`  VARCHAR(100)  DEFAULT NULL,
    `payhere_status_code` VARCHAR(20)   DEFAULT NULL,
    `payment_method`      VARCHAR(50)   DEFAULT NULL,
    `paid_at`             DATETIME      DEFAULT NULL,
    `created_at`          DATETIME      NOT NULL DEFAULT CURRENT_TIMESTAMP,
    `updated_at`          DATETIME      NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (`payment_id`),
    UNIQUE KEY `uq_payments_reference` (`reference`),
    KEY `idx_payments_nic_status` (`payer_nic`, `status`),
    KEY `idx_payments_vehicle` (`vehicle_id`),
    KEY `idx_payments_owner` (`owner_id`),
    CONSTRAINT `fk_payments_owner`
        FOREIGN KEY (`owner_id`) REFERENCES `owner` (`owner_id`)
        ON UPDATE CASCADE ON DELETE SET NULL,
    CONSTRAINT `fk_payments_vehicle`
        FOREIGN KEY (`vehicle_id`) REFERENCES `vehicle` (`vehicle_id`)
        ON UPDATE CASCADE ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ============================================================
-- 14. ACTIVATION LOG
-- ============================================================

CREATE TABLE `activation_log` (
    `activation_id`   BIGINT       NOT NULL AUTO_INCREMENT,
    `turn_id`         INT          DEFAULT NULL,
    `activation_date` DATE         DEFAULT NULL,
    `activation_time` TIME         DEFAULT NULL,
    `method`          VARCHAR(50)  DEFAULT NULL,
    `cycle`           INT          DEFAULT NULL,
    `operator`        VARCHAR(150) DEFAULT NULL,
    `created_at`      DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (`activation_id`),
    KEY `idx_activation_turn` (`turn_id`),
    CONSTRAINT `fk_activation_turn`
        FOREIGN KEY (`turn_id`) REFERENCES `turn` (`turn_id`)
        ON UPDATE CASCADE ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ============================================================
-- 15. MONTHLY VEHICLE INCOME
-- ============================================================

CREATE TABLE `month_income` (
    `income_id`    BIGINT        NOT NULL AUTO_INCREMENT,
    `vehicle_id`   INT           NOT NULL,
    `amount`       DECIMAL(12,2) NOT NULL,
    `income_month` DATE          NOT NULL,
    `created_at`   DATETIME      NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (`income_id`),
    UNIQUE KEY `uq_vehicle_income_month` (`vehicle_id`, `income_month`),
    CONSTRAINT `fk_month_income_vehicle`
        FOREIGN KEY (`vehicle_id`) REFERENCES `vehicle` (`vehicle_id`)
        ON UPDATE CASCADE ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ============================================================
-- 16. MONTHLY INCOME BENCHMARK (Per-vehicle monthly cap)
-- ============================================================

CREATE TABLE `monthlyincome` (
    `monthlyincome_id` INT           NOT NULL AUTO_INCREMENT,
    `value`            DECIMAL(12,2) DEFAULT NULL,
    PRIMARY KEY (`monthlyincome_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ============================================================
-- 17. TAXI COMPLAINTS
-- ============================================================

CREATE TABLE `taxicomplaint_table` (
    `complaint_id`     BIGINT      NOT NULL AUTO_INCREMENT,
    `turn_id`          INT         NOT NULL,
    `complaint_date`   DATE        DEFAULT NULL,
    `complaint_time`   TIME        DEFAULT NULL,
    `complaint_detail` TEXT        DEFAULT NULL,
    `comments`         TEXT        DEFAULT NULL,
    `asa_epf`          VARCHAR(30) DEFAULT NULL,
    `created_at`       DATETIME    NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (`complaint_id`),
    KEY `idx_complaint_turn` (`turn_id`),
    CONSTRAINT `fk_complaint_turn`
        FOREIGN KEY (`turn_id`) REFERENCES `turn` (`turn_id`)
        ON UPDATE CASCADE ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ============================================================
-- 18. USER ACTIVITY LOG
-- ============================================================

CREATE TABLE `user_activity_log` (
    `log_id`           BIGINT       NOT NULL AUTO_INCREMENT,
    `actor_type`       VARCHAR(30)  NOT NULL,
    `actor_user_id`    BIGINT       DEFAULT NULL,
    `actor_username`   VARCHAR(100) DEFAULT NULL,
    `actor_name`       VARCHAR(150) DEFAULT NULL,
    `action_type`      VARCHAR(50)  NOT NULL,
    `module`           VARCHAR(80)  NOT NULL,
    `target_table`     VARCHAR(64)  DEFAULT NULL,
    `target_record_id` VARCHAR(100) DEFAULT NULL,
    `description`      TEXT         DEFAULT NULL,
    `old_values`       JSON         DEFAULT NULL,
    `new_values`       JSON         DEFAULT NULL,
    `ip_address`       VARCHAR(45)  DEFAULT NULL,
    `user_agent`       VARCHAR(500) DEFAULT NULL,
    `action_status`    VARCHAR(20)  NOT NULL DEFAULT 'SUCCESS',
    `created_at`       DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (`log_id`),
    KEY `idx_activity_user` (`actor_type`, `actor_user_id`),
    KEY `idx_activity_username` (`actor_username`),
    KEY `idx_activity_date` (`created_at`),
    KEY `idx_activity_module` (`module`),
    KEY `idx_activity_action` (`action_type`),
    KEY `idx_activity_target` (`target_table`, `target_record_id`),
    KEY `idx_activity_status` (`action_status`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ============================================================
-- 18B. SHIFT TYPES, SHIFT SALES & SHIFT OPERATORS
-- ============================================================

CREATE TABLE `shift_type` (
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

CREATE TABLE `shift_sale` (
    `shift_sale_id`     BIGINT        NOT NULL AUTO_INCREMENT,
    `shift_type_id`     INT           NOT NULL,
    `sale_type`         ENUM('SYSTEM','MANUAL','COMBINED') NOT NULL DEFAULT 'SYSTEM',
    `shift_date`        DATE          NOT NULL,
    `started_at`        DATETIME      NOT NULL,
    `ended_at`          DATETIME      DEFAULT NULL,
    `opening_bill_no`        INT           DEFAULT NULL,
    `closing_bill_no`        INT           DEFAULT NULL,
    `system_bill_count`      INT           NOT NULL DEFAULT 0,
    `system_cancelled_count` INT           NOT NULL DEFAULT 0,
    `system_cash_total`      DECIMAL(14,2) NOT NULL DEFAULT 0.00,
    `system_card_total`      DECIMAL(14,2) NOT NULL DEFAULT 0.00,
    `system_total_sales`     DECIMAL(14,2) NOT NULL DEFAULT 0.00,
    `manual_book_no`         VARCHAR(30)   DEFAULT NULL,
    `manual_opening_no` VARCHAR(30)   DEFAULT NULL,
    `manual_closing_no` VARCHAR(30)   DEFAULT NULL,
    `downtime_from`     DATETIME      DEFAULT NULL,
    `downtime_to`       DATETIME      DEFAULT NULL,
    `manual_reason`          VARCHAR(255)  DEFAULT NULL,
    `manual_bill_count`      INT           NOT NULL DEFAULT 0,
    `manual_cancelled_count` INT           NOT NULL DEFAULT 0,
    `manual_cash_total`      DECIMAL(14,2) NOT NULL DEFAULT 0.00,
    `manual_card_total`      DECIMAL(14,2) NOT NULL DEFAULT 0.00,
    `manual_total_sales`     DECIMAL(14,2) NOT NULL DEFAULT 0.00,
    `bill_count`        INT           NOT NULL DEFAULT 0,
    `cancelled_count`   INT           NOT NULL DEFAULT 0,
    `cash_total`        DECIMAL(14,2) NOT NULL DEFAULT 0.00,
    `card_total`        DECIMAL(14,2) NOT NULL DEFAULT 0.00,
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
     OR (`sale_type` = 'COMBINED'
         AND `manual_opening_no` IS NOT NULL AND `manual_closing_no` IS NOT NULL
         AND `manual_reason` IS NOT NULL)
    )
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `shift_operator` (
    `shift_sale_id` BIGINT   NOT NULL,
    `operator_id`   INT      NOT NULL,
    `joined_at`     DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    `left_at`       DATETIME DEFAULT NULL,
    PRIMARY KEY (`shift_sale_id`, `operator_id`),
    KEY `idx_shift_operator_user` (`operator_id`),
    CONSTRAINT `fk_shift_op_sale` FOREIGN KEY (`shift_sale_id`) REFERENCES `shift_sale` (`shift_sale_id`) ON UPDATE CASCADE ON DELETE CASCADE,
    CONSTRAINT `fk_shift_op_user` FOREIGN KEY (`operator_id`)   REFERENCES `admin_user_account` (`user_id`) ON UPDATE CASCADE ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ============================================================
-- 18C. SYSTEM SETTINGS (PAX Billing Rates & Limits)
-- ============================================================

CREATE TABLE `settings` (
    `id`        INT          NOT NULL AUTO_INCREMENT,
    `parameter` VARCHAR(100) NOT NULL,
    `value`     VARCHAR(255) NOT NULL,
    PRIMARY KEY (`id`),
    UNIQUE KEY `uq_settings_parameter` (`parameter`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ============================================================
-- 19. SEED DATA
-- NOTE: After importing this file on a fresh environment, run
--       `php scripts/migrate-nics.php`
-- so all seeded NIC/Passport rows are hashed with this server's
-- unique `.env` `NIC_HASH_KEY` (HMAC-SHA-512).
-- ============================================================

-- 19.1 Owners
INSERT INTO `owner` (`owner_id`, `name`, `nic_number`, `address`, `contact`, `contact2`, `status`) VALUES
    (1, 'Sunil Jayawardena',  '197512304512', 'No. 12, Airport Road, Katunayake', '+94 77 111 2201', '+94 11 225 4001', 'active'),
    (2, 'Rohan Wijesinghe',   '782345671V',   'No. 45, Main Street, Negombo',     '+94 71 222 3302', '+94 31 222 1002', 'active'),
    (3, 'Chandana Bandara',   '198109803344', 'No. 88, Colombo Road, Ja-Ela',     '+94 76 333 4403', '+94 11 223 5503', 'active'),
    (4, 'Mahesh Gunasekara',  '801456789V',   'No. 104, Galle Road, Dehiwala',    '+94 77 444 5504', '+94 11 271 6604', 'active');

-- 19.2 Drivers
INSERT INTO `driver` (`driver_id`, `owner_id`, `name`, `nic_number`, `address`, `contact`, `contact2`, `status`) VALUES
    (1, 1, 'Kamal Perera',     '199421801452', 'No. 21, Station Road, Katunayake',  '+94 77 412 8890', '+94 71 412 8890', 'active'),
    (2, 2, 'Nimal Silva',      '881234567V',   'No. 54, Sea Street, Negombo',       '+94 71 234 5678', '+94 77 234 5678', 'active'),
    (3, 3, 'Saman Kumara',     '199012345678', 'No. 17, Church Lane, Seeduwa',      '+94 76 890 1234', '+94 70 890 1234', 'active'),
    (4, 4, 'Dinesh Rajapaksa', '198734509876', 'No. 9, Lake Road, Minuwangoda',     '+94 72 645 3311', NULL,              'active');

-- 19.3 Vehicle Types Master (Option A: 6 valid type + capacity pairs)
INSERT INTO `vehicle_type` (`vehicle_type_id`, `type_name`, `capacity`, `is_active`) VALUES
    (1, 'Car',   'F0', 1),
    (2, 'Wagon', 'F0', 1),
    (3, 'Wagon', 'F1', 1),
    (4, 'Van',   'F1', 1),
    (5, 'Van',   'F2', 1),
    (6, 'Van',   'F3', 1);

-- 19.4 Turns
INSERT INTO `turn` (`turn_id`, `turn_no`, `turn_name`, `is_active`) VALUES
    (1, 'T0001', 'T0001', 1),
    (2, 'T0002', 'T0002', 1),
    (3, 'T0003', 'T0003', 1),
    (4, 'T0004', 'T0004', 1);

-- 19.5 Vehicles (capacity is derived via vehicle_type_id -> vehicle_type)
INSERT INTO `vehicle` (
    `vehicle_id`, `registration_no`, `rfid_uid`, `actype`, `vehicle_type_id`,
    `owner_id`, `driver_id`, `turn_id`, `status`,
    `active_date`, `expiry_date`, `registration_date`, `area`, `remark`
) VALUES
    (1, 'WP CAB-4821', 'RFID-T0001', 'AC',     1, 1, 1, 1, 'active',    '2026-12-10', '2027-01-01', '2020-03-15', 'R', 'Toyota Axio · Good condition'),
    (2, 'WP CAE-9034', 'RFID-T0002', 'AC',     3, 2, 2, 2, 'active',    '2026-12-10', '2027-01-01', '2021-05-20', 'R', 'Suzuki WagonR · Regular service'),
    (3, 'WP KQ-7712',  'RFID-T0003', 'AC',     5, 3, 3, 3, 'active',    '2026-12-10', '2027-01-01', '2019-07-10', 'D', 'Toyota KDH · Luggage carrier'),
    (4, 'WP PH-5540',  'RFID-T0004', 'NON-AC', 1, 4, 4, 4, 'suspended', '2026-12-09', '2026-12-31', '2018-09-12', 'D', 'Suspended pending inspection');

-- 19.6 Vehicle Run Cycles (aligned so suspended vehicle 4 does not skew currentCycle)
INSERT INTO `vehicle_run_cycle` (`vehicle_id`, `src`, `vrc`, `src_count`) VALUES
    (4, NULL, 2, 0),
    (1, NULL, 4, 0),
    (2, NULL, 4, 0),
    (3, NULL, 4, 0);

-- 19.6B Destinations (base fares used by PAX bills; AC trips use `acprice`)
INSERT INTO `destination` (`desNO`, `name`, `price`, `acprice`, `desttype`, `names`, `namet`) VALUES
    ('DES01', 'Colombo Fort',       4200.0000,  4800.0000, 'CITY', 'Colombo Fort (SI)',   'Colombo Fort (TA)'),
    ('DES02', 'Negombo Beach',      2500.0000,  3200.0000, 'TOWN', 'Negombo (SI)',        'Negombo (TA)'),
    ('DES03', 'Kalutara South',     7800.0000,  8900.0000, 'LONG', 'Kalutara (SI)',       'Kalutara (TA)'),
    ('DES04', 'Kandy City Center', 13500.0000, 15500.0000, 'LONG', 'Kandy (SI)',          'Kandy (TA)'),
    ('DES05', 'Galle Fort',        16800.0000, 19200.0000, 'LONG', 'Galle (SI)',          'Galle (TA)');

-- 19.7 Admin & Operator Staff Accounts (`admin_user_account`)
INSERT INTO `admin_user_account` (
    `user_id`, `name`, `username`, `password`, `access_level`, `is_active`, `must_change_credentials`, `last_login`
) VALUES
    (1, 'ASA Desk Operator', 'operator',  '$6$rounds=100000$B7QOMArFPza5rVBB$VilsVgsdcpuySzdcgawONH3sFibWZdpNQbqAgxOPnPT51aDS2TiuMYEPcBfU8u9hQbo2kg0JSI8jkRSlff.3e0', 'ASA_USER',     1, 0, NULL),
    (2, 'ASA Counter Staff', 'asa001',    '$6$rounds=100000$Eqj/t3AEvUOUWoYs$lSuqhATAcMh5nF0h/Diu0o8fu2/nDAqVlGTrUoVb3ytlcxUp/IccDrhczdEuFh/0Nphm2s3CKUwoDVqMpDW.b/', 'ASA_USER',     1, 0, NULL),
    (3, 'ASA Supervisor',    'asa_sup01', '$6$rounds=100000$yp895kqVkEtRhCAa$sSRY74sthzIEu7nanD8k1Jl66KUD8IGEUGYY0K7ZtCODo3S2Olodm9JPOqdf0DzKlpLy1SQvX1zIJaqXD6E2b/', 'ASA_SUP',      1, 0, NULL),
    (4, 'Duty Manager',      'manager01', '$6$rounds=100000$4zkPE/HdfBz6/BLG$FjirJsZAGkqyr33qAl9XGhrwgjpN438WPM5Q37o.rI2l5ME3oWqxPB8iXdFdzKx0vL1KlTFTPu.oD58DQi85l/', 'DUTY_MANAGER', 1, 0, NULL),
    (5, 'ASA SUP',           'Admin',     '$6$rounds=100000$EbVW59DxivCFu67n$fUxahZH2jcrr1QWAXDOy6k6P0egiirDhE.nbvvZDcxMYO/kXEILQcfPXaV4B0Wzs3ZBJIrSjmrKT.hSDNxArc/', 'ADMIN',        1, 0, NULL),
    (6, 'ERP Sync Officer',  'sync01',    'pbkdf2_sha256$100000$6d5968f3d04356de3b34a0ea873925eb$e1cc519e93e6cec2b2f8a76e4ab8126b100e0c3cc5116eabfe5c7888b19856b8', 'SYNC',         1, 0, NULL);

-- 19.7B Shift Types
INSERT INTO `shift_type` (`code`, `name`, `duration_hours`, `start_time`, `end_time`) VALUES
    ('A', 'Morning',   8,  '06:00:00', '14:00:00'),
    ('B', 'Afternoon', 8,  '14:00:00', '22:00:00'),
    ('C', 'Night',     8,  '22:00:00', '06:00:00'),
    ('D', 'Full Day',  24, '06:00:00', '06:00:00');

-- 19.8 Driver & Owner Portal Accounts (`user_account`)
INSERT INTO `user_account` (
    `user_id`, `username`, `password`, `access_level`, `driver_id`, `owner_id`, `is_active`, `must_change_credentials`, `last_login`
) VALUES
    (1, 'kamal',        '$6$rounds=100000$ZtMFB2k8YT.rVyAD$gjSAq9uduEylYbmf3v9wuuDnoiOzN63Dq8nWvfXHn/3.BYjPcWn9QyT9h2YwgyfzmKRiw.ljySeU/.YTyI/x/1', 'DRIVER', 1,    NULL, 1, 0, '2026-12-10 08:00:00'),
    (2, 'nimal',        '$6$rounds=100000$4qLNYzJxPsoapEpv$C608OkoRToIpEm8HasOnT21DC1Ef8hUugWxcKCmofcabDuJXVosEBfX2KjigU7rcCOJUUnTa9AX.JSH9h9MKA1', 'DRIVER', 2,    NULL, 1, 0, '2026-12-10 08:15:00'),
    (3, 'DRV-00003',    '$6$rounds=100000$DsB/.R0L1Pl3NFQK$MA1wVPvIx6pSqL.hlxopj3dd.A2V9OFKkcaKDluHH1ZFnRN0oHhVx/BWsLCyfPygj2viPLNCd0WZ2xUMMcLq9.', 'DRIVER', 3,    NULL, 1, 1, NULL),
    (4, 'dinesh',       '$6$rounds=100000$bfizLmdOT.fgP3r5$WTpYJuEHl0H1OVCWzUZly5xkiWXW0AqJsDGSat54J6oaRmxICvCb7RfBAon/Ly1PJa8KlZPLa12Vr9NxRbkPd0', 'DRIVER', 4,    NULL, 1, 0, NULL),
    (5, 'sunil',        '$6$rounds=100000$kyYG3hncVCLpTc5t$MHtVfmZi4EHol3p4KC6pxrz8PXz/QVeWyKwytPn8mzEzzLMwGaeOByI.J8Rurrai7GVv/ufNG0KkoBWt6iKuH/', 'OWNER',  NULL, 1,    1, 0, '2026-12-10 08:30:00'),
    (6, 'rohan',        '$6$rounds=100000$ufGowQ91YE9bGBFt$xYQmBikfJTpDROx6mpBU6Pdt0l8dIyDspsDG1DODF58extjvTE1LBgFpMmO4VnqEWb/BqW4wf1XTUFyXLFAOu0', 'OWNER',  NULL, 2,    1, 0, '2026-12-10 08:45:00'),
    (7, 'OWN-00003',    '$6$rounds=100000$I/BNabyKypaFa468$BNk3DtY8AfvoTXLG4wBI5wshbsyah7G6koE1857bwgMdjAM0LJ1KIWuoplEzqjNnvDQejN9bHfkIiZ8/Pk2z4.', 'OWNER',  NULL, 3,    1, 1, NULL),
    (8, 'mahesh',       '$6$rounds=100000$s7BFabIlpULIy9rm$TrQGFxLZMJUmMGYMCBjQExVzmbAkViOhTSHXX9tBpHN6bxRyi6d7pH7CIFCeW.f/4vNHyBmjkuDb34/LW8C22.', 'OWNER',  NULL, 4,    1, 0, NULL);

-- 19.9 Sample Operational & Billing Rows
INSERT INTO `activation_log` (`turn_id`, `activation_date`, `activation_time`, `method`, `cycle`, `operator`) VALUES
    (1, '2026-12-12', '08:00:00', 'RFID',   1, 'operator'),
    (2, '2026-12-12', '08:15:00', 'RFID',   1, 'operator'),
    (3, '2026-12-12', '08:30:00', 'MANUAL', 1, 'asa001'),
    (4, '2026-12-12', '09:00:00', 'RFID',   2, 'asa001');

INSERT INTO `billdetail` (
    `refNo`, `price`, `operator`, `extMiles`, `extDrops`, `actype`, `DesNO`,
    `btime`, `bdate`, `BillType`, `turn_id`, `CancelState`, `NoOfPassenger`,
    `NoOfBages`, `Remarks`, `capacity`
) VALUES
    (10001,  4800.0000, 'operator', 0.00, 0, 'AC',     'DES01', '08:10:00.000000', '2026-12-12', 'CASH',    1, 'N', 2, 2, 'Flight UL-226',       'F0'),
    (10002,  3200.0000, 'operator', 2.50, 1, 'AC',     'DES02', '08:25:00.000000', '2026-12-12', 'CARD',    2, 'N', 2, 1, 'Hotel drop-off',      'F1'),
    (10003,  8900.0000, 'asa001',   0.00, 0, 'AC',     'DES03', '08:45:00.000000', '2026-12-12', 'CASH',    3, 'N', 5, 5, 'Family transfer',     'F2'),
    (10004, 15500.0000, 'asa001',   5.00, 1, 'AC',     'DES04', '09:15:00.000000', '2026-12-11', 'VOUCHER', 1, 'N', 3, 3, 'Corporate VIP',       'F0'),
    (10005, 16800.0000, 'operator', 0.00, 0, 'NON-AC', 'DES05', '09:30:00.000000', '2026-12-11', 'CASH',    4, 'Y', 2, 2, 'Passenger cancelled', 'F0');

INSERT INTO `passenger` (`passenger_name`, `nic_number`, `refNo`) VALUES
    ('John Smith',     'P8812341',     10001),
    ('Mary Smith',     'P8812342',     10001),
    ('Amaya Fernando', '956123456V',   10002),
    ('Hans Mueller',   'C01X2345',     10003),
    ('Kasun Silva',    '198812304567', 10004),
    ('Priya Nair',     'Z4455661',     10005);

INSERT INTO `cancelbill` (`refNo`, `userId`, `reason`, `approved_by`) VALUES
    (10005, 'operator', 'Passenger changed travel plan', 'asa_sup01');

INSERT INTO `month_income` (`vehicle_id`, `amount`, `income_month`) VALUES
    (1, 185000.00, '2026-12-01'),
    (2, 142000.00, '2026-12-01'),
    (3, 245000.00, '2026-12-01');

INSERT INTO `monthlyincome` (`value`) VALUES
    (572000.00);

INSERT INTO `settings` (`parameter`, `value`) VALUES
    ('extra_drop_rate', '300.00'),
    ('extra_km_rate',   '130.00'),
    ('max_passengers',  '8'),
    ('max_extra_drops', '20'),
    ('max_extra_km',    '500'),
    ('max_bags',        '20');

-- ============================================================
-- 20. VERIFY TABLES & ROW COUNTS
-- ============================================================

SHOW TABLES;

SELECT 'owner' AS table_name, COUNT(*) AS rows_loaded FROM `owner`
UNION ALL SELECT 'driver', COUNT(*) FROM `driver`
UNION ALL SELECT 'vehicle_type', COUNT(*) FROM `vehicle_type`
UNION ALL SELECT 'turn', COUNT(*) FROM `turn`
UNION ALL SELECT 'vehicle', COUNT(*) FROM `vehicle`
UNION ALL SELECT 'vehicle_run_cycle', COUNT(*) FROM `vehicle_run_cycle`
UNION ALL SELECT 'user_account', COUNT(*) FROM `user_account`
UNION ALL SELECT 'admin_user_account', COUNT(*) FROM `admin_user_account`
UNION ALL SELECT 'payments', COUNT(*) FROM `payments`
UNION ALL SELECT 'destination', COUNT(*) FROM `destination`
UNION ALL SELECT 'billdetail', COUNT(*) FROM `billdetail`
UNION ALL SELECT 'passenger', COUNT(*) FROM `passenger`
UNION ALL SELECT 'cancelbill', COUNT(*) FROM `cancelbill`
UNION ALL SELECT 'activation_log', COUNT(*) FROM `activation_log`
UNION ALL SELECT 'month_income', COUNT(*) FROM `month_income`
UNION ALL SELECT 'monthlyincome', COUNT(*) FROM `monthlyincome`
UNION ALL SELECT 'taxicomplaint_table', COUNT(*) FROM `taxicomplaint_table`
UNION ALL SELECT 'shift_type', COUNT(*) FROM `shift_type`
UNION ALL SELECT 'shift_sale', COUNT(*) FROM `shift_sale`
UNION ALL SELECT 'shift_operator', COUNT(*) FROM `shift_operator`
UNION ALL SELECT 'user_activity_log', COUNT(*) FROM `user_activity_log`
UNION ALL SELECT 'settings', COUNT(*) FROM `settings`;
