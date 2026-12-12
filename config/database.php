<?php

declare(strict_types=1);

$envValue = static function (array $keys, string $default = ''): string {
    foreach ($keys as $key) {
        $val = getenv($key);
        if ($val !== false) {
            return (string) $val;
        }
    }
    return $default;
};

$config = [
    'driver' => 'mysql',
    'host' => $envValue(['DB_HOST'], '127.0.0.1') ?: '127.0.0.1',
    'port' => (int) ($envValue(['DB_PORT'], '3306') ?: '3306'),
    'database' => $envValue(['DB_NAME', 'DB_DATABASE'], 'taxi_system') ?: 'taxi_system',
    'charset' => 'utf8mb4',
    'username' => $envValue(['DB_USER', 'DB_USERNAME'], 'root') ?: 'root',
    'password' => $envValue(['DB_PASS', 'DB_PASSWORD'], ''),
];

// Optional: config/database.local.php (gitignored) can also override .env values.
$localConfigFile = __DIR__ . '/database.local.php';
if (is_file($localConfigFile)) {
    $localConfig = require $localConfigFile;
    if (is_array($localConfig)) {
        $config = array_merge($config, $localConfig);
    }
}

return $config;
