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

    /** @var callable|null */
    private static $sessionValidator = null;

    private static ?string $cspNonce = null;

    /** @var array<int, string> */
    private static array $trustedProxies = [];

    private static string $nicHashKey = '';

    /**
     * Configure reverse proxy IPs whose X-Forwarded-Proto headers may be trusted.
     *
     * @param array<int, string> $proxies
     */
    public static function setTrustedProxies(array $proxies): void
    {
        self::$trustedProxies = array_values(array_filter(array_map('trim', $proxies)));
    }

    /**
     * Configure the secret pepper key used for keyed HMAC-SHA-512 NIC hashing.
     */
    public static function setNicHashKey(string $key): void
    {
        self::$nicHashKey = trim($key);
    }

    /**
     * Normalize a NIC or passport identifier before hashing or masking (trim, strip spaces/hyphens/$, uppercase).
     */
    public static function normalizeNic(string $nic): string
    {
        return strtoupper(preg_replace('/[\s\-\$]+/', '', trim($nic)) ?? '');
    }

    /**
     * Check whether a stored value is already a protected HMAC-SHA-512 NIC value
     * (either packed `<masked>$<128-hex>` or bare 128-char hex digest).
     */
    public static function isHashedNic(string $value): bool
    {
        $trimmed = trim($value);
        return preg_match('/^[^\$]{1,25}\$[a-f0-9]{128}$/i', $trimmed) === 1
            || preg_match('/^[a-f0-9]{128}$/i', $trimmed) === 1;
    }

    /**
     * Check whether a string matches Sri Lankan old (9 digits + V/X) or new (12 digits) NIC format.
     */
    public static function looksLikeNic(string $value): bool
    {
        $normalized = self::normalizeNic($value);
        return preg_match('/^(?:\d{9}[VX]|\d{12})$/', $normalized) === 1;
    }

    /**
     * Compute a deterministic single-column protected NIC string in the format
     * `<masked>$<128-char-HMAC-SHA-512>` (e.g. `********4512$a94f3c...`, max ~149 chars).
     * Stores both the keyed HMAC-SHA-512 hash and the last-4 display mask inside the
     * existing `nic_number` / `payer_nic` column with zero extra database columns.
     */
    public static function hashNic(string $nic): string
    {
        $trimmed = trim($nic);
        if ($trimmed === '') {
            return '';
        }
        if (preg_match('/^([^\$]{1,25})\$([a-f0-9]{128})$/i', $trimmed, $m) === 1) {
            return $m[1] . '$' . strtolower($m[2]);
        }
        if (preg_match('/^[a-f0-9]{128}$/i', $trimmed) === 1) {
            return strtolower($trimmed);
        }

        $normalized = self::normalizeNic($trimmed);
        if ($normalized === '') {
            return '';
        }

        $mask = self::maskNic($normalized);
        $digest = hash_hmac('sha512', $normalized, self::resolveNicHashKey());
        return $mask . '$' . $digest;
    }

    /**
     * Timing-safe comparison of a plaintext NIC against a stored NIC value
     * (supports packed `<masked>$<128-hex>`, bare 128-hex, and legacy pre-migration plaintext rows).
     */
    public static function verifyNic(string $plainNic, string $storedNic): bool
    {
        $stored = trim($storedNic);
        $normalized = self::normalizeNic($plainNic);
        if ($stored === '' || $normalized === '') {
            return false;
        }

        $storedDigest = self::extractNicDigest($stored);
        if ($storedDigest !== '') {
            $expectedDigest = hash_hmac('sha512', $normalized, self::resolveNicHashKey());
            return hash_equals($storedDigest, $expectedDigest);
        }

        return hash_equals(self::normalizeNic($stored), $normalized);
    }

    /**
     * Produce a non-sensitive masked display string keeping only the last 4 characters
     * (e.g. `197512304512` -> `********4512`, `782345671V` -> `******671V`).
     */
    public static function maskNic(string $nic): string
    {
        $trimmed = trim($nic);
        if ($trimmed === '') {
            return '';
        }
        if (preg_match('/^([^\$]{1,25})\$[a-f0-9]{128}$/i', $trimmed, $m) === 1) {
            return $m[1];
        }
        if (preg_match('/^[a-f0-9]{128}$/i', $trimmed) === 1) {
            return 'Protected';
        }
        if (strpos($trimmed, '*') !== false) {
            return $trimmed;
        }

        $normalized = self::normalizeNic($trimmed);
        $len = strlen($normalized);
        if ($len === 0) {
            return '';
        }
        if ($len <= 4) {
            return str_repeat('*', $len);
        }

        return str_repeat('*', $len - 4) . substr($normalized, -4);
    }

    /**
     * Return a safe UI display value from a stored `nic_number` / `payer_nic` column:
     * extracts the `********4512` mask from `<mask>$<hmac>`, masks legacy plaintext on the fly,
     * and never leaks a 128-character hash into the UI.
     */
    public static function displayNic(?string $storedNic, string $fallback = '—'): string
    {
        $s = trim((string) ($storedNic ?? ''));
        if ($s === '') {
            return $fallback;
        }
        if (preg_match('/^([^\$]{1,25})\$[a-f0-9]{128}$/i', $s, $m) === 1) {
            return $m[1];
        }
        if (preg_match('/^[a-f0-9]{128}$/i', $s) === 1) {
            return 'Protected';
        }

        return self::maskNic($s);
    }

    /**
     * Mask a log identifier if it matches a NIC format or a protected NIC hash, leaving normal usernames intact.
     */
    public static function redactIfNic(string $value): string
    {
        $trimmed = trim($value);
        if ($trimmed === '') {
            return '';
        }
        if (self::isHashedNic($trimmed)) {
            return self::displayNic($trimmed, 'Protected');
        }
        if (self::looksLikeNic($trimmed)) {
            return self::maskNic($trimmed);
        }

        return $trimmed;
    }

    private static function extractNicDigest(string $stored): string
    {
        if (preg_match('/^[^\$]{1,25}\$([a-f0-9]{128})$/i', $stored, $m) === 1) {
            return strtolower($m[1]);
        }
        if (preg_match('/^[a-f0-9]{128}$/i', $stored) === 1) {
            return strtolower($stored);
        }
        return '';
    }

    private static function resolveNicHashKey(): string
    {
        $key = self::$nicHashKey;
        if ($key === '') {
            $envVal = getenv('NIC_HASH_KEY');
            if (is_string($envVal) && trim($envVal) !== '') {
                $key = trim($envVal);
            } elseif (isset($_ENV['NIC_HASH_KEY']) && is_string($_ENV['NIC_HASH_KEY']) && trim($_ENV['NIC_HASH_KEY']) !== '') {
                $key = trim($_ENV['NIC_HASH_KEY']);
            } elseif (isset($_SERVER['NIC_HASH_KEY']) && is_string($_SERVER['NIC_HASH_KEY']) && trim($_SERVER['NIC_HASH_KEY']) !== '') {
                $key = trim($_SERVER['NIC_HASH_KEY']);
            }
        }

        if (strlen($key) < 16) {
            throw new \RuntimeException(
                'NIC_HASH_KEY is missing or too short in .env (minimum 16 characters; recommended 64 hex chars).'
            );
        }

        return $key;
    }

    /**
     * Return a per-request cryptographic CSP nonce for inline <script nonce="..."> tags.
     */
    public static function cspNonce(): string
    {
        if (self::$cspNonce === null) {
            self::$cspNonce = base64_encode(random_bytes(16));
        }

        return self::$cspNonce;
    }

    /**
     * Register an application-level callback invoked on authenticated requests to verify
     * that the underlying database account is still active and credentials have not rotated.
     *
     * @param callable(array<string, mixed>, array<string, mixed>): bool $validator
     */
    public static function setSessionValidator(callable $validator): void
    {
        self::$sessionValidator = $validator;
    }

    public static function passwordSignature(string $storedHash): string
    {
        return $storedHash !== '' ? hash('sha256', $storedHash) : '';
    }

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

        session_name($isHttps ? '__Host-metergo_sid' : 'metergo_sid');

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

        $nonce = self::cspNonce();

        header_remove('X-Powered-By');
        header('X-Frame-Options: DENY');
        header('X-Content-Type-Options: nosniff');
        header('Referrer-Policy: strict-origin-when-cross-origin');
        header('Permissions-Policy: camera=(), microphone=(), geolocation=()');
        header(
            "Content-Security-Policy: default-src 'self'; "
            . "script-src 'self' 'nonce-{$nonce}'; "
            . "style-src 'self' 'unsafe-inline' https://fonts.googleapis.com; "
            . "font-src 'self' https://fonts.gstatic.com; "
            . "img-src 'self' data:; "
            . "connect-src 'self'; "
            . "form-action 'self' https://sandbox.payhere.lk https://www.payhere.lk; "
            . "frame-ancestors 'none'; "
            . "object-src 'none'; "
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

    /** SHA-512 crypt work factor (iterations). Higher = slower for attackers and for logins. */
    private const SHA512_ROUNDS = 100000;

    /**
     * Hash a password with salted, iterated SHA-512 (crypt `$6$rounds=N$salt$hash`).
     * A random 16-character salt is generated per password and stored inside the hash.
     */
    public static function hashPassword(string $plain): string
    {
        $alphabet = './0123456789ABCDEFGHIJKLMNOPQRSTUVWXYZabcdefghijklmnopqrstuvwxyz';
        $salt = '';
        for ($i = 0; $i < 16; $i++) {
            $salt .= $alphabet[random_int(0, 63)];
        }

        $hash = crypt($plain, '$6$rounds=' . self::SHA512_ROUNDS . '$' . $salt . '$');
        if (!is_string($hash) || strpos($hash, '$6$') !== 0 || strlen($hash) < 100) {
            throw new \RuntimeException('SHA-512 password hashing is not available on this PHP build.');
        }
        return $hash;
    }

    /**
     * Generate a cryptographically random one-time temporary password for newly provisioned accounts.
     */
    public static function generateTemporaryPassword(int $length = 10): string
    {
        $length = max(8, $length);
        $upper = 'ABCDEFGHJKLMNPQRSTUVWXYZ';
        $lower = 'abcdefghjkmnpqrstuvwxyz';
        $digits = '23456789';
        $all = $upper . $lower . $digits;

        $chars = [
            $upper[random_int(0, strlen($upper) - 1)],
            $lower[random_int(0, strlen($lower) - 1)],
            $digits[random_int(0, strlen($digits) - 1)],
        ];

        $allMax = strlen($all) - 1;
        for ($i = count($chars); $i < $length; $i++) {
            $chars[] = $all[random_int(0, $allMax)];
        }

        // Fisher-Yates shuffle using CSPRNG
        for ($i = count($chars) - 1; $i > 0; $i--) {
            $j = random_int(0, $i);
            [$chars[$i], $chars[$j]] = [$chars[$j], $chars[$i]];
        }

        return implode('', $chars);
    }

    /**
     * Verify a password against SHA-512 crypt (`$6$...`), or an older format kept only so that
     * existing accounts can still log in once: Argon2id, bcrypt or seeded PBKDF2-SHA256.
     * Plaintext passwords are rejected; run `php scripts/migrate-passwords.php` for any unhashed legacy rows.
     * Every valid login on an older format (or on SHA-512 with fewer rounds) is flagged for
     * automatic upgrade to SHA-512.
     *
     * @return array{valid: bool, needsRehash: bool}
     */
    public static function verifyPassword(string $plain, string $storedHash): array
    {
        if ($storedHash === '') {
            self::equalizeTiming();
            return ['valid' => false, 'needsRehash' => false];
        }

        // Current format: SHA-512 crypt
        if (strpos($storedHash, '$6$') === 0) {
            $computed = crypt($plain, $storedHash);
            $valid = is_string($computed) && strlen($computed) === strlen($storedHash) && hash_equals($storedHash, $computed);
            $rounds = preg_match('/^\$6\$rounds=(\d+)\$/', $storedHash, $m) === 1 ? (int) $m[1] : 5000;
            return ['valid' => $valid, 'needsRehash' => $valid && $rounds < self::SHA512_ROUNDS];
        }

        // Older PHP password_hash() formats (Argon2id / bcrypt): accepted, then upgraded to SHA-512
        if (preg_match('/^\$(2[aby]|argon2id?)\$/', $storedHash) === 1) {
            $valid = password_verify($plain, $storedHash);
            return ['valid' => $valid, 'needsRehash' => $valid];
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

        // Reject unrecognized / plaintext stored values timing-safely
        self::equalizeTiming();
        return ['valid' => false, 'needsRehash' => false];
    }

    /**
     * Perform dummy cryptographic work when an account is not found to prevent timing enumeration.
     */
    public static function equalizeTiming(): void
    {
        hash_pbkdf2('sha256', 'metergo_timing_pad', 'metergo_dummy_salt', 100000, 0, false);
    }

    /**
     * Establish an authenticated session cleanly (mitigates session fixation, CSRF fixation & hijacking).
     *
     * @param array<string, mixed> $user
     */
    public static function establishAuthSession(array $user): void
    {
        if (session_status() === PHP_SESSION_ACTIVE) {
            session_regenerate_id(true);
        }
        unset($_SESSION['_csrf_token']);

        $pwSig = isset($user['_pw_sig']) && is_string($user['_pw_sig']) ? $user['_pw_sig'] : '';
        unset($user['_pw_sig']);

        $now = time();
        $_SESSION['auth'] = $user;
        $_SESSION['auth_meta'] = [
            'login_at' => $now,
            'last_active' => $now,
            'ua_hash' => self::userAgentHash(),
            'pw_sig' => $pwSig,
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

        if (self::$sessionValidator !== null) {
            $stillValid = (bool) (self::$sessionValidator)($_SESSION['auth'], $meta);
            if (!$stillValid) {
                self::auditLog('session_invalidated', [
                    'reason' => 'account_revoked',
                    'role' => $_SESSION['auth']['role'] ?? 'unknown',
                    'username' => $_SESSION['auth']['username'] ?? 'unknown',
                ]);
                self::destroyAuthSession();
                return null;
            }
        }

        $_SESSION['auth_meta']['last_active'] = $now;
        return $_SESSION['auth'];
    }

    public static function destroyAuthSession(): void
    {
        unset($_SESSION['auth'], $_SESSION['auth_meta'], $_SESSION['_csrf_token']);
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
        if (isset($_SERVER['SERVER_PORT']) && (int) $_SERVER['SERVER_PORT'] === 443) {
            return true;
        }

        // Only trust X-Forwarded-Proto when the immediate peer is an explicitly trusted proxy
        $remoteAddr = (string) ($_SERVER['REMOTE_ADDR'] ?? '');
        if ($remoteAddr !== '' && in_array($remoteAddr, self::$trustedProxies, true)) {
            $proto = strtolower(trim(explode(',', (string) ($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? ''))[0]));
            return $proto === 'https';
        }

        return false;
    }
}
