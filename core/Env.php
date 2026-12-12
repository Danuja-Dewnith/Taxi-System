<?php

declare(strict_types=1);

namespace Core;

/**
 * Lightweight zero-dependency .env file loader.
 */
class Env
{
    public static function load(string $filePath, bool $overwrite = false): void
    {
        if (!is_file($filePath) || !is_readable($filePath)) {
            return;
        }

        $lines = file($filePath, FILE_IGNORE_NEW_LINES);
        if ($lines === false) {
            return;
        }

        foreach ($lines as $line) {
            $trimmed = trim($line);
            if ($trimmed === '' || strpos($trimmed, '#') === 0) {
                continue;
            }

            if (strpos($trimmed, 'export ') === 0) {
                $trimmed = trim(substr($trimmed, 7));
            }

            $equalsPos = strpos($trimmed, '=');
            if ($equalsPos === false) {
                continue;
            }

            $key = trim(substr($trimmed, 0, $equalsPos));
            if ($key === '' || preg_match('/^[A-Za-z_][A-Za-z0-9_]*$/', $key) !== 1) {
                continue;
            }

            if (!$overwrite && getenv($key) !== false) {
                continue;
            }

            $rawValue = trim(substr($trimmed, $equalsPos + 1));
            $value = self::parseValue($rawValue);

            putenv($key . '=' . $value);
            $_ENV[$key] = $value;
            $_SERVER[$key] = $value;
        }
    }

    private static function parseValue(string $raw): string
    {
        if ($raw === '') {
            return '';
        }

        $first = $raw[0];
        $last = $raw[strlen($raw) - 1];

        if (($first === '"' && $last === '"') || ($first === "'" && $last === "'")) {
            $inner = substr($raw, 1, -1);
            if ($first === '"') {
                return str_replace(['\\n', '\\r', '\\t', '\\"', '\\\\'], ["\n", "\r", "\t", '"', '\\'], $inner);
            }
            return $inner;
        }

        // Strip trailing inline comments preceded by whitespace for unquoted values
        $commentPos = preg_match('/\s+#/', $raw, $m, PREG_OFFSET_CAPTURE) === 1 ? (int) $m[0][1] : -1;
        if ($commentPos >= 0) {
            $raw = trim(substr($raw, 0, $commentPos));
        }

        return $raw;
    }
}
