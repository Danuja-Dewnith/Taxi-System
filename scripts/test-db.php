<?php

declare(strict_types=1);

/**
 * Quick CLI check for your .env -> MySQL Workbench database connection.
 * Run: php scripts/test-db.php
 */

$rootDir = dirname(__DIR__);
require $rootDir . '/core/Env.php';
require $rootDir . '/core/Database.php';
require $rootDir . '/core/Security.php';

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

echo '  Tables found: ' . ($tables === [] ? '(none — import database/taxi_f_setup.sql in MySQL Workbench or CLI)' : implode(', ', $tables)) . "\n";

$expected = [
    'owner',
    'driver',
    'vehicle_type',
    'turn',
    'vehicle',
    'vehicle_run_cycle',
    'user_account',
    'admin_user_account',
    'destination',
    'billdetail',
    'passenger',
    'cancelbill',
    'payments',
    'activation_log',
    'month_income',
    'monthlyincome',
    'taxicomplaint_table',
    'user_activity_log',
    'shift_type',
    'shift_sale',
    'shift_operator',
    'settings',
];
$lowerTables = array_map('strtolower', $tables);
$missing = array_values(array_diff($expected, $lowerTables));
if ($missing !== []) {
    echo '  Missing tables: ' . implode(', ', $missing) . "\n";
    echo "  Run database/taxi_f_setup.sql (fresh) or pending scripts in database/migrations/.\n";
    exit(2);
}

echo "  All required tables are present (" . count($tables) . " total tables).\n";

// Verify NIC columns are widened to hold packed HMAC-SHA-512 values (migration 013).
$nicColumns = [
    ['table' => 'owner',     'column' => 'nic_number'],
    ['table' => 'driver',    'column' => 'nic_number'],
    ['table' => 'payments',  'column' => 'payer_nic'],
    ['table' => 'passenger', 'column' => 'nic_number'],
];
$colStmt = $pdo->prepare(
    'SELECT CHARACTER_MAXIMUM_LENGTH
     FROM information_schema.COLUMNS
     WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ? AND COLUMN_NAME = ?'
);
$narrowCols = [];
foreach ($nicColumns as $spec) {
    $colStmt->execute([$spec['table'], $spec['column']]);
    $maxLen = (int) ($colStmt->fetchColumn() ?: 0);
    if ($maxLen < 150) {
        $narrowCols[] = "{$spec['table']}.{$spec['column']} (VARCHAR({$maxLen}))";
    }
}
if ($narrowCols !== []) {
    echo '  [WARN] NIC column(s) too short for HMAC-SHA-512: ' . implode(', ', $narrowCols) . "\n";
    echo "         Run database/migrations/013_hash_nic_columns.sql first.\n";
} else {
    echo "  NIC columns are ready for HMAC-SHA-512 hashing (VARCHAR(160)).\n";
}

// Check NIC_HASH_KEY presence and whether any NIC values are still plaintext.
$nicKey = trim((string) (getenv('NIC_HASH_KEY') ?: ''));
if (strlen($nicKey) < 16) {
    echo "  [WARN] NIC_HASH_KEY is missing or too short in .env (set 64 random hex chars before running scripts/migrate-nics.php).\n";
} else {
    echo "  NIC_HASH_KEY is configured.\n";
}

$plainCount = 0;
foreach ($nicColumns as $spec) {
    $rows = $pdo->query("SELECT `{$spec['column']}` FROM `{$spec['table']}`")->fetchAll(PDO::FETCH_COLUMN);
    foreach ($rows as $val) {
        $raw = trim((string) ($val ?? ''));
        if ($raw !== '' && !Core\Security::isHashedNic($raw)) {
            $plainCount++;
        }
    }
}
if ($plainCount > 0) {
    echo "  [WARN] Found {$plainCount} unhashed NIC row(s). Run: php scripts/migrate-nics.php\n";
} else {
    echo "  All populated NIC rows are HMAC-SHA-512 hashed.\n";
}

exit(0);
