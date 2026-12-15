<?php

declare(strict_types=1);

/**
 * Quick CLI check for your .env -> MySQL Workbench database connection.
 * Run: php scripts/test-db.php
 */

$rootDir = dirname(__DIR__);
require $rootDir . '/core/Env.php';
require $rootDir . '/core/Database.php';

Core\Env::load($rootDir . '/.env');
$config = require $rootDir . '/config/database.php';

echo "Testing MySQL connection...\n";
echo "  Host:     {$config['host']}:{$config['port']}\n";
echo "  Database: {$config['database']}\n";
echo "  User:     {$config['username']}\n";
echo "  pdo_mysql:" . (extension_loaded('pdo_mysql') ? " loaded\n" : " MISSING (enable extension=pdo_mysql in php.ini)\n");

$pdo = Core\Database::connection();
if ($pdo === null) {
    echo "\n[FAILED] Could not connect to MySQL:\n  " . (Core\Database::lastError() ?? 'Unknown error') . "\n";
    exit(1);
}

echo "\n[OK] Connected to MySQL successfully!\n";

$tables = array_map(
    static fn(array $r): string => (string) $r[0],
    $pdo->query('SHOW TABLES')->fetchAll(PDO::FETCH_NUM)
);

echo '  Tables found: ' . ($tables === [] ? '(none — import database/schema.sql in MySQL Workbench)' : implode(', ', $tables)) . "\n";

$expected = [
    'owner',
    'driver',
    'vehicle_type',
    'turn',
    'vehicle',
    'user_account',
    'admin_user_account',
    'payments',
    'billdetail',
    'passenger',
    'activation_log',
    'user_activity_log',
];
$lowerTables = array_map('strtolower', $tables);
$missing = array_values(array_diff($expected, $lowerTables));
if ($missing !== []) {
    echo '  Missing core tables: ' . implode(', ', $missing) . "\n";
    exit(2);
}

echo "  All required core tables are present (" . count($tables) . " total tables).\n";
exit(0);
