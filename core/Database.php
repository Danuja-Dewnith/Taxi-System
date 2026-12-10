<?php

declare(strict_types=1);

namespace Core;

use PDO;
use PDOException;

class Database
{
    private static ?PDO $connection = null;
    private static bool $attempted = false;
    private static ?string $lastError = null;

    public static function connection(): ?PDO
    {
        if (self::$attempted) {
            return self::$connection;
        }

        self::$attempted = true;
        $config = require dirname(__DIR__) . '/config/database.php';

        $dsn = sprintf(
            '%s:host=%s;port=%d;dbname=%s;charset=%s',
            $config['driver'],
            $config['host'],
            $config['port'],
            $config['database'],
            $config['charset']
        );

        try {
            self::$connection = new PDO(
                $dsn,
                (string) $config['username'],
                (string) $config['password'],
                [
                    PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
                    PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
                    PDO::ATTR_EMULATE_PREPARES => false,
                ]
            );
        } catch (PDOException $exception) {
            self::$lastError = $exception->getMessage();
            self::$connection = null;
        }

        return self::$connection;
    }

    public static function lastError(): ?string
    {
        return self::$lastError;
    }
}
