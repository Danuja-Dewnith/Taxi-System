<?php

declare(strict_types=1);

$config = [
    'name' => 'Taxi System',
    'env' => getenv('APP_ENV') ?: 'development',
    'debug' => (getenv('APP_DEBUG') ?: 'true') === 'true',
    'timezone' => getenv('APP_TIMEZONE') ?: 'Asia/Colombo',
    'currency' => 'LKR',
];

$localConfigFile = __DIR__ . '/app.local.php';
if (is_file($localConfigFile)) {
    $localConfig = require $localConfigFile;
    if (is_array($localConfig)) {
        $config = array_merge($config, $localConfig);
    }
}

return $config;
