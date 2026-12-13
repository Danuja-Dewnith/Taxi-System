<?php

declare(strict_types=1);

namespace Core;

/**
 * Centralized security helpers: hardened sessions, HTTP security headers,
 * password hashing/verification, session timeout/fingerprinting, and audit logging.
 */
class Security
{
    public const SESSION_IDLE_TIMEOUT = 1800;      // 30 minutes
    public const SESSION_ABSOLUTE_TIMEOUT = 28800; // 8 hours

    public static function startHardenedSession(): void
    {
        if (session_status() !== PHP_SESSION_NONE) {
            return;
        }

        $isHttps = self::isHttps();

        ini_set('session.use_strict_mode', '1');
        ini_set('session.use_only_cookies', '1');
        ini_set('session.cookie_httponly', '1');
        ini_set('session.cookie_samesite', 'Lax');
        ini_set('session.sid_length', '48');
        ini_set('session.sid_bits_per_character', '6');

        session_set_cookie_params([
            'lifetime' => 0,
            'path' => '/',
            'domain' => '',
            'secure' => $isHttps,
            'httponly' => true,
            'samesite' => 'Lax',
        ]);

        session_start();
    }

    public static function sendSecurityHeaders(): void
    {
        if (headers_sent()) {
            return;
        }

        header_remove('X-Powered-By');
        header('X-Frame-Options: DENY');
        header('X-Content-Type-Options: nosniff');
        header('Referrer-Policy: strict-origin-when-cross-origin');
        header('Permissions-Policy: camera=(), microphone=(), geolocation=()');
        header(
            "Content-Security-Policy: default-src 'self'; "
            . "script-src 'self' 'unsafe-inline'; "
            . "style-src 'self' 'unsafe-inline' https://fonts.googleapis.com; "
            . "font-src 'self' https://fonts.gstatic.com; "
            . "img-src 'self' data:; "
            . "connect-src 'self'; "
            . "form-action 'self' https://sandbox.payhere.lk https://www.payhere.lk; "
            . "frame-ancestors 'none'; "
            . "base-uri 'self'"
        );

        if (self::isHttps()) {
            header('Strict-Transport-Security: max-age=31536000; includeSubDomains');
        }
    }

    public static function sendNoCacheHeaders(): void
    {
        if (headers_sent()) {
            return;
        }
        header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
        header('Pragma: no-cache');
        header('Expires: 0');
    }

    public static function hashPassword(string $plain): string
    {
        [$algo, $options] = self::preferredHashConfig();
        return password_hash($plain, $algo, $options);
    }

    /**
     * @return array{0: string|int, 1: array<string, int>}
     */
    private static function preferredHashConfig(): array
    {
        if (defined('PASSWORD_ARGON2ID')) {
            return [
                PASSWORD_ARGON2ID,
                [
                    'memory_cost' => 65536,
                    'time_cost' => 3,
                    'threads' => 1,
                ],
            ];
        }

        return [PASSWORD_BCRYPT, ['cost' => 12]];
    }

    /**
     * Verify a password against Argon2id, bcrypt, seeded PBKDF2-SHA256, or legacy plaintext.
     * Always flags PBKDF2 and legacy plaintext for immediate automatic upgrade.
     *
     * @return array{valid: bool, needsRehash: bool}
     */
    public static function verifyPassword(string $plain, string $storedHash): array
    {
        if ($storedHash === '') {
            self::equalizeTiming();
            return ['valid' => false, 'needsRehash' => false];
        }

        // Standard PHP password_hash() formats (bcrypt / argon2)
        if (preg_match('/^\$(2[aby]|argon2id?)\$/', $storedHash) === 1) {
            $valid = password_verify($plain, $storedHash);
            [$preferredAlgo, $preferredOptions] = self::preferredHashConfig();
            $needsRehash = $valid && password_needs_rehash($storedHash, $preferredAlgo, $preferredOptions);
            return ['valid' => $valid, 'needsRehash' => $needsRehash];
        }

        // Cross-verified PBKDF2-SHA256 seed format
        if (strpos($storedHash, 'pbkdf2_sha256$') === 0) {
            $parts = explode('$', $storedHash);
            if (count($parts) !== 4) {
                self::equalizeTiming();
                return ['valid' => false, 'needsRehash' => false];
            }
            [, $iterations, $salt, $expectedHex] = $parts;
            $computed = hash_pbkdf2('sha256', $plain, $salt, max(10000, (int) $iterations), 0, false);
            $valid = hash_equals($expectedHex, $computed);
            return ['valid' => $valid, 'needsRehash' => $valid];
        }

        // Legacy plaintext row from migrated SQL Server user_account table:
        // verify timing-safely and immediately force upgrade to strong hash.
        self::equalizeTiming();
        $valid = hash_equals($storedHash, $plain);
        return ['valid' => $valid, 'needsRehash' => $valid];
    }

    /**
     * Perform dummy cryptographic work when an account is not found to prevent timing enumeration.
     */
    public static function equalizeTiming(): void
    {
        hash_pbkdf2('sha256', 'metergo_timing_pad', 'metergo_dummy_salt', 100000, 0, false);
    }

    /**
     * Establish an authenticated session cleanly (mitigates session fixation & hijacking).
     *
     * @param array<string, mixed> $user
     */
    public static function establishAuthSession(array $user): void
    {
        session_regenerate_id(true);
        $now = time();
        $_SESSION['auth'] = $user;
        $_SESSION['auth_meta'] = [
            'login_at' => $now,
            'last_active' => $now,
            'ua_hash' => self::userAgentHash(),
        ];
    }

    /**
     * Return the currently authenticated user if the session is still valid, otherwise null.
     *
     * @return array<string, mixed>|null
     */
    public static function currentAuthUser(): ?array
    {
        if (!isset($_SESSION['auth']) || !is_array($_SESSION['auth'])) {
            return null;
        }

        $meta = isset($_SESSION['auth_meta']) && is_array($_SESSION['auth_meta'])
            ? $_SESSION['auth_meta']
            : [];

        $now = time();
        $loginAt = (int) ($meta['login_at'] ?? 0);
        $lastActive = (int) ($meta['last_active'] ?? 0);
        $uaHash = (string) ($meta['ua_hash'] ?? '');

        $idleExpired = $lastActive === 0 || ($now - $lastActive) > self::SESSION_IDLE_TIMEOUT;
        $absoluteExpired = $loginAt === 0 || ($now - $loginAt) > self::SESSION_ABSOLUTE_TIMEOUT;
        $uaMismatch = $uaHash === '' || !hash_equals($uaHash, self::userAgentHash());

        if ($idleExpired || $absoluteExpired || $uaMismatch) {
            $reason = $uaMismatch ? 'ua_mismatch' : ($absoluteExpired ? 'absolute_timeout' : 'idle_timeout');
            self::auditLog('session_invalidated', [
                'reason' => $reason,
                'role' => $_SESSION['auth']['role'] ?? 'unknown',
                'username' => $_SESSION['auth']['username'] ?? 'unknown',
            ]);
            self::destroyAuthSession();
            return null;
        }

        $_SESSION['auth_meta']['last_active'] = $now;
        return $_SESSION['auth'];
    }

    public static function destroyAuthSession(): void
    {
        unset($_SESSION['auth'], $_SESSION['auth_meta']);
        if (session_status() === PHP_SESSION_ACTIVE) {
            session_regenerate_id(true);
        }
    }

    public static function clientIp(): string
    {
        return (string) ($_SERVER['REMOTE_ADDR'] ?? '127.0.0.1');
    }

    /**
     * Append a structured JSON audit record to storage/logs/auth.log (never log secrets).
     *
     * @param array<string, mixed> $context
     */
    public static function auditLog(string $event, array $context = []): void
    {
        $logDir = dirname(__DIR__) . '/storage/logs';
        if (!is_dir($logDir)) {
            @mkdir($logDir, 0750, true);
        }

        $record = [
            'ts' => date('c'),
            'event' => $event,
            'ip' => self::clientIp(),
            'context' => $context,
        ];

        $line = json_encode($record, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
        if ($line !== false) {
            @file_put_contents($logDir . '/auth.log', $line . PHP_EOL, FILE_APPEND | LOCK_EX);
        }
    }

    private static function userAgentHash(): string
    {
        return hash('sha256', (string) ($_SERVER['HTTP_USER_AGENT'] ?? 'unknown'));
    }

    private static function isHttps(): bool
    {
        if (!empty($_SERVER['HTTPS']) && strtolower((string) $_SERVER['HTTPS']) !== 'off') {
            return true;
        }
        return strtolower((string) ($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '')) === 'https';
    }
}
