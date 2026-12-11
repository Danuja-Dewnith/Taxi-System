<?php

declare(strict_types=1);

/**
 * One-time security migration: hashes any plaintext or legacy PBKDF2 passwords
 * in `user_account` into strong Argon2id / bcrypt hashes via QueryBuilder (no raw SQL).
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

$accounts = App\Models\UserAccount::allAccounts();
$upgraded = 0;
$skipped = 0;

foreach ($accounts as $row) {
    $username = (string) ($row['username'] ?? '');
    $accessLevel = (string) ($row['accesslevel'] ?? '');
    $stored = (string) ($row['password'] ?? '');

    if ($username === '' || $stored === '') {
        continue;
    }

    // Already Argon2id or bcrypt?
    if (preg_match('/^\$(2[aby]|argon2id?)\$/', $stored) === 1) {
        $skipped++;
        continue;
    }

    // PBKDF2 hashes cannot be reversed without the plaintext password; they upgrade automatically on next login.
    if (strpos($stored, 'pbkdf2_sha256$') === 0) {
        echo "  [AUTO-ON-LOGIN] {$username} ({$accessLevel}) already hashed with PBKDF2-SHA256 (will upgrade to Argon2id/bcrypt on login)\n";
        $skipped++;
        continue;
    }

    // Plaintext password -> hash immediately
    $newHash = Core\Security::hashPassword($stored);
    App\Models\UserAccount::updatePasswordHash($username, $accessLevel, $newHash);
    echo "  [HASHED] {$username} ({$accessLevel})\n";
    $upgraded++;
}

echo "\nDone. Upgraded {$upgraded} plaintext account(s), skipped {$skipped} already-hashed account(s).\n";
