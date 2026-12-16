USE `taxi_f`;

-- Adds the 5 sample destinations (safe to run more than once).
INSERT INTO `Destination` (`desNO`, `name`, `price`, `acprice`, `desttype`, `names`, `namet`)
SELECT v.desNO, v.name, v.price, v.acprice, v.desttype, v.names, v.namet
FROM (
    SELECT 'DES01' AS desNO, 'Colombo Fort' AS name, 4200.0000 AS price, 4800.0000 AS acprice, 'CITY' AS desttype, 'Colombo Fort (SI)' AS names, 'Colombo Fort (TA)' AS namet
    UNION ALL SELECT 'DES02', 'Negombo Beach',      2500.0000,  3200.0000, 'TOWN', 'Negombo (SI)',  'Negombo (TA)'
    UNION ALL SELECT 'DES03', 'Kalutara South',     7800.0000,  8900.0000, 'LONG', 'Kalutara (SI)', 'Kalutara (TA)'
    UNION ALL SELECT 'DES04', 'Kandy City Center', 13500.0000, 15500.0000, 'LONG', 'Kandy (SI)',    'Kandy (TA)'
    UNION ALL SELECT 'DES05', 'Galle Fort',        16800.0000, 19200.0000, 'LONG', 'Galle (SI)',    'Galle (TA)'
) v
WHERE NOT EXISTS (SELECT 1 FROM `Destination` d WHERE d.desNO = v.desNO);

SELECT desNO, name, price, acprice FROM `Destination`;
