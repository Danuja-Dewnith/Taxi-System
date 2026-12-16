<?php

declare(strict_types=1);

/**
 * Start the built-in PHP development server using APP_HOST and APP_PORT from .env.
 * Usage: php scripts/serve.php
 */

$root = dirname(__DIR__);
require_once $root . '/core/Env.php';
Core\Env::load($root . '/.env');

$host = trim((string) (getenv('APP_HOST') ?: '127.0.0.1'));
$port = (int) (getenv('APP_PORT') ?: 8000);
if ($port < 1 || $port > 65535) {
    $port = 8000;
}

$address = $host . ':' . $port;
$publicDir = $root . DIRECTORY_SEPARATOR . 'public';
$router = $publicDir . DIRECTORY_SEPARATOR . 'index.php';

echo "Starting AASL Taxi Go on http://{$address}/\n";
echo "Press Ctrl+C to stop.\n";

$cmd = sprintf(
    '%s -S %s -t %s %s',
    escapeshellarg(PHP_BINARY),
    escapeshellarg($address),
    escapeshellarg($publicDir),
    escapeshellarg($router)
);

passthru($cmd, $exitCode);
exit((int) $exitCode);
