-- Cleaned MySQL schema converted from the supplied SQL Server taxi db.sql
-- Duplicate destination copies and dated/backup vehicle snapshots excluded.
-- Kept the original operational table structures and declared primary/foreign keys.
-- Review application dependencies before migrating an existing production database.
CREATE DATABASE IF NOT EXISTS `taxi` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
USE `taxi`;

CREATE TABLE `Activation_log` (
  `Turn` DOUBLE NULL,
  `Date` VARCHAR(50) NULL,
  `Time` VARCHAR(50) NULL,
  `Method` VARCHAR(50) NULL,
  `Cycle` INT NULL,
  `Opartor` LONGTEXT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `BillDetail` (
  `refNo` INT NOT NULL,
  `price` DECIMAL(19,4) NOT NULL,
  `operator` VARCHAR(50) NOT NULL,
  `extMiles` DOUBLE NULL,
  `extDrops` INT NULL,
  `actype` CHAR(10) NOT NULL,
  `DesNO` VARCHAR(50) NOT NULL,
  `btime` TIME(6) NULL,
  `bdate` DATE NULL,
  `BillType` VARCHAR(10) NULL,
  `turn` DOUBLE NOT NULL,
  `CancelState` VARCHAR(2) NULL,
  `NoOfPassenger` INT NULL,
  `NoOfBages` VARCHAR(50) NULL,
  `Remarks` LONGTEXT NULL,
  `capasity` VARCHAR(50) NULL,
  PRIMARY KEY (`refNo`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `CancelBill` (
  `refNo` INT NOT NULL,
  `userId` VARCHAR(50) NOT NULL,
  `reason` LONGTEXT NOT NULL,
  `ApprovedBy` LONGTEXT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `Destination` (
  `desNO` VARCHAR(50) NULL,
  `name` VARCHAR(50) NULL,
  `price` DECIMAL(19,4) NULL,
  `acprice` DECIMAL(19,4) NULL,
  `desttype` VARCHAR(4) NULL,
  `names` VARCHAR(50) NULL,
  `namet` VARCHAR(50) NULL,
  `id` INT AUTO_INCREMENT NOT NULL,
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `District` (
  `ID` INT NULL,
  `District` VARCHAR(100) NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `DistrictsInformation` (
  `desNO` VARCHAR(50) NULL,
  `districtsID` INT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `Driver` (
  `driverID` VARCHAR(50) NOT NULL,
  `name` VARCHAR(50) NOT NULL,
  `address1` VARCHAR(50) NOT NULL,
  `address2` VARCHAR(50) NOT NULL,
  `contact` VARCHAR(50) NOT NULL,
  `ownerID` VARCHAR(50) NOT NULL,
  `contact2` VARCHAR(50) NULL,
  `IDNumber` VARCHAR(50) NULL,
  PRIMARY KEY (`driverID`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `Month_Income` (
  `Turn` DOUBLE NOT NULL,
  `Price` DOUBLE NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `MonthlyIncome` (
  `Value` DOUBLE NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `NewRates` (
  `Code` CHAR(10) NULL,
  `Destination` LONGTEXT NULL,
  `Value` DOUBLE NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `OtherTaxiVehicle` (
  `Turn` DOUBLE NOT NULL,
  `TurnName` VARCHAR(50) NULL,
  `VehicleNumber` VARCHAR(50) NULL,
  `TaxiGroupId` INT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `Owner` (
  `ownerID` VARCHAR(50) NOT NULL,
  `name` VARCHAR(50) NOT NULL,
  `contact` VARCHAR(50) NOT NULL,
  `address1` VARCHAR(50) NOT NULL,
  `address2` VARCHAR(50) NOT NULL,
  `IDNumber` VARCHAR(50) NULL,
  `contact2` LONGTEXT NULL,
  PRIMARY KEY (`ownerID`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `Pasenger` (
  `P1Name` VARCHAR(50) NOT NULL,
  `P2Name` VARCHAR(50) NOT NULL,
  `P3Name` VARCHAR(50) NOT NULL,
  `Id1` VARCHAR(50) NOT NULL,
  `Id2` VARCHAR(50) NOT NULL,
  `Id3` VARCHAR(50) NOT NULL,
  `refNo` INT NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `PrintQueue` (
  `price` DOUBLE NULL,
  `destination` LONGTEXT NULL,
  `ext_miles` DOUBLE NULL,
  `Nopax` INT NULL,
  `extradrops` INT NULL,
  `bagages` INT NULL,
  `strdate` LONGTEXT NULL,
  `Vnmber` VARCHAR(50) NULL,
  `driver` LONGTEXT NULL,
  `uname` LONGTEXT NULL,
  `pass1` LONGTEXT NOT NULL,
  `pass2` LONGTEXT NULL,
  `pass3` LONGTEXT NULL,
  `turnno` LONGTEXT NULL,
  `refno` INT NULL,
  `ac` VARCHAR(50) NULL,
  `capasity` VARCHAR(50) NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `QueueTable` (
  `runningQueue` INT NOT NULL,
  `pendingQueue` INT NOT NULL,
  `thirdQueue` INT NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `RFID_Slot` (
  `RecordID` INT NOT NULL,
  `SlotID` INT NOT NULL,
  `DateTime` DATETIME NOT NULL,
  `Turn` DOUBLE NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `SlotsTB` (
  `SLOTID` INT NOT NULL,
  `PLCMemoryWord` INT NOT NULL,
  `PLCBit` INT NOT NULL,
  `RFIDID` INT NOT NULL,
  `SuperTaxiGroupID` INT NOT NULL,
  `SLOT_Description` LONGTEXT NULL,
  `Veh_IN_OUT` INT NULL,
  `Veh_IN_Time` DATETIME NULL,
  `Veh_OUT_Time` DATETIME NULL,
  `Validate` INT NULL,
  `ValidateTime` DATETIME NULL,
  `TurnNumber` VARCHAR(50) NULL,
  `VehicleNumber` VARCHAR(50) NULL,
  `Billissued` INT NULL,
  `BillNumber` LONGTEXT NULL,
  PRIMARY KEY (`SLOTID`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `TaxiComplaint_table` (
  `turn` DOUBLE NOT NULL,
  `turnName` VARCHAR(50) NOT NULL,
  `Date` VARCHAR(50) NULL,
  `Time` VARCHAR(50) NULL,
  `ComplaintDetail` LONGTEXT NULL,
  `Comments` LONGTEXT NULL,
  `ASAEPF` DOUBLE NULL,
  PRIMARY KEY (`turn`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `TaxiGroups` (
  `GroupID` INT NOT NULL,
  `Name` VARCHAR(50) NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `tblCurrentDriver` (
  `curentId` INT AUTO_INCREMENT NOT NULL,
  `turnId` INT NULL,
  `driverId` VARCHAR(50) NOT NULL,
  `currentTimeStamp` DATETIME NULL,
  `VRC` INT NULL,
  PRIMARY KEY (`curentId`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `tblLEDPanel` (
  `ledId` INT AUTO_INCREMENT NOT NULL,
  `ipaddress` VARCHAR(50) NULL,
  `slotId` INT NULL,
  `panelText` VARCHAR(1000) NULL,
  `DefaultText` VARCHAR(1000) NULL,
  `panelTextType` BOOLEAN NULL,
  PRIMARY KEY (`ledId`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `Temp_Destination` (
  `desNO` VARCHAR(50) NOT NULL,
  `name` VARCHAR(50) NOT NULL,
  `price` DECIMAL(19,4) NULL,
  `acprice` DECIMAL(19,4) NULL,
  `desttype` VARCHAR(4) NULL,
  `names` VARCHAR(50) NULL,
  `namet` VARCHAR(50) NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `temp_vehicle` (
  `TurnName ` VARCHAR(255) NULL,
  `Income` DOUBLE NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `Trigger_tb` (
  `Date` VARCHAR(50) NULL,
  `Time` LONGTEXT NULL,
  `User` VARCHAR(50) NULL,
  `SUSR` LONGTEXT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `user_account` (
  `username` LONGTEXT NOT NULL,
  `password` LONGTEXT NOT NULL,
  `accesslevel` VARCHAR(50) NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `Vehicle` (
  `Vnumber` VARCHAR(50) NOT NULL,
  `actype` VARCHAR(10) NOT NULL,
  `capasity` VARCHAR(50) NOT NULL,
  `driverID` VARCHAR(50) NOT NULL,
  `ownerID` VARCHAR(50) NOT NULL,
  `activestate` INT NOT NULL,
  `MonthlyIncome` DECIMAL(19,4) NULL,
  `activeDate` DATE NULL,
  `activeTime` TIME(6) NULL,
  `SRC` INT NULL,
  `VRC` INT NULL,
  `Vcount` INT NULL,
  `SRCcount` INT NULL,
  `suspendState` INT NULL,
  `turn` DOUBLE NOT NULL,
  `Vtype` VARCHAR(50) NOT NULL,
  `Area` VARCHAR(2) NULL,
  `turnName` VARCHAR(50) NULL,
  `mnfDate` LONGTEXT NULL,
  `IssueDate` VARCHAR(50) NULL,
  `ExpDate` VARCHAR(50) NULL,
  `Remark` LONGTEXT NULL,
  `Pagged` VARCHAR(50) NULL,
  `RegDate` DATE NULL,
  `currentDriver` VARCHAR(50) NULL,
  `TaxiGroupID` INT NULL,
  PRIMARY KEY (`turn`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Foreign keys declared in the original SQL Server schema
ALTER TABLE `Pasenger` ADD CONSTRAINT `fk_pasenger` FOREIGN KEY (`refNo`) REFERENCES `BillDetail` (`refNo`);
ALTER TABLE `TaxiComplaint_table` ADD CONSTRAINT `fk_taxicomplaint_vehicle` FOREIGN KEY (`turn`) REFERENCES `Vehicle` (`turn`);

-- Indexes on frequently joined / referenced columns
CREATE INDEX `idx_vehicle_driverID` ON `Vehicle` (`driverID`);
CREATE INDEX `idx_vehicle_ownerID` ON `Vehicle` (`ownerID`);
CREATE INDEX `idx_billdetail_turn` ON `BillDetail` (`turn`);
CREATE INDEX `idx_billdetail_bdate` ON `BillDetail` (`bdate`);
CREATE INDEX `idx_rfid_slot_turn` ON `RFID_Slot` (`Turn`);
