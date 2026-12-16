<?php

declare(strict_types=1);

/**
 * One-time security migration: hashes any plaintext passwords in both
 * `admin_user_account` and `user_account` into salted SHA-512 (`$6$rounds=...`) hashes
 * via QueryBuilder (zero raw SQL).
 *
 * Run: php scripts/migrate-passwords.php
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

if (!App\Models\UserAccount::isAvailable()) {
    fwrite(STDERR, "[FAILED] Database connection unavailable: " . (Core\Database::lastError() ?? 'unknown') . PHP_EOL);
    exit(1);
}

$targets = [
    ['label' => 'admin_user_account', 'class' => App\Models\AdminUserAccount::class],
    ['label' => 'user_account',       'class' => App\Models\UserAccount::class],
];

$upgraded = 0;
$skipped = 0;

foreach ($targets as $target) {
    $modelClass = $target['class'];
    $accounts = $modelClass::allAccounts();

    foreach ($accounts as $row) {
        $userId = (int) ($row['user_id'] ?? 0);
        $username = (string) ($row['username'] ?? '');
        $accessLevel = (string) ($row['access_level'] ?? '');
        $stored = (string) ($row['password'] ?? '');

        if ($userId <= 0 || $username === '' || $stored === '') {
            continue;
        }

        if (strpos($stored, '$6$') === 0 && strlen($stored) >= 100) {
            $skipped++;
            continue;
        }

        if (strpos($stored, 'pbkdf2_sha256$') === 0 || preg_match('/^\$(2[aby]|argon2id?)\$/', $stored) === 1) {
            echo "  [AUTO-ON-LOGIN] {$target['label']}: {$username} ({$accessLevel}) will upgrade to SHA-512 on next login\n";
            $skipped++;
            continue;
        }

        $newHash = Core\Security::hashPassword($stored);
        $modelClass::updatePasswordHash($userId, $newHash);
        echo "  [HASHED] {$target['label']}: {$username} ({$accessLevel})\n";
        $upgraded++;
    }
}

echo "\nDone. Upgraded {$upgraded} plaintext account(s), skipped {$skipped} already-hashed account(s).\n";
