<?php

declare(strict_types=1);

/**
 * Generate a PHP password_hash() value for inserting accounts in MySQL Workbench.
 * Usage: php scripts/hash-password.php "YourPasswordHere"
 */
$password = $argv[1] ?? '';
if ($password === '') {
    fwrite(STDERR, "Usage: php scripts/hash-password.php \"YourPasswordHere\"\n");
    exit(1);
}

echo password_hash($password, PASSWORD_BCRYPT, ['cost' => 12]) . PHP_EOL;
