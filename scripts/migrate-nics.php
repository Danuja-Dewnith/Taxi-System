<?php

declare(strict_types=1);

/**
 * One-time security migration: hashes all plaintext NIC/Passport values in the
 * existing `owner.nic_number`, `driver.nic_number`, `payments.payer_nic`, and
 * `passenger.nic_number` columns (NO new columns added) into the packed format
 * `<masked>$<128-char-HMAC-SHA-512>` (e.g. `********4512$a94f3c...`).
 *
 * Also replaces any `user_account.username` that still holds a plaintext NIC
 * with a non-sensitive account ID (`OWN-00001` / `DRV-00001`), keeping the
 * password hash intact so drivers/owners can still sign in using their NIC.
 *
 * Prerequisites:
 *   1. Set `NIC_HASH_KEY` (64 random hex chars) in `.env`
 *   2. Run `database/migrations/013_hash_nic_columns.sql` (widens existing columns to VARCHAR(160))
 *
 * Run: php scripts/migrate-nics.php
 */

$rootDir = dirname(__DIR__);
spl_autoload_register(static function (string $class) use ($rootDir): void {
    $prefixes = [
        'App\\' => $rootDir . '/app/',
        'Core\\' => $rootDir . '/core/',
    ];
    foreach ($prefixes as $prefix => $baseDir) {
        if (strpos($class, $prefix) === 0) {
            $file = $baseDir . str_replace('\\', '/', substr($class, strlen($prefix))) . '.php';
            if (is_file($file)) {
                require $file;
            }
            return;
        }
    }
});

Core\Env::load($rootDir . '/.env');
$appConfig = require $rootDir . '/config/app.php';
Core\Security::setNicHashKey((string) ($appConfig['nic_hash_key'] ?? ''));

try {
    Core\Security::hashNic('199000000000');
} catch (RuntimeException $e) {
    fwrite(STDERR, "[FAILED] {$e->getMessage()}\n");
    exit(1);
}

$pdo = Core\Database::connection();
if ($pdo === null) {
    fwrite(STDERR, "[FAILED] Database connection unavailable: " . (Core\Database::lastError() ?? 'unknown') . PHP_EOL);
    exit(1);
}

// Verify existing NIC columns have been widened to hold packed `<mask>$<128-hex>` values (>= 150 chars).
$requiredSchema = [
    ['table' => 'owner',     'nic' => 'nic_number'],
    ['table' => 'driver',    'nic' => 'nic_number'],
    ['table' => 'payments',  'nic' => 'payer_nic'],
    ['table' => 'passenger', 'nic' => 'nic_number'],
];

$colCheckStmt = $pdo->prepare(
    'SELECT CHARACTER_MAXIMUM_LENGTH
     FROM information_schema.COLUMNS
     WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ? AND COLUMN_NAME = ?'
);

foreach ($requiredSchema as $spec) {
    $colCheckStmt->execute([$spec['table'], $spec['nic']]);
    $maxLen = (int) ($colCheckStmt->fetchColumn() ?: 0);

    if ($maxLen < 150) {
        fwrite(
            STDERR,
            "[FAILED] Column `{$spec['table']}.{$spec['nic']}` is currently VARCHAR({$maxLen}), which is too short for HMAC-SHA-512. "
            . "Please run `database/migrations/013_hash_nic_columns.sql` first.\n"
        );
        exit(1);
    }
}

$stats = [
    'owner_hashed' => 0,
    'owner_skipped' => 0,
    'driver_hashed' => 0,
    'driver_skipped' => 0,
    'payments_hashed' => 0,
    'payments_skipped' => 0,
    'passenger_hashed' => 0,
    'passenger_skipped' => 0,
    'usernames_cleaned' => 0,
];

$migrateTable = static function (
    PDO $pdo,
    string $table,
    string $pkCol,
    string $nicCol,
    string $statPrefix
) use (&$stats): array {
    $plainById = [];
    $rows = $pdo->query("SELECT `{$pkCol}`, `{$nicCol}` FROM `{$table}` ORDER BY `{$pkCol}` ASC")
        ->fetchAll(PDO::FETCH_ASSOC);

    $update = $pdo->prepare("UPDATE `{$table}` SET `{$nicCol}` = ? WHERE `{$pkCol}` = ?");

    foreach ($rows as $row) {
        $id = (int) ($row[$pkCol] ?? 0);
        $raw = trim((string) ($row[$nicCol] ?? ''));

        if ($id <= 0 || $raw === '' || Core\Security::isHashedNic($raw)) {
            $stats[$statPrefix . '_skipped']++;
            continue;
        }

        $plainById[$id] = Core\Security::normalizeNic($raw);
        $protected = Core\Security::hashNic($raw);
        $masked = Core\Security::displayNic($protected);

        $update->execute([$protected, $id]);
        $stats[$statPrefix . '_hashed']++;
        echo "  [HASHED] {$table}#{$id} -> {$masked}\n";
    }

    return $plainById;
};

echo "Starting keyed HMAC-SHA-512 NIC migration (existing columns only)...\n";

$pdo->beginTransaction();
try {
    $ownerPlains = $migrateTable($pdo, 'owner', 'owner_id', 'nic_number', 'owner');
    $driverPlains = $migrateTable($pdo, 'driver', 'driver_id', 'nic_number', 'driver');
    $migrateTable($pdo, 'payments', 'payment_id', 'payer_nic', 'payments');
    $migrateTable($pdo, 'passenger', 'passenger_id', 'nic_number', 'passenger');

    // Replace any plaintext NIC usernames in `user_account` with non-sensitive OWN-00001 / DRV-00001 IDs.
    $accounts = $pdo->query(
        'SELECT `user_id`, `username`, `access_level`, `owner_id`, `driver_id` FROM `user_account` ORDER BY `user_id` ASC'
    )->fetchAll(PDO::FETCH_ASSOC);

    $updateUser = $pdo->prepare('UPDATE `user_account` SET `username` = ? WHERE `user_id` = ?');

    foreach ($accounts as $acc) {
        $userId = (int) ($acc['user_id'] ?? 0);
        $username = trim((string) ($acc['username'] ?? ''));
        $level = strtoupper(trim((string) ($acc['access_level'] ?? '')));
        $ownerId = (int) ($acc['owner_id'] ?? 0);
        $driverId = (int) ($acc['driver_id'] ?? 0);

        if ($userId <= 0 || $username === '') {
            continue;
        }

        $normUser = Core\Security::normalizeNic($username);
        $strippedPrefix = preg_replace('/^(?:OWN|DRV)/', '', $normUser) ?? $normUser;

        $isOwnerPlain = $ownerId > 0 && isset($ownerPlains[$ownerId])
            && ($normUser === $ownerPlains[$ownerId] || $strippedPrefix === $ownerPlains[$ownerId]);
        $isDriverPlain = $driverId > 0 && isset($driverPlains[$driverId])
            && ($normUser === $driverPlains[$driverId] || $strippedPrefix === $driverPlains[$driverId]);
        $looksLikePlainNic = Core\Security::looksLikeNic($username)
            || (preg_match('/^(?:OWN|DRV)[-_]?(\d{9}[VX]|\d{12})$/i', $username) === 1);

        if (!$isOwnerPlain && !$isDriverPlain && !$looksLikePlainNic) {
            continue;
        }

        $prefix = $level === 'OWNER' ? 'OWN' : 'DRV';
        $entityId = $level === 'OWNER' ? ($ownerId > 0 ? $ownerId : $userId) : ($driverId > 0 ? $driverId : $userId);
        $newUsername = App\Models\UserAccount::resolveInitialUsernameById($entityId, $prefix, $userId);

        $updateUser->execute([$newUsername, $userId]);
        $stats['usernames_cleaned']++;
        echo "  [USERNAME] user_account#{$userId} ({$level}) -> {$newUsername}\n";
    }

    $pdo->commit();
} catch (Throwable $e) {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }
    fwrite(STDERR, "[FAILED] Migration rolled back: {$e->getMessage()}\n");
    exit(1);
}

echo "\nDone!\n";
echo "  owner:        {$stats['owner_hashed']} hashed, {$stats['owner_skipped']} skipped\n";
echo "  driver:       {$stats['driver_hashed']} hashed, {$stats['driver_skipped']} skipped\n";
echo "  payments:     {$stats['payments_hashed']} hashed, {$stats['payments_skipped']} skipped\n";
echo "  passenger:    {$stats['passenger_hashed']} hashed, {$stats['passenger_skipped']} skipped\n";
echo "  user_account: {$stats['usernames_cleaned']} plaintext-NIC username(s) replaced\n";
