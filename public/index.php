<?php

declare(strict_types=1);

// Allow PHP's built-in server to serve existing static files directly when used as a router script.
if (PHP_SAPI === 'cli-server') {
    $staticPath = parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH);
    if (is_string($staticPath) && $staticPath !== '/') {
        $realStatic = realpath(__DIR__ . rawurldecode($staticPath));
        if ($realStatic !== false && strpos($realStatic, __DIR__ . DIRECTORY_SEPARATOR) === 0 && is_file($realStatic)) {
            return false;
        }
    }
}

$rootDir = dirname(__DIR__);

// Lightweight PSR-4 autoloader (no Composer required yet).
spl_autoload_register(static function (string $class) use ($rootDir): void {
    $prefixes = [
        'App\\' => $rootDir . '/app/',
        'Core\\' => $rootDir . '/core/',
    ];

    foreach ($prefixes as $prefix => $baseDir) {
        if (strpos($class, $prefix) === 0) {
            $relativeClass = substr($class, strlen($prefix));
            $file = $baseDir . str_replace('\\', '/', $relativeClass) . '.php';
            if (is_file($file)) {
                require $file;
            }
            return;
        }
    }
});

// Load .env variables from project root before reading config files.
Core\Env::load($rootDir . '/.env');

// Start hardened session and send HTTP security headers.
Core\Security::startHardenedSession();
Core\Security::sendSecurityHeaders();

$appConfig = require $rootDir . '/config/app.php';

date_default_timezone_set((string) ($appConfig['timezone'] ?? 'UTC'));

if (!empty($appConfig['debug'])) {
    error_reporting(E_ALL);
    ini_set('display_errors', '1');
} else {
    error_reporting(0);
    ini_set('display_errors', '0');
}

if (PHP_SAPI === 'cli-server') {
    $basePath = '';
} else {
    $scriptDir = rawurldecode(str_replace('\\', '/', dirname((string) ($_SERVER['SCRIPT_NAME'] ?? '/index.php'))));
    $basePath = $scriptDir === '/' || $scriptDir === '.' ? '' : rtrim($scriptDir, '/');
}

$router = new Core\Router($appConfig, $basePath);

require $rootDir . '/routes/web.php';

$router->dispatch(
    (string) ($_SERVER['REQUEST_METHOD'] ?? 'GET'),
    (string) ($_SERVER['REQUEST_URI'] ?? '/')
);
