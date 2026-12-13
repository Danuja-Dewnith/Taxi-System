-- =============================================================================
-- AASL Taxi System (MeterGo) — Full Team Database Setup Script
-- =============================================================================
-- Compatible with: MySQL 8.0 / 9.x (MySQL Workbench) and MariaDB / XAMPP
--
-- How to import (MySQL Workbench):
--   1. File -> Open SQL Script... -> select this file
--   2. Click Execute (lightning bolt)
--
-- How to import (CLI):
--   mysql -u root -p < database/taxi_full_team_setup.sql
--
-- Seeded Login Accounts (PBKDF2-SHA256 hashes; auto-upgrade to Argon2id/bcrypt on login):
--   /admin/login  (Operator portal): operator   / oper123   (access_level: Operator)
--   /admin/login  (Operator portal): asa001     / oper123   (access_level: ASA_USER)
--   /admin/login  (Admin portal)   : admin      / admin123  (access_level: ADMIN)
--   /admin/login  (Admin portal)   : asa_sup01  / admin123  (access_level: ASA_SUP)
--   /admin/login  (Admin portal)   : manager01  / admin123  (access_level: DUTY_MANAGER)
--   /driver/login (Active driver)  : kamal      / driver123 (or NIC 199421801452)
--   /driver/login (Active driver)  : nimal      / driver123 (or NIC 881234567V)
--   /driver/login (First-login)    : 199012345678 / 199012345678 (prompts /driver/first-login)
--   /driver/login (Suspended)      : dinesh     / driver123 (blocked: suspended vehicle)
--   /pay          (No login needed): NICs 199421801452, 881234567V, 199012345678
-- =============================================================================

CREATE DATABASE IF NOT EXISTS `taxi`
    CHARACTER SET utf8mb4
    COLLATE utf8mb4_unicode_ci;

USE `taxi`;

-- =============================================================================
-- 1. DROP EXISTING TABLES (Clean Reset)
-- =============================================================================

SET FOREIGN_KEY_CHECKS = 0;

DROP TABLE IF EXISTS `user_account`;
DROP TABLE IF EXISTS `vehicle`;
DROP TABLE IF EXISTS `turn`;
DROP TABLE IF EXISTS `driver`;
DROP TABLE IF EXISTS `owner`;
DROP TABLE IF EXISTS `taxigroups`;
DROP TABLE IF EXISTS `pasenger`;
DROP TABLE IF EXISTS `cancelbill`;
DROP TABLE IF EXISTS `billdetail`;
DROP TABLE IF EXISTS `activation_log`;
DROP TABLE IF EXISTS `destination`;
DROP TABLE IF EXISTS `district`;
DROP TABLE IF EXISTS `districtsinformation`;
DROP TABLE IF EXISTS `month_income`;
DROP TABLE IF EXISTS `monthlyincome`;
DROP TABLE IF EXISTS `newrates`;
DROP TABLE IF EXISTS `othertaxivehicle`;
DROP TABLE IF EXISTS `printqueue`;
DROP TABLE IF EXISTS `queuetable`;
DROP TABLE IF EXISTS `rfid_slot`;
DROP TABLE IF EXISTS `slotstb`;
DROP TABLE IF EXISTS `taxicomplaint_table`;
DROP TABLE IF EXISTS `tblcurrentdriver`;
DROP TABLE IF EXISTS `tblledpanel`;
DROP TABLE IF EXISTS `temp_destination`;
DROP TABLE IF EXISTS `temp_vehicle`;
DROP TABLE IF EXISTS `trigger_tb`;

SET FOREIGN_KEY_CHECKS = 1;

-- =============================================================================
-- 2. CORE NORMALIZED TABLES (owner, driver, turn, taxigroups, vehicle, user_account)
-- =============================================================================

CREATE TABLE `owner` (
    `owner_id`   INT          NOT NULL AUTO_INCREMENT,
    `name`       VARCHAR(150) NOT NULL,
    `nic_number` VARCHAR(20)  NOT NULL,
    `address1`   VARCHAR(255) NOT NULL,
    `address2`   VARCHAR(255) DEFAULT NULL,
    `contact`    VARCHAR(20)  NOT NULL,
    `contact2`   VARCHAR(20)  DEFAULT NULL,
    `is_active`  TINYINT(1)   NOT NULL DEFAULT 1,
    `is_suspended` TINYINT(1) NOT NULL DEFAULT 0,
    `created_at` DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
    `updated_at` DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (`owner_id`),
    UNIQUE KEY `nic_number` (`nic_number`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `driver` (
    `driver_id`  INT          NOT NULL AUTO_INCREMENT,
    `owner_id`   INT          NOT NULL,
    `name`       VARCHAR(150) NOT NULL,
    `nic_number` VARCHAR(20)  NOT NULL,
    `address1`   VARCHAR(255) NOT NULL,
    `address2`   VARCHAR(255) DEFAULT NULL,
    `contact`    VARCHAR(20)  NOT NULL,
    `contact2`   VARCHAR(20)  DEFAULT NULL,
    `is_active`  TINYINT(1)   NOT NULL DEFAULT 1,
    `is_suspended` TINYINT(1) NOT NULL DEFAULT 0,
    `created_at` DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
    `updated_at` DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (`driver_id`),
    UNIQUE KEY `nic_number` (`nic_number`),
    UNIQUE KEY `uq_driver_owner` (`driver_id`, `owner_id`),
    KEY `idx_driver_owner` (`owner_id`),
    CONSTRAINT `fk_driver_owner`
        FOREIGN KEY (`owner_id`)
        REFERENCES `owner` (`owner_id`)
        ON UPDATE CASCADE
        ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `turn` (
    `turn_id`    INT          NOT NULL AUTO_INCREMENT,
    `turn_no`    INT          NOT NULL,
    `turn_name`  VARCHAR(150) NOT NULL,
    `is_active`  TINYINT(1)   NOT NULL DEFAULT 1,
    `created_at` DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
    `updated_at` DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (`turn_id`),
    UNIQUE KEY `turn_no` (`turn_no`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `taxigroups` (
    `GroupID` INT         NOT NULL,
    `Name`    VARCHAR(50) DEFAULT NULL,
    PRIMARY KEY (`GroupID`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `vehicle` (
    `vehicle_id`        INT                        NOT NULL AUTO_INCREMENT,
    `registration_no`   VARCHAR(50)                NOT NULL,
    `actype`            VARCHAR(10)                NOT NULL,
    `capacity`          ENUM('F0','F1','F2','F3')  NOT NULL,
    `vehicle_type`      VARCHAR(50)                NOT NULL,
    `owner_id`          INT                        NOT NULL,
    `driver_id`         INT                        NOT NULL,
    `turn_id`           INT                        NOT NULL,
    `is_active`         TINYINT(1)                 NOT NULL DEFAULT 1,
    `is_suspended`      TINYINT(1)                 NOT NULL DEFAULT 0,
    `monthly_income`    DECIMAL(19,4)              DEFAULT NULL,
    `active_date`       DATE                       DEFAULT NULL,
    `active_time`       TIME(6)                    DEFAULT NULL,
    `src`               INT                        DEFAULT NULL,
    `vrc`               INT                        DEFAULT NULL,
    `vehicle_count`     INT                        DEFAULT NULL,
    `src_count`         INT                        DEFAULT NULL,
    `manufacture_date`  VARCHAR(50)                DEFAULT NULL,
    `issue_date`        VARCHAR(50)                DEFAULT NULL,
    `expiry_date`       VARCHAR(50)                DEFAULT NULL,
    `registration_date` DATE                       DEFAULT NULL,
    `area`              ENUM('R','D')              DEFAULT NULL,
    `remark`            TEXT                       DEFAULT NULL,
    `pagged`            VARCHAR(50)                DEFAULT NULL,
    `current_driver`    VARCHAR(50)                DEFAULT NULL,
    `taxi_group_id`     INT                        DEFAULT NULL,
    `created_at`        DATETIME                   NOT NULL DEFAULT CURRENT_TIMESTAMP,
    `updated_at`        DATETIME                   NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (`vehicle_id`),
    UNIQUE KEY `registration_no` (`registration_no`),
    KEY `idx_vehicle_owner` (`owner_id`),
    KEY `idx_vehicle_driver` (`driver_id`),
    KEY `idx_vehicle_turn` (`turn_id`),
    KEY `idx_vehicle_status` (`is_active`, `is_suspended`),
    KEY `idx_vehicle_taxi_group` (`taxi_group_id`),
    KEY `fk_vehicle_driver_owner` (`driver_id`, `owner_id`),
    CONSTRAINT `fk_vehicle_owner`
        FOREIGN KEY (`owner_id`)
        REFERENCES `owner` (`owner_id`)
        ON UPDATE CASCADE
        ON DELETE RESTRICT,
    CONSTRAINT `fk_vehicle_driver_owner`
        FOREIGN KEY (`driver_id`, `owner_id`)
        REFERENCES `driver` (`driver_id`, `owner_id`)
        ON UPDATE CASCADE
        ON DELETE RESTRICT,
    CONSTRAINT `fk_vehicle_turn`
        FOREIGN KEY (`turn_id`)
        REFERENCES `turn` (`turn_id`)
        ON UPDATE CASCADE
        ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `user_account` (
    `user_id`                 INT          NOT NULL AUTO_INCREMENT,
    `username`                VARCHAR(100) NOT NULL,
    `password`                VARCHAR(255) NOT NULL,
    `access_level`            VARCHAR(50)  NOT NULL,
    `driver_id`               INT          DEFAULT NULL,
    `owner_id`                INT          DEFAULT NULL,
    `is_active`               TINYINT(1)   NOT NULL DEFAULT 1,
    `must_change_credentials` TINYINT(1)   NOT NULL DEFAULT 0,
    `last_login`              DATETIME     DEFAULT NULL,
    `created_at`              DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
    `updated_at`              DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (`user_id`),
    UNIQUE KEY `username` (`username`),
    UNIQUE KEY `driver_id` (`driver_id`),
    UNIQUE KEY `owner_id` (`owner_id`),
    CONSTRAINT `fk_user_account_driver`
        FOREIGN KEY (`driver_id`)
        REFERENCES `driver` (`driver_id`)
        ON UPDATE CASCADE
        ON DELETE SET NULL,
    CONSTRAINT `fk_user_account_owner`
        FOREIGN KEY (`owner_id`)
        REFERENCES `owner` (`owner_id`)
        ON UPDATE CASCADE
        ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- =============================================================================
-- 3. OPERATIONAL & BILLING TABLES
-- =============================================================================

CREATE TABLE `activation_log` (
    `Turn`    DOUBLE      DEFAULT NULL,
    `Date`    VARCHAR(50) DEFAULT NULL,
    `Time`    VARCHAR(50) DEFAULT NULL,
    `Method`  VARCHAR(50) DEFAULT NULL,
    `Cycle`   INT         DEFAULT NULL,
    `Opartor` LONGTEXT    DEFAULT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `billdetail` (
    `refNo`         INT           NOT NULL,
    `price`         DECIMAL(19,4) NOT NULL,
    `operator`      VARCHAR(50)   NOT NULL,
    `extMiles`      DOUBLE        DEFAULT NULL,
    `extDrops`      INT           DEFAULT NULL,
    `actype`        CHAR(10)      NOT NULL,
    `DesNO`         VARCHAR(50)   NOT NULL,
    `btime`         TIME(6)       DEFAULT NULL,
    `bdate`         DATE          DEFAULT NULL,
    `BillType`      VARCHAR(10)   DEFAULT NULL,
    `turn`          DOUBLE        NOT NULL,
    `CancelState`   VARCHAR(2)    DEFAULT NULL,
    `NoOfPassenger` INT           DEFAULT NULL,
    `NoOfBages`     VARCHAR(50)   DEFAULT NULL,
    `Remarks`       LONGTEXT      DEFAULT NULL,
    `capasity`      VARCHAR(50)   DEFAULT NULL,
    PRIMARY KEY (`refNo`),
    KEY `idx_billdetail_turn` (`turn`),
    KEY `idx_billdetail_bdate` (`bdate`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `pasenger` (
    `P1Name` VARCHAR(50) NOT NULL,
    `P2Name` VARCHAR(50) NOT NULL,
    `P3Name` VARCHAR(50) NOT NULL,
    `Id1`    VARCHAR(50) NOT NULL,
    `Id2`    VARCHAR(50) NOT NULL,
    `Id3`    VARCHAR(50) NOT NULL,
    `refNo`  INT         NOT NULL,
    KEY `idx_pasenger_refNo` (`refNo`),
    CONSTRAINT `fk_pasenger`
        FOREIGN KEY (`refNo`)
        REFERENCES `billdetail` (`refNo`)
        ON UPDATE CASCADE
        ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `cancelbill` (
    `refNo`      INT         NOT NULL,
    `userId`     VARCHAR(50) NOT NULL,
    `reason`     LONGTEXT    NOT NULL,
    `ApprovedBy` LONGTEXT    DEFAULT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `destination` (
    `id`       INT           NOT NULL AUTO_INCREMENT,
    `desNO`    VARCHAR(50)   DEFAULT NULL,
    `name`     VARCHAR(50)   DEFAULT NULL,
    `price`    DECIMAL(19,4) DEFAULT NULL,
    `acprice`  DECIMAL(19,4) DEFAULT NULL,
    `desttype` VARCHAR(4)    DEFAULT NULL,
    `names`    VARCHAR(50)   DEFAULT NULL,
    `namet`    VARCHAR(50)   DEFAULT NULL,
    PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `district` (
    `ID`       INT          DEFAULT NULL,
    `District` VARCHAR(100) DEFAULT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `districtsinformation` (
    `desNO`       VARCHAR(50) DEFAULT NULL,
    `districtsID` INT         DEFAULT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `month_income` (
    `Turn`  DOUBLE NOT NULL,
    `Price` DOUBLE NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `monthlyincome` (
    `Value` DOUBLE DEFAULT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `newrates` (
    `Code`        CHAR(10) DEFAULT NULL,
    `Destination` LONGTEXT DEFAULT NULL,
    `Value`       DOUBLE   DEFAULT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `othertaxivehicle` (
    `Turn`          DOUBLE      NOT NULL,
    `TurnName`      VARCHAR(50) DEFAULT NULL,
    `VehicleNumber` VARCHAR(50) DEFAULT NULL,
    `TaxiGroupId`   INT         DEFAULT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `printqueue` (
    `price`       DOUBLE      DEFAULT NULL,
    `destination` LONGTEXT    DEFAULT NULL,
    `ext_miles`   DOUBLE      DEFAULT NULL,
    `Nopax`       INT         DEFAULT NULL,
    `extradrops`  INT         DEFAULT NULL,
    `bagages`     INT         DEFAULT NULL,
    `strdate`     LONGTEXT    DEFAULT NULL,
    `Vnmber`      VARCHAR(50) DEFAULT NULL,
    `driver`      LONGTEXT    DEFAULT NULL,
    `uname`       LONGTEXT    DEFAULT NULL,
    `pass1`       LONGTEXT    NOT NULL,
    `pass2`       LONGTEXT    DEFAULT NULL,
    `pass3`       LONGTEXT    DEFAULT NULL,
    `turnno`      LONGTEXT    DEFAULT NULL,
    `refno`       INT         DEFAULT NULL,
    `ac`          VARCHAR(50) DEFAULT NULL,
    `capasity`    VARCHAR(50) DEFAULT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `queuetable` (
    `runningQueue` INT NOT NULL,
    `pendingQueue` INT NOT NULL,
    `thirdQueue`   INT NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `rfid_slot` (
    `RecordID` INT      NOT NULL,
    `SlotID`   INT      NOT NULL,
    `DateTime` DATETIME NOT NULL,
    `Turn`     DOUBLE   DEFAULT NULL,
    KEY `idx_rfid_slot_turn` (`Turn`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `slotstb` (
    `SLOTID`           INT         NOT NULL,
    `PLCMemoryWord`    INT         NOT NULL,
    `PLCBit`           INT         NOT NULL,
    `RFIDID`           INT         NOT NULL,
    `SuperTaxiGroupID` INT         NOT NULL,
    `SLOT_Description` LONGTEXT    DEFAULT NULL,
    `Veh_IN_OUT`       INT         DEFAULT NULL,
    `Veh_IN_Time`      DATETIME    DEFAULT NULL,
    `Veh_OUT_Time`     DATETIME    DEFAULT NULL,
    `Validate`         INT         DEFAULT NULL,
    `ValidateTime`     DATETIME    DEFAULT NULL,
    `TurnNumber`       VARCHAR(50) DEFAULT NULL,
    `VehicleNumber`    VARCHAR(50) DEFAULT NULL,
    `Billissued`       INT         DEFAULT NULL,
    `BillNumber`       LONGTEXT    DEFAULT NULL,
    PRIMARY KEY (`SLOTID`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `taxicomplaint_table` (
    `turn`            DOUBLE      NOT NULL,
    `turnName`        VARCHAR(50) NOT NULL,
    `Date`            VARCHAR(50) DEFAULT NULL,
    `Time`            VARCHAR(50) DEFAULT NULL,
    `ComplaintDetail` LONGTEXT    DEFAULT NULL,
    `Comments`        LONGTEXT    DEFAULT NULL,
    `ASAEPF`          DOUBLE      DEFAULT NULL,
    PRIMARY KEY (`turn`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `tblcurrentdriver` (
    `curentId`         INT         NOT NULL AUTO_INCREMENT,
    `turnId`           INT         DEFAULT NULL,
    `driverId`         VARCHAR(50) NOT NULL,
    `currentTimeStamp` DATETIME    DEFAULT NULL,
    `VRC`              INT         DEFAULT NULL,
    PRIMARY KEY (`curentId`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `tblledpanel` (
    `ledId`         INT           NOT NULL AUTO_INCREMENT,
    `ipaddress`     VARCHAR(50)   DEFAULT NULL,
    `slotId`        INT           DEFAULT NULL,
    `panelText`     VARCHAR(1000) DEFAULT NULL,
    `DefaultText`   VARCHAR(1000) DEFAULT NULL,
    `panelTextType` TINYINT(1)    DEFAULT NULL,
    PRIMARY KEY (`ledId`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `temp_destination` (
    `desNO`    VARCHAR(50)   NOT NULL,
    `name`     VARCHAR(50)   NOT NULL,
    `price`    DECIMAL(19,4) DEFAULT NULL,
    `acprice`  DECIMAL(19,4) DEFAULT NULL,
    `desttype` VARCHAR(4)    DEFAULT NULL,
    `names`    VARCHAR(50)   DEFAULT NULL,
    `namet`    VARCHAR(50)   DEFAULT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `temp_vehicle` (
    `TurnName` VARCHAR(255) DEFAULT NULL,
    `Income`   DOUBLE       DEFAULT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `trigger_tb` (
    `Date` VARCHAR(50) DEFAULT NULL,
    `Time` LONGTEXT    DEFAULT NULL,
    `User` VARCHAR(50) DEFAULT NULL,
    `SUSR` LONGTEXT    DEFAULT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- =============================================================================
-- 4. SEED DATA (Ready-to-use Reference, Fleet, Auth & Sample Operational Data)
-- =============================================================================

-- 4.1 Taxi Groups
INSERT INTO `taxigroups` (`GroupID`, `Name`) VALUES
    (1, 'Airport Sedan'),
    (2, 'Airport Mini'),
    (3, 'Airport Van'),
    (4, 'VIP SUV'),
    (5, 'Super Luxury');

-- 4.2 Districts & Destinations
INSERT INTO `district` (`ID`, `District`) VALUES
    (1, 'Colombo'),
    (2, 'Gampaha'),
    (3, 'Kalutara'),
    (4, 'Kandy'),
    (5, 'Galle');

INSERT INTO `destination` (`desNO`, `name`, `price`, `acprice`, `desttype`, `names`, `namet`) VALUES
    ('DES01', 'Colombo Fort',       4200.0000,  4800.0000, 'CITY', 'Colombo Fort (SI)', 'Colombo Fort (TA)'),
    ('DES02', 'Negombo Beach',      2500.0000,  3200.0000, 'TOWN', 'Negombo (SI)',      'Negombo (TA)'),
    ('DES03', 'Kalutara South',     7800.0000,  8900.0000, 'LONG', 'Kalutara (SI)',     'Kalutara (TA)'),
    ('DES04', 'Kandy City Center', 13500.0000, 15500.0000, 'LONG', 'Kandy (SI)',        'Kandy (TA)'),
    ('DES05', 'Galle Fort',        16800.0000, 19200.0000, 'LONG', 'Galle (SI)',        'Galle (TA)');

INSERT INTO `districtsinformation` (`desNO`, `districtsID`) VALUES
    ('DES01', 1),
    ('DES02', 2),
    ('DES03', 3),
    ('DES04', 4),
    ('DES05', 5);

INSERT INTO `temp_destination` (`desNO`, `name`, `price`, `acprice`, `desttype`, `names`, `namet`) VALUES
    ('DES01', 'Colombo Fort',       4200.0000,  4800.0000, 'CITY', 'Colombo Fort (SI)', 'Colombo Fort (TA)'),
    ('DES02', 'Negombo Beach',      2500.0000,  3200.0000, 'TOWN', 'Negombo (SI)',      'Negombo (TA)'),
    ('DES03', 'Kalutara South',     7800.0000,  8900.0000, 'LONG', 'Kalutara (SI)',     'Kalutara (TA)'),
    ('DES04', 'Kandy City Center', 13500.0000, 15500.0000, 'LONG', 'Kandy (SI)',        'Kandy (TA)'),
    ('DES05', 'Galle Fort',        16800.0000, 19200.0000, 'LONG', 'Galle (SI)',        'Galle (TA)');

INSERT INTO `newrates` (`Code`, `Destination`, `Value`) VALUES
    ('DES01', 'Colombo Fort',       5000.0),
    ('DES02', 'Negombo Beach',      3400.0),
    ('DES03', 'Kalutara South',     9200.0),
    ('DES04', 'Kandy City Center', 16000.0),
    ('DES05', 'Galle Fort',        19800.0);

-- 4.3 Owners
INSERT INTO `owner` (`owner_id`, `name`, `nic_number`, `address1`, `address2`, `contact`, `contact2`, `is_active`) VALUES
    (1, 'Sunil Jayawardena',  '197512304512', 'No. 12, Airport Road',  'Katunayake', '+94 77 111 2201', '+94 11 225 4001', 1),
    (2, 'Rohan Wijesinghe',   '782345671V',   'No. 45, Main Street',   'Negombo',    '+94 71 222 3302', '+94 31 222 1002', 1),
    (3, 'Chandana Bandara',   '198109803344', 'No. 88, Colombo Road',  'Ja-Ela',     '+94 76 333 4403', '+94 11 223 5503', 1),
    (4, 'Mahesh Gunasekara',  '801456789V',   'No. 104, Galle Road',   'Dehiwala',   '+94 77 444 5504', '+94 11 271 6604', 1);

-- 4.4 Drivers (linked to Owners via owner_id)
INSERT INTO `driver` (`driver_id`, `owner_id`, `name`, `nic_number`, `address1`, `address2`, `contact`, `contact2`, `is_active`) VALUES
    (1, 1, 'Kamal Perera',     '199421801452', 'No. 21, Station Road',  'Katunayake',  '+94 77 412 8890', '+94 71 412 8890', 1),
    (2, 2, 'Nimal Silva',      '881234567V',   'No. 54, Sea Street',    'Negombo',     '+94 71 234 5678', '+94 77 234 5678', 1),
    (3, 3, 'Saman Kumara',     '199012345678', 'No. 17, Church Lane',   'Seeduwa',     '+94 76 890 1234', '+94 70 890 1234', 1),
    (4, 4, 'Dinesh Rajapaksa', '198734509876', 'No. 9, Lake Road',      'Minuwangoda', '+94 72 645 3311', NULL,              1);

-- 4.5 Turns
INSERT INTO `turn` (`turn_id`, `turn_no`, `turn_name`, `is_active`) VALUES
    (1, 101, 'T-101', 1),
    (2, 102, 'T-102', 1),
    (3, 103, 'T-103', 1),
    (4, 104, 'T-104', 1);

-- 4.6 Vehicles (linked to owner, driver, turn, and taxigroups)
INSERT INTO `vehicle` (
    `vehicle_id`, `registration_no`, `actype`, `capacity`, `vehicle_type`,
    `owner_id`, `driver_id`, `turn_id`, `is_active`, `is_suspended`,
    `monthly_income`, `active_date`, `active_time`, `src`, `vrc`, `vehicle_count`, `src_count`,
    `manufacture_date`, `issue_date`, `expiry_date`, `registration_date`,
    `area`, `remark`, `pagged`, `current_driver`, `taxi_group_id`
) VALUES
    (1, 'WP CAB-4821', 'AC',     'F1', 'Sedan', 1, 1, 1, 1, 0, 185000.0000, '2026-12-10', '08:00:00.000000', 12, 5, 42, 10, '2019', '2026-01-01', '2027-01-01', '2020-03-15', 'R', 'Toyota Axio · Good condition',  'Yes', '1', 1),
    (2, 'WP CAE-9034', 'AC',     'F0', 'Mini',  2, 2, 2, 1, 0, 142000.0000, '2026-12-10', '08:15:00.000000', 10, 4, 38,  8, '2020', '2026-01-01', '2027-01-01', '2021-05-20', 'R', 'Suzuki WagonR · Regular service','Yes', '2', 2),
    (3, 'WP KQ-7712',  'AC',     'F2', 'Van',   3, 3, 3, 1, 0, 245000.0000, '2026-12-10', '08:30:00.000000', 15, 6, 51, 12, '2018', '2026-01-01', '2027-01-01', '2019-07-10', 'D', 'Toyota KDH · Luggage carrier',  'Yes', '3', 3),
    (4, 'WP PH-5540',  'NON-AC', 'F1', 'Sedan', 4, 4, 4, 0, 1,  98000.0000, '2026-12-09', '07:45:00.000000',  6, 2, 20,  5, '2017', '2026-01-01', '2026-12-31', '2018-09-12', 'D', 'Suspended pending inspection',  'No',  '4', 1);

-- 4.7 User Accounts (Staff + Drivers + Owners)
--   operator / asa001    -> oper123
--   admin / asa_sup01 / manager01 -> admin123
--   kamal / nimal / dinesh -> driver123
--   199012345678 (Driver #3, first-login demo) -> 199012345678 (must_change_credentials = 1)
--   sunil / rohan / mahesh -> owner123
--   198109803344 (Owner #3, first-login demo)  -> 198109803344 (must_change_credentials = 1)
INSERT INTO `user_account` (
    `user_id`, `username`, `password`, `access_level`, `driver_id`, `owner_id`, `is_active`, `must_change_credentials`, `last_login`
) VALUES
    (1,  'operator',     'pbkdf2_sha256$100000$metergo_opr_salt_01$ea0dacf98afc18faf4a889fe961030b73c6c862e189112440cb92e9828b01c67', 'Operator',     NULL, NULL, 1, 0, NULL),
    (2,  'asa001',       'pbkdf2_sha256$100000$metergo_opr_salt_01$ea0dacf98afc18faf4a889fe961030b73c6c862e189112440cb92e9828b01c67', 'ASA_USER',     NULL, NULL, 1, 0, NULL),
    (3,  'asa_sup01',    'pbkdf2_sha256$100000$metergo_adm_salt_01$5e1065121d80ea5ac2f979576ea6c20c421389a1690b971c39ec5e5a8f896111', 'ASA_SUP',      NULL, NULL, 1, 0, NULL),
    (4,  'manager01',    'pbkdf2_sha256$100000$metergo_adm_salt_01$5e1065121d80ea5ac2f979576ea6c20c421389a1690b971c39ec5e5a8f896111', 'DUTY_MANAGER', NULL, NULL, 1, 0, NULL),
    (5,  'admin',        'pbkdf2_sha256$100000$metergo_adm_salt_01$5e1065121d80ea5ac2f979576ea6c20c421389a1690b971c39ec5e5a8f896111', 'ADMIN',        NULL, NULL, 1, 0, NULL),
    (6,  'kamal',        'pbkdf2_sha256$100000$metergo_drv_salt_01$8793327dd386a3992a9e3d7fb0114e03f02b5f72c7b623727f5357665ac10ab2', 'DRIVER',       1,    NULL, 1, 0, '2026-12-10 08:00:00'),
    (7,  'nimal',        'pbkdf2_sha256$100000$metergo_drv_salt_01$8793327dd386a3992a9e3d7fb0114e03f02b5f72c7b623727f5357665ac10ab2', 'DRIVER',       2,    NULL, 1, 0, '2026-12-10 08:15:00'),
    (8,  '199012345678', 'pbkdf2_sha256$100000$metergo_nic_salt_03$fc963b38b6a26664fc7bfb25695068527ceb32e95b4053926549e45a38fa45dd', 'DRIVER',       3,    NULL, 1, 1, NULL),
    (9,  'dinesh',       'pbkdf2_sha256$100000$metergo_drv_salt_01$8793327dd386a3992a9e3d7fb0114e03f02b5f72c7b623727f5357665ac10ab2', 'DRIVER',       4,    NULL, 1, 0, NULL),
    (10, 'sunil',        'pbkdf2_sha256$100000$metergo_own_salt_01$64fe130e278b4d9259fbd84568cd427dd73fd5dec2303de57739c63d07be510b', 'OWNER',        NULL, 1,    1, 0, '2026-12-10 08:30:00'),
    (11, 'rohan',        'pbkdf2_sha256$100000$metergo_own_salt_01$64fe130e278b4d9259fbd84568cd427dd73fd5dec2303de57739c63d07be510b', 'OWNER',        NULL, 2,    1, 0, '2026-12-10 08:45:00'),
    (12, '198109803344', 'pbkdf2_sha256$100000$metergo_own_nic_03$8adebc3e4fc680d1794928817fc01b62940afbe0799b6c0a1270c8fefe406874', 'OWNER',        NULL, 3,    1, 1, NULL),
    (13, 'mahesh',       'pbkdf2_sha256$100000$metergo_own_salt_01$64fe130e278b4d9259fbd84568cd427dd73fd5dec2303de57739c63d07be510b', 'OWNER',        NULL, 4,    1, 0, NULL);

-- 4.8 Sample Operational & Billing Rows (populates Operator/Admin Dashboards)
INSERT INTO `activation_log` (`Turn`, `Date`, `Time`, `Method`, `Cycle`, `Opartor`) VALUES
    (101, '2026-12-12', '08:00:00', 'RFID',   1, 'operator'),
    (102, '2026-12-12', '08:15:00', 'RFID',   1, 'operator'),
    (103, '2026-12-12', '08:30:00', 'MANUAL', 1, 'asa001'),
    (104, '2026-12-12', '09:00:00', 'RFID',   2, 'asa001');

INSERT INTO `billdetail` (
    `refNo`, `price`, `operator`, `extMiles`, `extDrops`, `actype`, `DesNO`,
    `btime`, `bdate`, `BillType`, `turn`, `CancelState`, `NoOfPassenger`,
    `NoOfBages`, `Remarks`, `capasity`
) VALUES
    (10001,  4800.0000, 'operator', 0.0, 0, 'AC',     'DES01', '08:10:00.000000', '2026-12-12', 'CASH',    101, 'N', 2, '2 Suitcases', 'Flight UL-226',       'F1'),
    (10002,  3200.0000, 'operator', 2.5, 1, 'AC',     'DES02', '08:25:00.000000', '2026-12-12', 'CARD',    102, 'N', 2, '1 Suitcase',  'Hotel drop-off',      'F0'),
    (10003,  8900.0000, 'asa001',   0.0, 0, 'AC',     'DES03', '08:45:00.000000', '2026-12-12', 'CASH',    103, 'N', 5, '5 Suitcases', 'Family transfer',     'F2'),
    (10004, 15500.0000, 'asa001',   5.0, 1, 'AC',     'DES04', '09:15:00.000000', '2026-12-11', 'VOUCHER', 101, 'N', 3, '3 Suitcases', 'Corporate VIP',       'F1'),
    (10005, 16800.0000, 'operator', 0.0, 0, 'NON-AC', 'DES05', '09:30:00.000000', '2026-12-11', 'CASH',    104, 'Y', 2, '2 Bags',      'Passenger cancelled', 'F1');

INSERT INTO `pasenger` (`P1Name`, `P2Name`, `P3Name`, `Id1`, `Id2`, `Id3`, `refNo`) VALUES
    ('John Smith',     'Mary Smith',       'N/A',           'P8812341',     'P8812342',     'N/A',      10001),
    ('Amaya Fernando', 'Kavinda Fernando', 'N/A',           '956123456V',   '941122334V',   'N/A',      10002),
    ('Hans Mueller',   'Anna Mueller',     'Lukas Mueller', 'C01X2345',     'C01X2346',     'C01X2347', 10003),
    ('Kasun Silva',    'Dilshan Perera',   'N/A',           '198812304567', '199011223344', 'N/A',      10004),
    ('Priya Nair',     'Arjun Nair',       'N/A',           'Z4455661',     'Z4455662',     'N/A',      10005);

INSERT INTO `cancelbill` (`refNo`, `userId`, `reason`, `ApprovedBy`) VALUES
    (10005, 'operator', 'Passenger changed travel plan', 'asa_sup01');

INSERT INTO `slotstb` (
    `SLOTID`, `PLCMemoryWord`, `PLCBit`, `RFIDID`, `SuperTaxiGroupID`, `SLOT_Description`,
    `Veh_IN_OUT`, `Veh_IN_Time`, `Veh_OUT_Time`, `Validate`, `ValidateTime`,
    `TurnNumber`, `VehicleNumber`, `Billissued`, `BillNumber`
) VALUES
    (1, 100, 0, 5001, 1, 'Arrival Gate Bay 1', 1, '2026-12-12 08:00:00', NULL, 1, '2026-12-12 08:02:00', 'T-101', 'WP CAB-4821', 1, '10001'),
    (2, 100, 1, 5002, 2, 'Arrival Gate Bay 2', 1, '2026-12-12 08:15:00', NULL, 1, '2026-12-12 08:17:00', 'T-102', 'WP CAE-9034', 1, '10002'),
    (3, 100, 2, 5003, 3, 'Arrival Gate Bay 3', 1, '2026-12-12 08:30:00', NULL, 1, '2026-12-12 08:33:00', 'T-103', 'WP KQ-7712',  1, '10003');

INSERT INTO `rfid_slot` (`RecordID`, `SlotID`, `DateTime`, `Turn`) VALUES
    (1, 1, '2026-12-12 08:00:12', 101),
    (2, 2, '2026-12-12 08:15:24', 102),
    (3, 3, '2026-12-12 08:30:05', 103);

INSERT INTO `queuetable` (`runningQueue`, `pendingQueue`, `thirdQueue`) VALUES
    (101, 102, 103);

INSERT INTO `month_income` (`Turn`, `Price`) VALUES
    (101, 185000.0),
    (102, 142000.0),
    (103, 245000.0);

INSERT INTO `monthlyincome` (`Value`) VALUES
    (572000.0);

-- =============================================================================
-- 5. VERIFY TABLES & SEED COUNTS
-- =============================================================================

SHOW TABLES;
SELECT 'owner' AS tbl, COUNT(*) AS rows_loaded FROM `owner`
UNION ALL SELECT 'driver', COUNT(*) FROM `driver`
UNION ALL SELECT 'turn', COUNT(*) FROM `turn`
UNION ALL SELECT 'vehicle', COUNT(*) FROM `vehicle`
UNION ALL SELECT 'user_account', COUNT(*) FROM `user_account`
UNION ALL SELECT 'taxigroups', COUNT(*) FROM `taxigroups`
UNION ALL SELECT 'billdetail', COUNT(*) FROM `billdetail`;
