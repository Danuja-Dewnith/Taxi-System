<?php

declare(strict_types=1);

// Allow PHP's built-in server to serve existing non-dotfile static assets inside public/.
if (PHP_SAPI === 'cli-server') {
    $staticPath = parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH);
    if (is_string($staticPath) && $staticPath !== '/') {
        $realStatic = realpath(__DIR__ . rawurldecode($staticPath));
        $publicRoot = realpath(__DIR__);
        if (
            $realStatic !== false
            && $publicRoot !== false
            && strpos($realStatic, $publicRoot . DIRECTORY_SEPARATOR) === 0
            && is_file($realStatic)
            && strpos(basename($realStatic), '.') !== 0
            && strtolower(pathinfo($realStatic, PATHINFO_EXTENSION)) !== 'php'
        ) {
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

// Load .env variables and app config before starting session/headers.
Core\Env::load($rootDir . '/.env');
$appConfig = require $rootDir . '/config/app.php';

// Configure trusted reverse proxies, NIC HMAC key, start hardened session, register live revocation validator, and send headers.
Core\Security::setTrustedProxies(is_array($appConfig['trusted_proxies'] ?? null) ? $appConfig['trusted_proxies'] : []);
Core\Security::setNicHashKey((string) ($appConfig['nic_hash_key'] ?? ''));
Core\Security::startHardenedSession();
Core\Security::setSessionValidator([App\Services\AuthService::class, 'isSessionAccountActive']);
Core\Security::sendSecurityHeaders();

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
