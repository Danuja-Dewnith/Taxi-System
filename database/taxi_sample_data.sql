-- Sample Data (5 rows per table) for the `taxi` MySQL Workbench database
-- Run this script AFTER creating the `taxi` schema.
-- Covers all 26 tables in valid foreign-key order with consistent Sri Lankan airport taxi (AASL) data.

USE `taxi`;

-- ---------------------------------------------------------------------------
-- 1. TaxiGroups (5 rows)
-- ---------------------------------------------------------------------------
INSERT INTO `TaxiGroups` (`GroupID`, `Name`) VALUES
    (1, 'Airport Sedan'),
    (2, 'Airport Mini'),
    (3, 'Airport Van'),
    (4, 'VIP SUV'),
    (5, 'Super Luxury');

-- ---------------------------------------------------------------------------
-- 2. District (5 rows)
-- ---------------------------------------------------------------------------
INSERT INTO `District` (`ID`, `District`) VALUES
    (1, 'Colombo'),
    (2, 'Gampaha'),
    (3, 'Kalutara'),
    (4, 'Kandy'),
    (5, 'Galle');

-- ---------------------------------------------------------------------------
-- 3. Destination (5 rows)
-- ---------------------------------------------------------------------------
INSERT INTO `Destination` (`desNO`, `name`, `price`, `acprice`, `desttype`, `names`, `namet`) VALUES
    ('DES01', 'Colombo Fort',       4200.0000, 4800.0000, 'CITY', 'Colombo Fort (SI)',   'Colombo Fort (TA)'),
    ('DES02', 'Negombo Beach',      2500.0000, 3200.0000, 'TOWN', 'Negombo (SI)',        'Negombo (TA)'),
    ('DES03', 'Kalutara South',     7800.0000, 8900.0000, 'LONG', 'Kalutara (SI)',       'Kalutara (TA)'),
    ('DES04', 'Kandy City Center', 13500.0000,15500.0000, 'LONG', 'Kandy (SI)',          'Kandy (TA)'),
    ('DES05', 'Galle Fort',        16800.0000,19200.0000, 'LONG', 'Galle (SI)',          'Galle (TA)');

-- ---------------------------------------------------------------------------
-- 4. DistrictsInformation (5 rows)
-- ---------------------------------------------------------------------------
INSERT INTO `DistrictsInformation` (`desNO`, `districtsID`) VALUES
    ('DES01', 1),
    ('DES02', 2),
    ('DES03', 3),
    ('DES04', 4),
    ('DES05', 5);

-- ---------------------------------------------------------------------------
-- 5. Temp_Destination (5 rows)
-- ---------------------------------------------------------------------------
INSERT INTO `Temp_Destination` (`desNO`, `name`, `price`, `acprice`, `desttype`, `names`, `namet`) VALUES
    ('DES01', 'Colombo Fort',       4200.0000, 4800.0000, 'CITY', 'Colombo Fort (SI)',   'Colombo Fort (TA)'),
    ('DES02', 'Negombo Beach',      2500.0000, 3200.0000, 'TOWN', 'Negombo (SI)',        'Negombo (TA)'),
    ('DES03', 'Kalutara South',     7800.0000, 8900.0000, 'LONG', 'Kalutara (SI)',       'Kalutara (TA)'),
    ('DES04', 'Kandy City Center', 13500.0000,15500.0000, 'LONG', 'Kandy (SI)',          'Kandy (TA)'),
    ('DES05', 'Galle Fort',        16800.0000,19200.0000, 'LONG', 'Galle (SI)',          'Galle (TA)');

-- ---------------------------------------------------------------------------
-- 6. NewRates (5 rows)
-- ---------------------------------------------------------------------------
INSERT INTO `NewRates` (`Code`, `Destination`, `Value`) VALUES
    ('DES01', 'Colombo Fort',       5000.0),
    ('DES02', 'Negombo Beach',      3400.0),
    ('DES03', 'Kalutara South',     9200.0),
    ('DES04', 'Kandy City Center', 16000.0),
    ('DES05', 'Galle Fort',        19800.0);

-- ---------------------------------------------------------------------------
-- 7. Owner (5 rows)
-- ---------------------------------------------------------------------------
INSERT IGNORE INTO `Owner` (`ownerID`, `name`, `contact`, `address1`, `address2`, `IDNumber`, `contact2`) VALUES
    ('OWN001', 'Sunil Jayawardena',  '+94 77 111 2201', '12 Airport Rd',    'Katunayake', '197512304512', '+94 11 225 4001'),
    ('OWN002', 'Rohan Wijesinghe',   '+94 71 222 3302', '45 Main St',       'Negombo',    '782345671V',   '+94 31 222 1002'),
    ('OWN003', 'Chandana Bandara',   '+94 76 333 4403', '88 Colombo Rd',    'Ja-Ela',     '198109803344', '+94 11 223 5503'),
    ('OWN004', 'Mahesh Gunasekara',  '+94 77 444 5504', '104 Galle Rd',     'Dehiwala',   '801456789V',   '+94 11 271 6604'),
    ('OWN005', 'Pradeep Senanayake', '+94 70 555 6605', '29 Temple Rd',     'Seeduwa',    '197931109988', '+94 11 225 7705');

-- ---------------------------------------------------------------------------
-- 8. Driver (5 rows)
-- ---------------------------------------------------------------------------
INSERT IGNORE INTO `Driver` (`driverID`, `name`, `address1`, `address2`, `contact`, `ownerID`, `contact2`, `IDNumber`) VALUES
    ('DRV001', 'Kamal Perera',    '21 Station Rd',    'Katunayake', '+94 77 412 8890', 'OWN001', '+94 71 412 8890', '199421801452'),
    ('DRV002', 'Nimal Silva',     '54 Sea St',        'Negombo',    '+94 71 234 5678', 'OWN002', '+94 77 234 5678', '881234567V'),
    ('DRV003', 'Saman Kumara',    '17 Church Ln',     'Seeduwa',    '+94 76 890 1234', 'OWN003', '+94 70 890 1234', '199012345678'),
    ('DRV004', 'Ruwan Fernando',  '63 Negombo Rd',    'Wattala',    '+94 77 561 9920', 'OWN004', NULL,              '912345678V'),
    ('DRV005', 'Dinesh Rajapaksa','9 Lake Rd',        'Minuwangoda','+94 72 645 3311', 'OWN005', '+94 77 645 3311', '198734509876');

-- ---------------------------------------------------------------------------
-- 9. Vehicle (5 rows) — inserted before TaxiComplaint_table (FK target)
-- ---------------------------------------------------------------------------
INSERT IGNORE INTO `Vehicle` (
    `Vnumber`, `actype`, `capasity`, `driverID`, `ownerID`, `activestate`, `MonthlyIncome`,
    `activeDate`, `activeTime`, `SRC`, `VRC`, `Vcount`, `SRCcount`, `suspendState`, `turn`,
    `Vtype`, `Area`, `turnName`, `mnfDate`, `IssueDate`, `ExpDate`, `Remark`, `Pagged`,
    `RegDate`, `currentDriver`, `TaxiGroupID`
) VALUES
    ('WP CAB-4821', 'AC',     '4 Pax', 'DRV001', 'OWN001', 1, 185000.0000, '2026-12-10', '08:00:00.000000', 12, 5, 42, 10, 0, 101, 'Sedan', 'WP', 'T-101', '2019', '2026-01-01', '2026-12-31', 'Good condition',    'Yes', '2020-03-15', 'DRV001', 1),
    ('WP CAE-9034', 'AC',     '3 Pax', 'DRV002', 'OWN002', 1, 142000.0000, '2026-12-10', '08:15:00.000000', 10, 4, 38,  8, 0, 102, 'Mini',  'WP', 'T-102', '2020', '2026-01-01', '2026-12-31', 'Regular service',   'Yes', '2021-05-20', 'DRV002', 2),
    ('WP KQ-7712',  'AC',     '8 Pax', 'DRV003', 'OWN003', 1, 245000.0000, '2026-12-10', '08:30:00.000000', 15, 6, 51, 12, 0, 103, 'Van',   'WP', 'T-103', '2018', '2026-01-01', '2026-12-31', 'Luggage carrier',   'Yes', '2019-07-10', 'DRV003', 3),
    ('WP CBJ-2210', 'AC',     '5 Pax', 'DRV004', 'OWN004', 1, 290000.0000, '2026-12-10', '09:00:00.000000', 18, 7, 46, 14, 0, 104, 'SUV',   'WP', 'T-104', '2022', '2026-01-01', '2026-12-31', 'VIP fleet vehicle', 'Yes', '2022-11-01', 'DRV004', 4),
    ('WP PH-5540',  'NON-AC', '4 Pax', 'DRV005', 'OWN005', 0,  98000.0000, '2026-12-09', '07:45:00.000000',  6, 2, 20,  5, 1, 105, 'Sedan', 'WP', 'T-105', '2017', '2026-01-01', '2026-12-31', 'Pending inspection','No',  '2018-09-12', 'DRV005', 5);

-- ---------------------------------------------------------------------------
-- 10. OtherTaxiVehicle (5 rows)
-- ---------------------------------------------------------------------------
INSERT INTO `OtherTaxiVehicle` (`Turn`, `TurnName`, `VehicleNumber`, `TaxiGroupId`) VALUES
    (201, 'OT-201', 'WP CBB-1101', 1),
    (202, 'OT-202', 'WP CBF-2202', 2),
    (203, 'OT-203', 'WP ND-3303',  3),
    (204, 'OT-204', 'WP CBK-4404', 4),
    (205, 'OT-205', 'WP CBL-5505', 5);

-- ---------------------------------------------------------------------------
-- 11. tblCurrentDriver (5 rows)
-- ---------------------------------------------------------------------------
INSERT INTO `tblCurrentDriver` (`turnId`, `driverId`, `currentTimeStamp`, `VRC`) VALUES
    (101, 'DRV001', '2026-12-10 08:05:00', 5),
    (102, 'DRV002', '2026-12-10 08:20:00', 4),
    (103, 'DRV003', '2026-12-10 08:35:00', 6),
    (104, 'DRV004', '2026-12-10 09:05:00', 7),
    (105, 'DRV005', '2026-12-10 09:15:00', 2);

-- ---------------------------------------------------------------------------
-- 12. SlotsTB (5 rows)
-- ---------------------------------------------------------------------------
INSERT IGNORE INTO `SlotsTB` (
    `SLOTID`, `PLCMemoryWord`, `PLCBit`, `RFIDID`, `SuperTaxiGroupID`, `SLOT_Description`,
    `Veh_IN_OUT`, `Veh_IN_Time`, `Veh_OUT_Time`, `Validate`, `ValidateTime`,
    `TurnNumber`, `VehicleNumber`, `Billissued`, `BillNumber`
) VALUES
    (1, 100, 0, 5001, 1, 'Arrival Gate Bay 1', 1, '2026-12-10 08:00:00', NULL,                  1, '2026-12-10 08:02:00', 'T-101', 'WP CAB-4821', 1, '10001'),
    (2, 100, 1, 5002, 2, 'Arrival Gate Bay 2', 1, '2026-12-10 08:15:00', NULL,                  1, '2026-12-10 08:17:00', 'T-102', 'WP CAE-9034', 1, '10002'),
    (3, 100, 2, 5003, 3, 'Arrival Gate Bay 3', 1, '2026-12-10 08:30:00', NULL,                  1, '2026-12-10 08:33:00', 'T-103', 'WP KQ-7712',  1, '10003'),
    (4, 100, 3, 5004, 4, 'VIP Lounge Bay 4',   1, '2026-12-10 09:00:00', NULL,                  1, '2026-12-10 09:02:00', 'T-104', 'WP CBJ-2210', 1, '10004'),
    (5, 100, 4, 5005, 5, 'Departure Curb Bay 5',0,'2026-12-10 07:40:00', '2026-12-10 08:50:00', 1, '2026-12-10 07:45:00', 'T-105', 'WP PH-5540',  0, NULL);

-- ---------------------------------------------------------------------------
-- 13. RFID_Slot (5 rows)
-- ---------------------------------------------------------------------------
INSERT INTO `RFID_Slot` (`RecordID`, `SlotID`, `DateTime`, `Turn`) VALUES
    (1, 1, '2026-12-10 08:00:12', 101),
    (2, 2, '2026-12-10 08:15:24', 102),
    (3, 3, '2026-12-10 08:30:05', 103),
    (4, 4, '2026-12-10 09:00:40', 104),
    (5, 5, '2026-12-10 09:12:18', 105);

-- ---------------------------------------------------------------------------
-- 14. tblLEDPanel (5 rows)
-- ---------------------------------------------------------------------------
INSERT INTO `tblLEDPanel` (`ipaddress`, `slotId`, `panelText`, `DefaultText`, `panelTextType`) VALUES
    ('192.168.10.21', 1, 'BAY 1 - WP CAB-4821 READY', 'AIRPORT TAXI BAY 1', TRUE),
    ('192.168.10.22', 2, 'BAY 2 - WP CAE-9034 READY', 'AIRPORT TAXI BAY 2', TRUE),
    ('192.168.10.23', 3, 'BAY 3 - WP KQ-7712 READY',  'AIRPORT TAXI BAY 3', TRUE),
    ('192.168.10.24', 4, 'VIP BAY 4 - WP CBJ-2210',   'VIP TAXI BAY 4',     TRUE),
    ('192.168.10.25', 5, 'BAY 5 - AVAILABLE',         'AIRPORT TAXI BAY 5', FALSE);

-- ---------------------------------------------------------------------------
-- 15. QueueTable (5 rows)
-- ---------------------------------------------------------------------------
INSERT INTO `QueueTable` (`runningQueue`, `pendingQueue`, `thirdQueue`) VALUES
    (101, 102, 103),
    (102, 103, 104),
    (103, 104, 105),
    (104, 105, 201),
    (105, 201, 202);

-- ---------------------------------------------------------------------------
-- 16. Activation_log (5 rows)
-- ---------------------------------------------------------------------------
INSERT INTO `Activation_log` (`Turn`, `Date`, `Time`, `Method`, `Cycle`, `Opartor`) VALUES
    (101, '2026-12-10', '08:00:00', 'RFID',   1, 'operator1'),
    (102, '2026-12-10', '08:15:00', 'RFID',   1, 'operator1'),
    (103, '2026-12-10', '08:30:00', 'MANUAL', 1, 'operator2'),
    (104, '2026-12-10', '09:00:00', 'RFID',   2, 'operator2'),
    (105, '2026-12-10', '09:15:00', 'MANUAL', 2, 'supervisor');

-- ---------------------------------------------------------------------------
-- 17. BillDetail (5 rows) — inserted before Pasenger (FK target)
-- ---------------------------------------------------------------------------
INSERT IGNORE INTO `BillDetail` (
    `refNo`, `price`, `operator`, `extMiles`, `extDrops`, `actype`, `DesNO`,
    `btime`, `bdate`, `BillType`, `turn`, `CancelState`, `NoOfPassenger`,
    `NoOfBages`, `Remarks`, `capasity`
) VALUES
    (10001,  4800.0000, 'operator1', 0.0, 0, 'AC',     'DES01', '08:10:00.000000', '2026-12-10', 'CASH',    101, 'N', 2, '2 Suitcases', 'Flight UL-226',      '4 Pax'),
    (10002,  3200.0000, 'operator1', 2.5, 1, 'AC',     'DES02', '08:25:00.000000', '2026-12-10', 'CARD',    102, 'N', 2, '1 Suitcase',  'Hotel drop-off',     '3 Pax'),
    (10003,  8900.0000, 'operator2', 0.0, 0, 'AC',     'DES03', '08:45:00.000000', '2026-12-10', 'CASH',    103, 'N', 5, '5 Suitcases', 'Family transfer',    '8 Pax'),
    (10004, 15500.0000, 'operator2', 5.0, 1, 'AC',     'DES04', '09:15:00.000000', '2026-12-10', 'VOUCHER', 104, 'N', 3, '3 Suitcases', 'Corporate VIP',      '5 Pax'),
    (10005, 16800.0000, 'operator1', 0.0, 0, 'NON-AC', 'DES05', '09:30:00.000000', '2026-12-10', 'CASH',    105, 'Y', 2, '2 Bags',      'Passenger cancelled','4 Pax');

-- ---------------------------------------------------------------------------
-- 18. Pasenger (5 rows) — references BillDetail(refNo)
-- ---------------------------------------------------------------------------
INSERT INTO `Pasenger` (`P1Name`, `P2Name`, `P3Name`, `Id1`, `Id2`, `Id3`, `refNo`) VALUES
    ('John Smith',      'Mary Smith',      'N/A',             'P8812341', 'P8812342', 'N/A',      10001),
    ('Amaya Fernando',  'Kavinda Fernando','N/A',             '956123456V','941122334V','N/A',    10002),
    ('Hans Mueller',    'Anna Mueller',    'Lukas Mueller',   'C01X2345', 'C01X2346', 'C01X2347', 10003),
    ('Kasun Silva',     'Dilshan Perera',  'N/A',             '198812304567','199011223344','N/A',10004),
    ('Priya Nair',      'Arjun Nair',      'N/A',             'Z4455661', 'Z4455662', 'N/A',      10005);

-- ---------------------------------------------------------------------------
-- 19. CancelBill (5 rows)
-- ---------------------------------------------------------------------------
INSERT INTO `CancelBill` (`refNo`, `userId`, `reason`, `ApprovedBy`) VALUES
    (10005, 'operator1', 'Passenger changed travel plan',       'supervisor'),
    (10002, 'operator1', 'Duplicate print request',             'supervisor'),
    (10001, 'operator2', 'Wrong destination selected initially','admin'),
    (10003, 'operator2', 'Vehicle swapped due to luggage size', 'supervisor'),
    (10004, 'operator1', 'Voucher number updated',              'admin');

-- ---------------------------------------------------------------------------
-- 20. PrintQueue (5 rows)
-- ---------------------------------------------------------------------------
INSERT INTO `PrintQueue` (
    `price`, `destination`, `ext_miles`, `Nopax`, `extradrops`, `bagages`, `strdate`,
    `Vnmber`, `driver`, `uname`, `pass1`, `pass2`, `pass3`, `turnno`, `refno`, `ac`, `capasity`
) VALUES
    ( 4800.0, 'Colombo Fort',      0.0, 2, 0, 2, '2026-12-10 08:10', 'WP CAB-4821', 'Kamal Perera',     'operator1', 'John Smith',     'Mary Smith',      NULL,            'T-101', 10001, 'AC',     '4 Pax'),
    ( 3200.0, 'Negombo Beach',     2.5, 2, 1, 1, '2026-12-10 08:25', 'WP CAE-9034', 'Nimal Silva',      'operator1', 'Amaya Fernando', 'Kavinda Fernando',NULL,            'T-102', 10002, 'AC',     '3 Pax'),
    ( 8900.0, 'Kalutara South',    0.0, 5, 0, 5, '2026-12-10 08:45', 'WP KQ-7712',  'Saman Kumara',     'operator2', 'Hans Mueller',   'Anna Mueller',    'Lukas Mueller', 'T-103', 10003, 'AC',     '8 Pax'),
    (15500.0, 'Kandy City Center', 5.0, 3, 1, 3, '2026-12-10 09:15', 'WP CBJ-2210', 'Ruwan Fernando',   'operator2', 'Kasun Silva',    'Dilshan Perera',  NULL,            'T-104', 10004, 'AC',     '5 Pax'),
    (16800.0, 'Galle Fort',        0.0, 2, 0, 2, '2026-12-10 09:30', 'WP PH-5540',  'Dinesh Rajapaksa', 'operator1', 'Priya Nair',     'Arjun Nair',      NULL,            'T-105', 10005, 'NON-AC', '4 Pax');

-- ---------------------------------------------------------------------------
-- 21. TaxiComplaint_table (5 rows) — references Vehicle(turn)
-- ---------------------------------------------------------------------------
INSERT IGNORE INTO `TaxiComplaint_table` (`turn`, `turnName`, `Date`, `Time`, `ComplaintDetail`, `Comments`, `ASAEPF`) VALUES
    (101, 'T-101', '2026-12-01', '14:20:00', 'Delayed pickup by 10 minutes',   'Driver warned and resolved',    10245),
    (102, 'T-102', '2026-12-03', '16:05:00', 'AC cooling was low',             'AC serviced next day',          10246),
    (103, 'T-103', '2026-12-05', '11:40:00', 'Luggage handling feedback',      'No damage, noted',              10247),
    (104, 'T-104', '2026-12-07', '19:10:00', 'Requested alternate highway',    'Explained standard tariff',     10248),
    (105, 'T-105', '2026-12-09', '09:50:00', 'Left item check after drop-off', 'Item returned to passenger',    10249);

-- ---------------------------------------------------------------------------
-- 22. Month_Income (5 rows)
-- ---------------------------------------------------------------------------
INSERT INTO `Month_Income` (`Turn`, `Price`) VALUES
    (101, 185000.0),
    (102, 142000.0),
    (103, 245000.0),
    (104, 290000.0),
    (105,  98000.0);

-- ---------------------------------------------------------------------------
-- 23. MonthlyIncome (5 rows)
-- ---------------------------------------------------------------------------
INSERT INTO `MonthlyIncome` (`Value`) VALUES
    (185000.0),
    (142000.0),
    (245000.0),
    (290000.0),
    ( 98000.0);

-- ---------------------------------------------------------------------------
-- 24. temp_vehicle (5 rows) — note exact column name `TurnName ` with trailing space
-- ---------------------------------------------------------------------------
INSERT INTO `temp_vehicle` (`TurnName `, `Income`) VALUES
    ('T-101', 185000.0),
    ('T-102', 142000.0),
    ('T-103', 245000.0),
    ('T-104', 290000.0),
    ('T-105',  98000.0);

-- ---------------------------------------------------------------------------
-- 25. Trigger_tb (5 rows)
-- ---------------------------------------------------------------------------
INSERT INTO `Trigger_tb` (`Date`, `Time`, `User`, `SUSR`) VALUES
    ('2026-12-10', '08:01:00', 'operator1',  'BILL_CREATED:10001'),
    ('2026-12-10', '08:26:00', 'operator1',  'BILL_CREATED:10002'),
    ('2026-12-10', '08:46:00', 'operator2',  'BILL_CREATED:10003'),
    ('2026-12-10', '09:16:00', 'operator2',  'BILL_CREATED:10004'),
    ('2026-12-10', '09:35:00', 'supervisor', 'BILL_CANCELLED:10005');

-- ---------------------------------------------------------------------------
-- 26. user_account (5 staff + 5 drivers linked by Driver.driverID)
-- Seed passwords are stored as PBKDF2-SHA256 hashes (auto-upgraded to Argon2id/bcrypt on login):
--   admin: admin123 | supervisor: super123 | operator1/2: oper123 | auditor: audit123 | DRV001-DRV005: driver123
-- ---------------------------------------------------------------------------
INSERT INTO `user_account` (`username`, `password`, `accesslevel`) VALUES
    ('admin',      'pbkdf2_sha256$100000$metergo_adm_salt_01$5e1065121d80ea5ac2f979576ea6c20c421389a1690b971c39ec5e5a8f896111', 'ADMIN'),
    ('supervisor', 'pbkdf2_sha256$100000$metergo_sup_salt_01$b6430adea132f6ff28151f85edd7fa9727de7e266d07980d4e69f30c9661f7ee', 'SUPERVISOR'),
    ('operator1',  'pbkdf2_sha256$100000$metergo_opr_salt_01$ea0dacf98afc18faf4a889fe961030b73c6c862e189112440cb92e9828b01c67', 'OPERATOR'),
    ('operator2',  'pbkdf2_sha256$100000$metergo_opr_salt_01$ea0dacf98afc18faf4a889fe961030b73c6c862e189112440cb92e9828b01c67', 'OPERATOR'),
    ('auditor',    'pbkdf2_sha256$100000$metergo_aud_salt_01$59dfcf11da4378f96f838d958f03a5c148417569cbcdacfa327641633f59244d', 'VIEWER'),
    ('DRV001',     'pbkdf2_sha256$100000$metergo_drv_salt_01$8793327dd386a3992a9e3d7fb0114e03f02b5f72c7b623727f5357665ac10ab2', 'DRIVER'),
    ('DRV002',     'pbkdf2_sha256$100000$metergo_drv_salt_01$8793327dd386a3992a9e3d7fb0114e03f02b5f72c7b623727f5357665ac10ab2', 'DRIVER'),
    ('DRV003',     'pbkdf2_sha256$100000$metergo_drv_salt_01$8793327dd386a3992a9e3d7fb0114e03f02b5f72c7b623727f5357665ac10ab2', 'DRIVER'),
    ('DRV004',     'pbkdf2_sha256$100000$metergo_drv_salt_01$8793327dd386a3992a9e3d7fb0114e03f02b5f72c7b623727f5357665ac10ab2', 'DRIVER'),
    ('DRV005',     'pbkdf2_sha256$100000$metergo_drv_salt_01$8793327dd386a3992a9e3d7fb0114e03f02b5f72c7b623727f5357665ac10ab2', 'DRIVER');
