<?php

declare(strict_types=1);

namespace App\Services;

use App\Models\Driver;
use App\Models\UserAccount;
use App\Models\Vehicle;
use Core\RateLimiter;
use Core\Security;
use PDOException;
use RuntimeException;

/**
 * Security-hardened authentication service for Admin & Driver portals.
 * Uses only QueryBuilder-backed Models (zero raw SQL).
 */
class AuthService
{
    private const MAX_USERNAME_LEN = 120;
    private const MAX_PASSWORD_LEN = 256;

    private const USER_MAX_ATTEMPTS = 5;
    private const IP_MAX_ATTEMPTS = 15;
    private const WINDOW_SECONDS = 900; // 15 minutes

    private const GENERIC_LOGIN_ERROR = 'Invalid credentials. Please check your details and try again.';

    private RateLimiter $rateLimiter;

    public function __construct(?RateLimiter $rateLimiter = null)
    {
        $this->rateLimiter = $rateLimiter ?? new RateLimiter();
    }

    /**
     * Authenticate an administrator or operator via the Admin Portal login.
     * Strictly accepts accesslevel in ['ADMIN', 'OPERATOR'] and assigns the exact role.
     *
     * @return array{ok: bool, status: int, user: ?array<string, mixed>, error: ?string}
     */
    public function attemptAdminLogin(string $username, string $password): array
    {
        $cleanUser = trim($username);
        if ($cleanUser === '' || $password === '') {
            return $this->fail(422, 'Please enter your username and password.');
        }
        if (strlen($cleanUser) > self::MAX_USERNAME_LEN || strlen($password) > self::MAX_PASSWORD_LEN) {
            return $this->fail(422, self::GENERIC_LOGIN_ERROR);
        }

        $lock = $this->checkRateLimits('admin', $cleanUser);
        if ($lock !== null) {
            return $lock;
        }

        if (!UserAccount::isAvailable()) {
            return $this->fail(503, 'Database is unavailable. Verify your .env settings and MySQL service.');
        }

        try {
            // Strict least-privilege check: only ADMIN or OPERATOR accounts may sign in here.
            $account = UserAccount::findByUsernameAndRoles($cleanUser, ['ADMIN', 'OPERATOR']);
        } catch (PDOException|RuntimeException $exception) {
            Security::auditLog('db_error', ['portal' => 'admin', 'error' => $exception->getMessage()]);
            return $this->fail(503, 'Authentication service is temporarily unavailable.');
        }

        if ($account === null) {
            Security::equalizeTiming();
            $this->recordFailure('admin', $cleanUser, 'account_not_found');
            return $this->fail(401, self::GENERIC_LOGIN_ERROR);
        }

        $verification = Security::verifyPassword($password, (string) ($account['password'] ?? ''));
        if (!$verification['valid']) {
            $this->recordFailure('admin', $cleanUser, 'invalid_password');
            return $this->fail(401, self::GENERIC_LOGIN_ERROR);
        }

        $accountUsername = (string) $account['username'];
        $accessLevel = strtoupper(trim((string) ($account['accesslevel'] ?? '')));
        $role = $accessLevel === 'OPERATOR' ? 'operator' : 'admin';

        if ($verification['needsRehash']) {
            $this->upgradeAccountPassword($accountUsername, $accessLevel, $password);
        }

        $this->clearRateLimits('admin', $cleanUser);
        Security::auditLog('login_success', [
            'portal' => 'admin',
            'username' => $accountUsername,
            'role' => $role,
            'accesslevel' => $accessLevel,
        ]);

        return [
            'ok' => true,
            'status' => 200,
            'user' => [
                'role' => $role,
                'username' => $accountUsername,
                'name' => ucfirst($accountUsername),
                'accesslevel' => $accessLevel,
            ],
            'error' => null,
        ];
    }

    /**
     * Authenticate a driver strictly against accesslevel = 'DRIVER' + Driver/Vehicle status.
     * Supports signing in with Driver ID (e.g. DRV001), mobile number, or NIC.
     *
     * @return array{ok: bool, status: int, user: ?array<string, mixed>, error: ?string}
     */
    public function attemptDriverLogin(string $identifier, string $password): array
    {
        $cleanId = trim($identifier);
        if ($cleanId === '' || $password === '') {
            return $this->fail(422, 'Please enter your username/mobile number and password.');
        }
        if (strlen($cleanId) > self::MAX_USERNAME_LEN || strlen($password) > self::MAX_PASSWORD_LEN) {
            return $this->fail(422, self::GENERIC_LOGIN_ERROR);
        }

        $lock = $this->checkRateLimits('driver', $cleanId);
        if ($lock !== null) {
            return $lock;
        }

        if (!UserAccount::isAvailable()) {
            return $this->fail(503, 'Database is unavailable. Verify your .env settings and MySQL service.');
        }

        try {
            $driver = Driver::findByIdentifier($cleanId);
            $lookupUsername = $driver !== null ? (string) $driver['driverID'] : $cleanId;
            $account = UserAccount::findByUsernameAndRole($lookupUsername, 'DRIVER');

            // If user_account matched directly, load the linked Driver profile
            if ($account !== null && $driver === null) {
                $driver = Driver::findById((string) $account['username']);
            }
        } catch (PDOException|RuntimeException $exception) {
            Security::auditLog('db_error', ['portal' => 'driver', 'error' => $exception->getMessage()]);
            return $this->fail(503, 'Authentication service is temporarily unavailable.');
        }

        if ($account === null || $driver === null) {
            Security::equalizeTiming();
            $this->recordFailure('driver', $cleanId, 'account_not_found');
            return $this->fail(401, self::GENERIC_LOGIN_ERROR);
        }

        $verification = Security::verifyPassword($password, (string) ($account['password'] ?? ''));
        if (!$verification['valid']) {
            $this->recordFailure('driver', $cleanId, 'invalid_password');
            return $this->fail(401, self::GENERIC_LOGIN_ERROR);
        }

        $driverId = (string) $driver['driverID'];
        $vehicle = null;
        try {
            $vehicle = Vehicle::findByDriverId($driverId);
        } catch (PDOException|RuntimeException $exception) {
            // Vehicle table optional during auth check
        }

        if ($vehicle !== null && (int) ($vehicle['suspendState'] ?? 0) === 1) {
            Security::auditLog('login_blocked_suspended', [
                'portal' => 'driver',
                'driverID' => $driverId,
            ]);
            return $this->fail(403, 'Your driver account is currently suspended. Please contact fleet administration.');
        }

        $accountUsername = (string) $account['username'];
        if ($verification['needsRehash']) {
            $this->upgradeAccountPassword($accountUsername, 'DRIVER', $password);
        }

        $this->clearRateLimits('driver', $cleanId);
        Security::auditLog('login_success', ['portal' => 'driver', 'driverID' => $driverId]);

        return [
            'ok' => true,
            'status' => 200,
            'user' => [
                'role' => 'driver',
                'username' => $accountUsername,
                'driver_id' => $driverId,
                'name' => (string) ($driver['name'] ?? $driverId),
                'nic' => (string) ($driver['IDNumber'] ?? ''),
                'phone' => (string) ($driver['contact'] ?? ''),
                'vehicle_no' => $vehicle !== null ? (string) ($vehicle['Vnumber'] ?? '') : '',
                'vehicle_type' => $vehicle !== null ? (string) ($vehicle['Vtype'] ?? '') : '',
                'turn_name' => $vehicle !== null ? (string) ($vehicle['turnName'] ?? '') : '',
                'accesslevel' => 'DRIVER',
            ],
            'error' => null,
        ];
    }

    /**
     * @return array{ok: bool, status: int, user: null, error: string}|null
     */
    private function checkRateLimits(string $portal, string $identifier): ?array
    {
        $ip = Security::clientIp();
        $ipKey = 'login_ip:' . $portal . ':' . $ip;
        $userKey = 'login_user:' . $portal . ':' . $ip . ':' . strtolower($identifier);

        $ipStatus = $this->rateLimiter->check($ipKey, self::IP_MAX_ATTEMPTS, self::WINDOW_SECONDS);
        $userStatus = $this->rateLimiter->check($userKey, self::USER_MAX_ATTEMPTS, self::WINDOW_SECONDS);

        if (!$ipStatus['allowed'] || !$userStatus['allowed']) {
            $retryAfter = max($ipStatus['retryAfter'], $userStatus['retryAfter']);
            $minutes = (int) ceil($retryAfter / 60);

            Security::auditLog('login_locked', [
                'portal' => $portal,
                'identifier' => strtolower($identifier),
                'retry_after' => $retryAfter,
            ]);

            return $this->fail(
                429,
                'Too many failed sign-in attempts. Please wait ' . $minutes . ' minute' . ($minutes === 1 ? '' : 's') . ' and try again.'
            );
        }

        return null;
    }

    private function recordFailure(string $portal, string $identifier, string $reason): void
    {
        $ip = Security::clientIp();
        $this->rateLimiter->hit('login_ip:' . $portal . ':' . $ip, self::WINDOW_SECONDS);
        $this->rateLimiter->hit('login_user:' . $portal . ':' . $ip . ':' . strtolower($identifier), self::WINDOW_SECONDS);

        Security::auditLog('login_failed', [
            'portal' => $portal,
            'identifier' => strtolower($identifier),
            'reason' => $reason,
        ]);
    }

    private function clearRateLimits(string $portal, string $identifier): void
    {
        $ip = Security::clientIp();
        $this->rateLimiter->clear('login_user:' . $portal . ':' . $ip . ':' . strtolower($identifier));
    }

    private function upgradeAccountPassword(string $username, string $accessLevel, string $plain): void
    {
        try {
            $newHash = Security::hashPassword($plain);
            UserAccount::updatePasswordHash($username, $accessLevel, $newHash);
            Security::auditLog('password_upgraded', [
                'username' => $username,
                'accesslevel' => $accessLevel,
            ]);
        } catch (PDOException|RuntimeException $exception) {
            // Non-fatal; login still succeeds.
        }
    }

    /**
     * @return array{ok: false, status: int, user: null, error: string}
     */
    private function fail(int $status, string $error): array
    {
        return [
            'ok' => false,
            'status' => $status,
            'user' => null,
            'error' => $error,
        ];
    }
}
