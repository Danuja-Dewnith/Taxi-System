<?php

declare(strict_types=1);

namespace Core;

/**
 * File-locked sliding-window rate limiter to protect login endpoints against brute-force attacks.
 */
class RateLimiter
{
    private string $storageDir;

    public function __construct(?string $storageDir = null)
    {
        $this->storageDir = $storageDir ?? (dirname(__DIR__) . '/storage/rate_limits');
        if (!is_dir($this->storageDir)) {
            @mkdir($this->storageDir, 0750, true);
        }
    }

    /**
     * Check whether a key is currently allowed to make another attempt.
     *
     * @return array{allowed: bool, remaining: int, retryAfter: int}
     */
    public function check(string $key, int $maxAttempts = 5, int $windowSeconds = 900): array
    {
        $now = time();
        $timestamps = $this->readActiveTimestamps($key, $now, $windowSeconds);
        $count = count($timestamps);

        if ($count >= $maxAttempts) {
            $oldest = $timestamps[0] ?? $now;
            $retryAfter = max(1, ($oldest + $windowSeconds) - $now);
            return [
                'allowed' => false,
                'remaining' => 0,
                'retryAfter' => $retryAfter,
            ];
        }

        return [
            'allowed' => true,
            'remaining' => max(0, $maxAttempts - $count),
            'retryAfter' => 0,
        ];
    }

    public function hit(string $key, int $windowSeconds = 900): void
    {
        $file = $this->pathFor($key);
        $now = time();

        $fp = @fopen($file, 'c+');
        if ($fp === false) {
            return;
        }

        try {
            if (flock($fp, LOCK_EX)) {
                $raw = stream_get_contents($fp);
                $decoded = is_string($raw) && $raw !== '' ? json_decode($raw, true) : [];
                $timestamps = is_array($decoded) ? $decoded : [];

                $cutoff = $now - $windowSeconds;
                $active = array_values(array_filter(
                    $timestamps,
                    static fn($ts): bool => is_int($ts) && $ts > $cutoff
                ));
                $active[] = $now;

                ftruncate($fp, 0);
                rewind($fp);
                fwrite($fp, (string) json_encode($active));
                fflush($fp);
                flock($fp, LOCK_UN);
            }
        } finally {
            fclose($fp);
        }
    }

    public function clear(string $key): void
    {
        $file = $this->pathFor($key);
        if (is_file($file)) {
            @unlink($file);
        }
    }

    /**
     * @return array<int, int>
     */
    private function readActiveTimestamps(string $key, int $now, int $windowSeconds): array
    {
        $file = $this->pathFor($key);
        if (!is_file($file)) {
            return [];
        }

        $raw = @file_get_contents($file);
        if (!is_string($raw) || $raw === '') {
            return [];
        }

        $decoded = json_decode($raw, true);
        if (!is_array($decoded)) {
            return [];
        }

        $cutoff = $now - $windowSeconds;
        $active = array_values(array_filter(
            $decoded,
            static fn($ts): bool => is_int($ts) && $ts > $cutoff
        ));
        sort($active);
        return $active;
    }

    private function pathFor(string $key): string
    {
        return $this->storageDir . DIRECTORY_SEPARATOR . hash('sha256', $key) . '.json';
    }
}
