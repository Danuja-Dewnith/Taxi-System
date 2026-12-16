<?php

declare(strict_types=1);

/**
 * Generate a salted SHA-512 (crypt $6$) password hash for inserting accounts in MySQL Workbench.
 * Usage: php scripts/hash-password.php "YourPasswordHere"
 */
$password = $argv[1] ?? '';
if ($password === '') {
    fwrite(STDERR, "Usage: php scripts/hash-password.php \"YourPasswordHere\"\n");
    exit(1);
}

require dirname(__DIR__) . '/core/Security.php';
echo Core\Security::hashPassword($password) . PHP_EOL;
