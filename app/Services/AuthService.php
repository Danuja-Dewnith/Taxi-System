<?php

declare(strict_types=1);

namespace App\Services;

use App\Models\AdminUserAccount;
use App\Models\Driver;
use App\Models\Owner;
use App\Models\Turn;
use App\Models\UserAccount;
use App\Models\UserActivityLog;
use App\Models\Vehicle;
use Core\RateLimiter;
use Core\Security;
use PDOException;
use RuntimeException;

/**
 * Security-hardened authentication service for Admin/Operator, Driver, and Owner portals.
 * - Admin/Operator staff authenticate against `admin_user_account`.
 * - Drivers and Owners authenticate against `user_account` (supports same-NIC owner-drivers).
 * Uses only QueryBuilder-backed Models (zero raw SQL).
 */
class AuthService
{
    private const MAX_USERNAME_LEN = 100;
    private const MAX_PASSWORD_LEN = 72;

    private const USER_MAX_ATTEMPTS = 5;
    private const IP_MAX_ATTEMPTS = 15;
    private const WINDOW_SECONDS = 900; // 15 minutes

    private const GENERIC_LOGIN_ERROR = 'Invalid credentials. Please check your details and try again.';

    /** Staff access levels permitted on /admin/login */
    private const STAFF_ACCESS_LEVELS = ['ADMIN', 'ASA_USER', 'ASA_SUP', 'DUTY_MANAGER', 'SYNC'];
    private const OPERATOR_ACCESS_LEVELS = ['ASA_USER'];

    private RateLimiter $rateLimiter;

    /** @var array<string, bool> */
    private static array $liveSessionCache = [];

    public function __construct(?RateLimiter $rateLimiter = null)
    {
        $this->rateLimiter = $rateLimiter ?? new RateLimiter();
    }

    /**
     * Verify that the authenticated user's database record is still active/unsuspended
     * and that their password hash has not changed since this session was issued.
     *
     * @param array<string, mixed> $user
     * @param array<string, mixed> $meta
     */
    public static function isSessionAccountActive(array $user, array $meta = []): bool
    {
        $role = strtolower(trim((string) ($user['role'] ?? '')));
        $userId = (int) ($user['user_id'] ?? 0);
        if ($userId <= 0 || $role === '') {
            return false;
        }

        $pwSig = is_string($meta['pw_sig'] ?? null) ? $meta['pw_sig'] : '';
        $cacheKey = $role . ':' . $userId . ':' . $pwSig;
        if (array_key_exists($cacheKey, self::$liveSessionCache)) {
            return self::$liveSessionCache[$cacheKey];
        }

        try {
            if ($role === 'admin' || $role === 'operator') {
                if (!AdminUserAccount::isAvailable()) {
                    return self::$liveSessionCache[$cacheKey] = false;
                }
                $account = AdminUserAccount::findById($userId);
                if ($account === null || (int) ($account['is_active'] ?? 0) !== 1) {
                    return self::$liveSessionCache[$cacheKey] = false;
                }
                if ($pwSig !== '' && !hash_equals($pwSig, Security::passwordSignature((string) ($account['password'] ?? '')))) {
                    return self::$liveSessionCache[$cacheKey] = false;
                }
                return self::$liveSessionCache[$cacheKey] = true;
            }

            if ($role === 'driver' || $role === 'owner') {
                if (!UserAccount::isAvailable()) {
                    return self::$liveSessionCache[$cacheKey] = false;
                }
                $account = UserAccount::findById($userId);
                if ($account === null || (int) ($account['is_active'] ?? 0) !== 1) {
                    return self::$liveSessionCache[$cacheKey] = false;
                }
                if ($pwSig !== '' && !hash_equals($pwSig, Security::passwordSignature((string) ($account['password'] ?? '')))) {
                    return self::$liveSessionCache[$cacheKey] = false;
                }

                if ($role === 'driver') {
                    $driverId = (string) ($user['driver_id'] ?? $account['driver_id'] ?? '');
                    if ($driverId !== '') {
                        $driver = Driver::findById($driverId);
                        if ($driver !== null && strtolower(trim((string) ($driver['status'] ?? 'active'))) !== 'active') {
                            return self::$liveSessionCache[$cacheKey] = false;
                        }
                        $vehicle = Vehicle::findByDriverId($driverId);
                        if ($vehicle !== null && strtolower(trim((string) ($vehicle['status'] ?? 'active'))) === 'suspended') {
                            return self::$liveSessionCache[$cacheKey] = false;
                        }
                    }
                } else {
                    $ownerId = (int) ($user['owner_id'] ?? $account['owner_id'] ?? 0);
                    if ($ownerId > 0) {
                        $owner = Owner::findById($ownerId);
                        if ($owner !== null && strtolower(trim((string) ($owner['status'] ?? 'active'))) !== 'active') {
                            return self::$liveSessionCache[$cacheKey] = false;
                        }
                    }
                }

                return self::$liveSessionCache[$cacheKey] = true;
            }
        } catch (PDOException|RuntimeException $exception) {
            Security::auditLog('db_error', ['action' => 'live_session_check', 'error' => $exception->getMessage()]);
            return false;
        }

        return false;
    }

    /**
     * Authenticate an administrator or operator via `admin_user_account`.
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

        if (!AdminUserAccount::isAvailable()) {
            return $this->fail(503, 'Database is unavailable. Verify your .env settings and MySQL service.');
        }

        try {
            $account = AdminUserAccount::findByLoginIdentifierAndRoles($cleanUser, self::STAFF_ACCESS_LEVELS);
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

        $userId = (int) ($account['user_id'] ?? 0);
        $accountUsername = (string) $account['username'];
        $displayName = trim((string) ($account['name'] ?? '')) ?: ucfirst($accountUsername);
        $accessLevel = strtoupper(trim((string) ($account['access_level'] ?? '')));

        if ((int) ($account['is_active'] ?? 1) === 0) {
            Security::auditLog('login_blocked_inactive', [
                'portal' => 'admin',
                'user_id' => $userId,
                'username' => $accountUsername,
            ]);
            UserActivityLog::record([
                'actor_type' => $accessLevel ?: 'ADMIN',
                'actor_user_id' => $userId,
                'actor_username' => $accountUsername,
                'actor_name' => $displayName,
                'action_type' => 'LOGIN',
                'module' => 'auth',
                'target_table' => 'admin_user_account',
                'target_record_id' => $userId,
                'description' => 'Blocked login: staff account is inactive',
                'action_status' => 'FAILED',
            ]);
            return $this->fail(403, 'Your account is currently inactive. Please contact system administration.');
        }

        $role = in_array($accessLevel, self::OPERATOR_ACCESS_LEVELS, true) ? 'operator' : 'admin';

        $effectiveHash = (string) ($account['password'] ?? '');
        if ($verification['needsRehash'] && $userId > 0) {
            $effectiveHash = $this->upgradeAccountPassword($userId, $accountUsername, $accessLevel, $password, true) ?? $effectiveHash;
        }

        if ($userId > 0) {
            try {
                AdminUserAccount::touchLastLogin($userId);
            } catch (PDOException|RuntimeException $exception) {
                // Non-fatal
            }
        }

        $this->clearRateLimits('admin', $cleanUser);
        Security::auditLog('login_success', [
            'portal' => 'admin',
            'user_id' => $userId,
            'username' => $accountUsername,
            'role' => $role,
            'access_level' => $accessLevel,
        ]);
        UserActivityLog::record([
            'actor_type' => strtoupper($role),
            'actor_user_id' => $userId,
            'actor_username' => $accountUsername,
            'actor_name' => $displayName,
            'action_type' => 'LOGIN',
            'module' => 'auth',
            'target_table' => 'admin_user_account',
            'target_record_id' => $userId,
            'description' => "Signed in to {$role} portal ({$accessLevel})",
            'action_status' => 'SUCCESS',
        ]);

        $mustChange = (int) ($account['must_change_credentials'] ?? 0) === 1;
        $serviceNo = trim((string) ($account['service_no'] ?? ''));

        return [
            'ok' => true,
            'status' => 200,
            'user' => [
                'user_id' => $userId,
                'role' => $role,
                'username' => $accountUsername,
                'service_no' => $serviceNo,
                'name' => $displayName,
                'access_level' => $accessLevel,
                'must_change_credentials' => $mustChange,
                '_pw_sig' => Security::passwordSignature($effectiveHash),
            ],
            'error' => null,
        ];
    }

    /**
     * Complete mandatory first-login / post-reset credential setup for any staff user
     * (`OPERATOR`, `ASA_USER`, `ASA_SUP`, `DUTY_MANAGER`, `SYNC`, `ADMIN`).
     *
     * @param array<string, mixed> $sessionUser
     * @return array{ok: bool, status: int, user: ?array<string, mixed>, error: ?string}
     */
    public function completeStaffFirstLogin(
        array $sessionUser,
        string $newUsername,
        string $newPassword,
        string $confirmPassword
    ): array {
        $userId = (int) ($sessionUser['user_id'] ?? 0);
        if ($userId <= 0) {
            return $this->fail(401, 'Your session has expired. Please sign in again.');
        }

        $cleanUsername = trim($newUsername);
        if (strlen($cleanUsername) < 4 || strlen($cleanUsername) > 50) {
            return $this->fail(422, 'Username must be between 4 and 50 characters.');
        }
        if (preg_match('/^[A-Za-z0-9._-]+$/', $cleanUsername) !== 1) {
            return $this->fail(422, 'Username may only contain letters, numbers, dots, underscores, and hyphens.');
        }

        if (strlen($newPassword) < 8 || strlen($newPassword) > self::MAX_PASSWORD_LEN) {
            return $this->fail(422, 'New password must be between 8 and 72 characters long.');
        }
        if (!hash_equals($newPassword, $confirmPassword)) {
            return $this->fail(422, 'New password and confirmation do not match.');
        }

        try {
            $account = AdminUserAccount::findById($userId);
            $level = strtoupper(trim((string) ($account['access_level'] ?? '')));
            if ($account === null || !in_array($level, self::STAFF_ACCESS_LEVELS, true)) {
                return $this->fail(404, 'Staff account not found.');
            }

            $serviceNo = trim((string) ($account['service_no'] ?? $sessionUser['service_no'] ?? ''));
            if ($serviceNo !== '' && strcasecmp($newPassword, $serviceNo) === 0) {
                return $this->fail(422, 'New password must be different from your Service Number.');
            }

            $sameAsOld = Security::verifyPassword($newPassword, (string) ($account['password'] ?? ''));
            if ($sameAsOld['valid']) {
                return $this->fail(422, 'Please choose a new password different from your temporary password.');
            }

            if (AdminUserAccount::usernameExists($cleanUsername, $userId)) {
                return $this->fail(409, 'That username is already taken. Please choose a different username.');
            }
            if (AdminUserAccount::serviceNoExists($cleanUsername, $userId)) {
                return $this->fail(409, 'That username matches another staff member\'s Service Number. Please choose a different username.');
            }

            $newHash = Security::hashPassword($newPassword);
            AdminUserAccount::completeFirstLogin($userId, $cleanUsername, $newHash);

            Security::auditLog('staff_first_login_completed', [
                'user_id' => $userId,
                'access_level' => $level,
                'service_no' => $serviceNo,
                'old_username' => $account['username'] ?? '',
                'new_username' => $cleanUsername,
            ]);
            UserActivityLog::record([
                'actor_type' => $level,
                'actor_user_id' => $userId,
                'actor_username' => $cleanUsername,
                'actor_name' => (string) ($sessionUser['name'] ?? ''),
                'action_type' => 'FIRST_LOGIN_UPDATE',
                'module' => 'auth',
                'target_table' => 'admin_user_account',
                'target_record_id' => $userId,
                'description' => "Staff user ({$level}) completed first-login username and password setup",
                'old_values' => ['username' => $account['username'] ?? ''],
                'new_values' => ['username' => $cleanUsername],
                'action_status' => 'SUCCESS',
            ]);

            $updatedUser = $sessionUser;
            $updatedUser['username'] = $cleanUsername;
            $updatedUser['service_no'] = $serviceNo;
            $updatedUser['must_change_credentials'] = false;
            $updatedUser['_pw_sig'] = Security::passwordSignature($newHash);

            return [
                'ok' => true,
                'status' => 200,
                'user' => $updatedUser,
                'error' => null,
            ];
        } catch (PDOException $exception) {
            $code = (int) ($exception->errorInfo[1] ?? 0);
            if ($code === 1062) {
                return $this->fail(409, 'That username is already taken. Please choose a different username.');
            }
            Security::auditLog('db_error', ['action' => 'staff_first_login', 'error' => $exception->getMessage()]);
            return $this->fail(503, 'Could not save your new credentials. Please try again.');
        } catch (RuntimeException $exception) {
            Security::auditLog('db_error', ['action' => 'staff_first_login', 'error' => $exception->getMessage()]);
            return $this->fail(503, 'Could not save your new credentials. Please try again.');
        }
    }

    /**
     * Backwards-compatible alias for operator first-login setup.
     *
     * @param array<string, mixed> $sessionUser
     * @return array{ok: bool, status: int, user: ?array<string, mixed>, error: ?string}
     */
    public function completeOperatorFirstLogin(
        array $sessionUser,
        string $newUsername,
        string $newPassword,
        string $confirmPassword
    ): array {
        return $this->completeStaffFirstLogin($sessionUser, $newUsername, $newPassword, $confirmPassword);
    }

    /**
     * Authenticate a driver via `user_account` (`access_level = 'DRIVER'`) + `driver.status`.
     * Supports signing in with custom username, NIC (even for same-NIC owner-drivers), mobile number, or driver ID.
     *
     * @return array{ok: bool, status: int, user: ?array<string, mixed>, error: ?string}
     */
    public function attemptDriverLogin(string $identifier, string $password): array
    {
        $cleanId = trim($identifier);
        if ($cleanId === '' || $password === '') {
            return $this->fail(422, 'Please enter your username/NIC and password.');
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
            $account = UserAccount::findByUsernameAndRole($cleanId, 'DRIVER');
            $driver = null;

            if ($account !== null) {
                $linkedDriverId = (int) ($account['driver_id'] ?? 0);
                if ($linkedDriverId > 0) {
                    $driver = Driver::findById($linkedDriverId);
                }
                if ($driver === null) {
                    $driver = Driver::findByIdentifier((string) $account['username']);
                }
            } else {
                $driver = Driver::findByIdentifier($cleanId);
                if ($driver !== null) {
                    $dId = (int) ($driver['driver_id'] ?? 0);
                    if ($dId > 0) {
                        $account = UserAccount::findByDriverId($dId);
                        if ($account !== null && strtoupper(trim((string) ($account['access_level'] ?? ''))) !== 'DRIVER') {
                            $account = null;
                        }
                    }
                    if ($account === null) {
                        $candidates = array_values(array_unique(array_filter([
                            $dId > 0 ? (string) $dId : '',
                            $dId > 0 ? 'DRV-' . str_pad((string) $dId, 5, '0', STR_PAD_LEFT) : '',
                            $dId > 0 ? 'DRV' . str_pad((string) $dId, 3, '0', STR_PAD_LEFT) : '',
                        ])));
                        foreach ($candidates as $candidate) {
                            $account = UserAccount::findByUsernameAndRole($candidate, 'DRIVER');
                            if ($account !== null) {
                                break;
                            }
                        }
                    }
                }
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

        $userId = (int) ($account['user_id'] ?? 0);
        $driverId = (string) ($driver['driver_id'] ?? '');
        $driverName = (string) ($driver['name'] ?? $driverId);
        $accountUsername = (string) ($account['username'] ?? '');
        $driverStatus = strtolower(trim((string) ($driver['status'] ?? 'active')));

        if ($driverStatus === 'suspended') {
            Security::auditLog('login_blocked_suspended', [
                'portal' => 'driver',
                'driver_id' => $driverId,
            ]);
            UserActivityLog::record([
                'actor_type' => 'DRIVER',
                'actor_user_id' => $userId,
                'actor_username' => $accountUsername,
                'actor_name' => $driverName,
                'action_type' => 'LOGIN',
                'module' => 'auth',
                'target_table' => 'driver',
                'target_record_id' => $driverId,
                'description' => 'Blocked login: driver status is suspended',
                'action_status' => 'FAILED',
            ]);
            return $this->fail(403, 'Your driver account is currently suspended. Please contact fleet administration.');
        }

        if ((int) ($account['is_active'] ?? 1) === 0 || $driverStatus !== 'active') {
            Security::auditLog('login_blocked_inactive', [
                'portal' => 'driver',
                'user_id' => $userId,
                'driver_id' => $driverId,
            ]);
            UserActivityLog::record([
                'actor_type' => 'DRIVER',
                'actor_user_id' => $userId,
                'actor_username' => $accountUsername,
                'actor_name' => $driverName,
                'action_type' => 'LOGIN',
                'module' => 'auth',
                'target_table' => 'driver',
                'target_record_id' => $driverId,
                'description' => 'Blocked login: driver account is inactive',
                'action_status' => 'FAILED',
            ]);
            return $this->fail(403, 'Your driver account is currently inactive. Please contact fleet administration.');
        }

        $vehicle = null;
        $turnName = '';
        try {
            $vehicle = Vehicle::findByDriverId($driverId);
            if ($vehicle !== null && !empty($vehicle['turn_id'])) {
                $turn = Turn::findById((int) $vehicle['turn_id']);
                if ($turn !== null) {
                    $turnName = Turn::displayNo($turn, '');
                }
            }
        } catch (PDOException|RuntimeException $exception) {
            // Vehicle table optional during auth check
        }

        if ($vehicle !== null && strtolower(trim((string) ($vehicle['status'] ?? 'active'))) === 'suspended') {
            Security::auditLog('login_blocked_suspended', [
                'portal' => 'driver',
                'driver_id' => $driverId,
            ]);
            UserActivityLog::record([
                'actor_type' => 'DRIVER',
                'actor_user_id' => $userId,
                'actor_username' => $accountUsername,
                'actor_name' => $driverName,
                'action_type' => 'LOGIN',
                'module' => 'auth',
                'target_table' => 'vehicle',
                'target_record_id' => $vehicle['vehicle_id'] ?? '',
                'description' => 'Blocked driver login: assigned vehicle is suspended',
                'action_status' => 'FAILED',
            ]);
            return $this->fail(403, 'Your driver account is currently suspended. Please contact fleet administration.');
        }

        $effectiveHash = (string) ($account['password'] ?? '');
        if ($verification['needsRehash'] && $userId > 0) {
            $effectiveHash = $this->upgradeAccountPassword($userId, $accountUsername, 'DRIVER', $password, false) ?? $effectiveHash;
        }

        $mustChange = (int) ($account['must_change_credentials'] ?? 0) === 1;
        if (!$mustChange && $userId > 0) {
            try {
                UserAccount::touchLastLogin($userId);
            } catch (PDOException|RuntimeException $exception) {
                // Non-fatal
            }
        }

        $this->clearRateLimits('driver', $cleanId);
        Security::auditLog('login_success', [
            'portal' => 'driver',
            'user_id' => $userId,
            'driver_id' => $driverId,
            'first_login' => $mustChange,
        ]);
        UserActivityLog::record([
            'actor_type' => 'DRIVER',
            'actor_user_id' => $userId,
            'actor_username' => $accountUsername,
            'actor_name' => $driverName,
            'action_type' => 'LOGIN',
            'module' => 'auth',
            'target_table' => 'user_account',
            'target_record_id' => $userId,
            'description' => $mustChange ? 'Driver signed in (first-login credential change required)' : 'Driver signed in',
            'action_status' => 'SUCCESS',
        ]);

        return [
            'ok' => true,
            'status' => 200,
            'user' => [
                'user_id' => $userId,
                'role' => 'driver',
                'username' => $accountUsername,
                'driver_id' => $driverId,
                'name' => $driverName,
                'nic' => Security::displayNic($driver['nic_number'] ?? null, ''),
                'nic_hash' => (string) ($driver['nic_number'] ?? ''),
                'phone' => (string) ($driver['contact'] ?? ''),
                'vehicle_no' => $vehicle !== null ? (string) ($vehicle['registration_no'] ?? '') : '',
                'vehicle_type' => $vehicle !== null ? (string) ($vehicle['vehicle_type'] ?? '') : '',
                'turn_name' => $turnName,
                'access_level' => 'DRIVER',
                'must_change_credentials' => $mustChange,
                '_pw_sig' => Security::passwordSignature($effectiveHash),
            ],
            'error' => null,
        ];
    }

    /**
     * Complete a driver's mandatory first-login credential update (new username & password).
     *
     * @param array<string, mixed> $sessionUser
     * @return array{ok: bool, status: int, user: ?array<string, mixed>, error: ?string}
     */
    public function completeDriverFirstLogin(
        array $sessionUser,
        string $newUsername,
        string $newPassword,
        string $confirmPassword
    ): array {
        $userId = (int) ($sessionUser['user_id'] ?? 0);
        if ($userId <= 0) {
            return $this->fail(401, 'Your session has expired. Please sign in again.');
        }

        $cleanUsername = trim($newUsername);
        if (strlen($cleanUsername) < 4 || strlen($cleanUsername) > 50) {
            return $this->fail(422, 'Username must be between 4 and 50 characters.');
        }
        if (preg_match('/^[A-Za-z0-9._-]+$/', $cleanUsername) !== 1) {
            return $this->fail(422, 'Username may only contain letters, numbers, dots, underscores, and hyphens.');
        }

        if (strlen($newPassword) < 8 || strlen($newPassword) > self::MAX_PASSWORD_LEN) {
            return $this->fail(422, 'New password must be between 8 and 72 characters long.');
        }
        if (!hash_equals($newPassword, $confirmPassword)) {
            return $this->fail(422, 'New password and confirmation do not match.');
        }

        $storedNic = (string) ($sessionUser['nic_hash'] ?? '');
        if ($storedNic !== '' && Security::verifyNic($newPassword, $storedNic)) {
            return $this->fail(422, 'New password must be different from your NIC number.');
        }
        if ($storedNic !== '' && Security::verifyNic($cleanUsername, $storedNic)) {
            return $this->fail(422, 'For your privacy, choose a username different from your NIC number (you can still sign in using your NIC).');
        }

        try {
            $account = UserAccount::findById($userId);
            if ($account === null || strtoupper(trim((string) ($account['access_level'] ?? ''))) !== 'DRIVER') {
                return $this->fail(404, 'Driver account not found.');
            }

            $sameAsOld = Security::verifyPassword($newPassword, (string) ($account['password'] ?? ''));
            if ($sameAsOld['valid']) {
                return $this->fail(422, 'Please choose a new password different from your initial password.');
            }

            if (UserAccount::usernameExists($cleanUsername, $userId)) {
                return $this->fail(409, 'That username is already taken. Please choose a different username.');
            }

            $newHash = Security::hashPassword($newPassword);
            UserAccount::completeFirstLogin($userId, $cleanUsername, $newHash);

            Security::auditLog('driver_first_login_completed', [
                'user_id' => $userId,
                'driver_id' => $sessionUser['driver_id'] ?? '',
                'old_username' => Security::redactIfNic((string) ($account['username'] ?? '')),
                'new_username' => $cleanUsername,
            ]);
            UserActivityLog::record([
                'actor_type' => 'DRIVER',
                'actor_user_id' => $userId,
                'actor_username' => $cleanUsername,
                'actor_name' => (string) ($sessionUser['name'] ?? ''),
                'action_type' => 'FIRST_LOGIN_UPDATE',
                'module' => 'auth',
                'target_table' => 'user_account',
                'target_record_id' => $userId,
                'description' => 'Driver completed first-login username and password setup',
                'old_values' => ['username' => $account['username'] ?? ''],
                'new_values' => ['username' => $cleanUsername],
                'action_status' => 'SUCCESS',
            ]);

            $updatedUser = $sessionUser;
            $updatedUser['username'] = $cleanUsername;
            $updatedUser['must_change_credentials'] = false;
            $updatedUser['_pw_sig'] = Security::passwordSignature($newHash);

            return [
                'ok' => true,
                'status' => 200,
                'user' => $updatedUser,
                'error' => null,
            ];
        } catch (PDOException $exception) {
            $code = (int) ($exception->errorInfo[1] ?? 0);
            if ($code === 1062) {
                return $this->fail(409, 'That username is already taken. Please choose a different username.');
            }
            Security::auditLog('db_error', ['action' => 'driver_first_login', 'error' => $exception->getMessage()]);
            return $this->fail(500, 'Could not update credentials. Please try again.');
        } catch (RuntimeException $exception) {
            return $this->fail(500, 'Could not update credentials. Please try again.');
        }
    }

    /**
     * Authenticate a vehicle owner via `user_account` (`access_level = 'OWNER'`) + `owner.status`.
     * Supports signing in with custom username, NIC (even for same-NIC owner-drivers), mobile number, or owner ID.
     *
     * @return array{ok: bool, status: int, user: ?array<string, mixed>, error: ?string}
     */
    public function attemptOwnerLogin(string $identifier, string $password): array
    {
        $cleanId = trim($identifier);
        if ($cleanId === '' || $password === '') {
            return $this->fail(422, 'Please enter your username/NIC and password.');
        }
        if (strlen($cleanId) > self::MAX_USERNAME_LEN || strlen($password) > self::MAX_PASSWORD_LEN) {
            return $this->fail(422, self::GENERIC_LOGIN_ERROR);
        }

        $lock = $this->checkRateLimits('owner', $cleanId);
        if ($lock !== null) {
            return $lock;
        }

        if (!UserAccount::isAvailable()) {
            return $this->fail(503, 'Database is unavailable. Verify your .env settings and MySQL service.');
        }

        try {
            $account = UserAccount::findByUsernameAndRole($cleanId, 'OWNER');
            $owner = null;

            if ($account !== null) {
                $linkedOwnerId = (int) ($account['owner_id'] ?? 0);
                if ($linkedOwnerId > 0) {
                    $owner = Owner::findById($linkedOwnerId);
                }
                if ($owner === null) {
                    $owner = Owner::findByIdentifier((string) $account['username']);
                }
            } else {
                $owner = Owner::findByIdentifier($cleanId);
                if ($owner !== null) {
                    $oId = (int) ($owner['owner_id'] ?? 0);
                    if ($oId > 0) {
                        $account = UserAccount::findByOwnerId($oId);
                        if ($account !== null && strtoupper(trim((string) ($account['access_level'] ?? ''))) !== 'OWNER') {
                            $account = null;
                        }
                    }
                    if ($account === null) {
                        $candidates = array_values(array_unique(array_filter([
                            $oId > 0 ? (string) $oId : '',
                            $oId > 0 ? 'OWN-' . str_pad((string) $oId, 5, '0', STR_PAD_LEFT) : '',
                            $oId > 0 ? 'OWN' . str_pad((string) $oId, 3, '0', STR_PAD_LEFT) : '',
                        ])));
                        foreach ($candidates as $candidate) {
                            $account = UserAccount::findByUsernameAndRole($candidate, 'OWNER');
                            if ($account !== null) {
                                break;
                            }
                        }
                    }
                }
            }
        } catch (PDOException|RuntimeException $exception) {
            Security::auditLog('db_error', ['portal' => 'owner', 'error' => $exception->getMessage()]);
            return $this->fail(503, 'Authentication service is temporarily unavailable.');
        }

        if ($account === null || $owner === null) {
            Security::equalizeTiming();
            $this->recordFailure('owner', $cleanId, 'account_not_found');
            return $this->fail(401, self::GENERIC_LOGIN_ERROR);
        }

        $verification = Security::verifyPassword($password, (string) ($account['password'] ?? ''));
        if (!$verification['valid']) {
            $this->recordFailure('owner', $cleanId, 'invalid_password');
            return $this->fail(401, self::GENERIC_LOGIN_ERROR);
        }

        $userId = (int) ($account['user_id'] ?? 0);
        $ownerId = (int) ($owner['owner_id'] ?? 0);
        $ownerName = (string) ($owner['name'] ?? ('Owner #' . $ownerId));
        $accountUsername = (string) ($account['username'] ?? '');
        $ownerStatus = strtolower(trim((string) ($owner['status'] ?? 'active')));

        if ($ownerStatus === 'suspended') {
            Security::auditLog('login_blocked_suspended', [
                'portal' => 'owner',
                'user_id' => $userId,
                'owner_id' => $ownerId,
            ]);
            UserActivityLog::record([
                'actor_type' => 'OWNER',
                'actor_user_id' => $userId,
                'actor_username' => $accountUsername,
                'actor_name' => $ownerName,
                'action_type' => 'LOGIN',
                'module' => 'auth',
                'target_table' => 'owner',
                'target_record_id' => $ownerId,
                'description' => 'Blocked login: owner status is suspended',
                'action_status' => 'FAILED',
            ]);
            return $this->fail(403, 'Your owner account is currently suspended. Please contact fleet administration.');
        }

        if ((int) ($account['is_active'] ?? 1) === 0 || $ownerStatus !== 'active') {
            Security::auditLog('login_blocked_inactive', [
                'portal' => 'owner',
                'user_id' => $userId,
                'owner_id' => $ownerId,
            ]);
            UserActivityLog::record([
                'actor_type' => 'OWNER',
                'actor_user_id' => $userId,
                'actor_username' => $accountUsername,
                'actor_name' => $ownerName,
                'action_type' => 'LOGIN',
                'module' => 'auth',
                'target_table' => 'owner',
                'target_record_id' => $ownerId,
                'description' => 'Blocked login: owner account is inactive',
                'action_status' => 'FAILED',
            ]);
            return $this->fail(403, 'Your owner account is currently inactive. Please contact fleet administration.');
        }

        $effectiveHash = (string) ($account['password'] ?? '');
        if ($verification['needsRehash'] && $userId > 0) {
            $effectiveHash = $this->upgradeAccountPassword($userId, $accountUsername, 'OWNER', $password, false) ?? $effectiveHash;
        }

        $mustChange = (int) ($account['must_change_credentials'] ?? 0) === 1;
        if (!$mustChange && $userId > 0) {
            try {
                UserAccount::touchLastLogin($userId);
            } catch (PDOException|RuntimeException $exception) {
                // Non-fatal
            }
        }

        $this->clearRateLimits('owner', $cleanId);
        Security::auditLog('login_success', [
            'portal' => 'owner',
            'user_id' => $userId,
            'owner_id' => $ownerId,
            'first_login' => $mustChange,
        ]);
        UserActivityLog::record([
            'actor_type' => 'OWNER',
            'actor_user_id' => $userId,
            'actor_username' => $accountUsername,
            'actor_name' => $ownerName,
            'action_type' => 'LOGIN',
            'module' => 'auth',
            'target_table' => 'user_account',
            'target_record_id' => $userId,
            'description' => $mustChange ? 'Owner signed in (first-login credential change required)' : 'Owner signed in',
            'action_status' => 'SUCCESS',
        ]);

        return [
            'ok' => true,
            'status' => 200,
            'user' => [
                'user_id' => $userId,
                'role' => 'owner',
                'username' => $accountUsername,
                'owner_id' => $ownerId,
                'name' => $ownerName,
                'nic' => Security::displayNic($owner['nic_number'] ?? null, ''),
                'nic_hash' => (string) ($owner['nic_number'] ?? ''),
                'phone' => (string) ($owner['contact'] ?? ''),
                'access_level' => 'OWNER',
                'must_change_credentials' => $mustChange,
                '_pw_sig' => Security::passwordSignature($effectiveHash),
            ],
            'error' => null,
        ];
    }

    /**
     * Complete an owner's mandatory first-login credential update (new username & password).
     *
     * @param array<string, mixed> $sessionUser
     * @return array{ok: bool, status: int, user: ?array<string, mixed>, error: ?string}
     */
    public function completeOwnerFirstLogin(
        array $sessionUser,
        string $newUsername,
        string $newPassword,
        string $confirmPassword
    ): array {
        $userId = (int) ($sessionUser['user_id'] ?? 0);
        if ($userId <= 0) {
            return $this->fail(401, 'Your session has expired. Please sign in again.');
        }

        $cleanUsername = trim($newUsername);
        if (strlen($cleanUsername) < 4 || strlen($cleanUsername) > 50) {
            return $this->fail(422, 'Username must be between 4 and 50 characters.');
        }
        if (preg_match('/^[A-Za-z0-9._-]+$/', $cleanUsername) !== 1) {
            return $this->fail(422, 'Username may only contain letters, numbers, dots, underscores, and hyphens.');
        }

        if (strlen($newPassword) < 8 || strlen($newPassword) > self::MAX_PASSWORD_LEN) {
            return $this->fail(422, 'New password must be between 8 and 72 characters long.');
        }
        if (!hash_equals($newPassword, $confirmPassword)) {
            return $this->fail(422, 'New password and confirmation do not match.');
        }

        $storedNic = (string) ($sessionUser['nic_hash'] ?? '');
        if ($storedNic !== '' && Security::verifyNic($newPassword, $storedNic)) {
            return $this->fail(422, 'New password must be different from your NIC number.');
        }
        if ($storedNic !== '' && Security::verifyNic($cleanUsername, $storedNic)) {
            return $this->fail(422, 'For your privacy, choose a username different from your NIC number (you can still sign in using your NIC).');
        }

        try {
            $account = UserAccount::findById($userId);
            if ($account === null || strtoupper(trim((string) ($account['access_level'] ?? ''))) !== 'OWNER') {
                return $this->fail(404, 'Owner account not found.');
            }

            $sameAsOld = Security::verifyPassword($newPassword, (string) ($account['password'] ?? ''));
            if ($sameAsOld['valid']) {
                return $this->fail(422, 'Please choose a new password different from your initial password.');
            }

            if (UserAccount::usernameExists($cleanUsername, $userId)) {
                return $this->fail(409, 'That username is already taken. Please choose a different username.');
            }

            $newHash = Security::hashPassword($newPassword);
            UserAccount::completeFirstLogin($userId, $cleanUsername, $newHash);

            Security::auditLog('owner_first_login_completed', [
                'user_id' => $userId,
                'owner_id' => $sessionUser['owner_id'] ?? '',
                'old_username' => Security::redactIfNic((string) ($account['username'] ?? '')),
                'new_username' => $cleanUsername,
            ]);
            UserActivityLog::record([
                'actor_type' => 'OWNER',
                'actor_user_id' => $userId,
                'actor_username' => $cleanUsername,
                'actor_name' => (string) ($sessionUser['name'] ?? ''),
                'action_type' => 'FIRST_LOGIN_UPDATE',
                'module' => 'auth',
                'target_table' => 'user_account',
                'target_record_id' => $userId,
                'description' => 'Owner completed first-login username and password setup',
                'old_values' => ['username' => $account['username'] ?? ''],
                'new_values' => ['username' => $cleanUsername],
                'action_status' => 'SUCCESS',
            ]);

            $updatedUser = $sessionUser;
            $updatedUser['username'] = $cleanUsername;
            $updatedUser['must_change_credentials'] = false;
            $updatedUser['_pw_sig'] = Security::passwordSignature($newHash);

            return [
                'ok' => true,
                'status' => 200,
                'user' => $updatedUser,
                'error' => null,
            ];
        } catch (PDOException $exception) {
            $code = (int) ($exception->errorInfo[1] ?? 0);
            if ($code === 1062) {
                return $this->fail(409, 'That username is already taken. Please choose a different username.');
            }
            Security::auditLog('db_error', ['action' => 'owner_first_login', 'error' => $exception->getMessage()]);
            return $this->fail(500, 'Could not update credentials. Please try again.');
        } catch (RuntimeException $exception) {
            return $this->fail(500, 'Could not update credentials. Please try again.');
        }
    }

    /**
     * @return array{ok: bool, status: int, user: null, error: string}|null
     */
    private function checkRateLimits(string $portal, string $identifier): ?array
    {
        $ip = Security::clientIp();
        $rateId = hash('sha256', strtolower($identifier));
        $ipKey = 'login_ip:' . $portal . ':' . $ip;
        $userKey = 'login_user:' . $portal . ':' . $ip . ':' . $rateId;

        $ipStatus = $this->rateLimiter->check($ipKey, self::IP_MAX_ATTEMPTS, self::WINDOW_SECONDS);
        $userStatus = $this->rateLimiter->check($userKey, self::USER_MAX_ATTEMPTS, self::WINDOW_SECONDS);

        if (!$ipStatus['allowed'] || !$userStatus['allowed']) {
            $retryAfter = max($ipStatus['retryAfter'], $userStatus['retryAfter']);
            $minutes = (int) ceil($retryAfter / 60);
            $safeId = Security::redactIfNic($identifier);

            Security::auditLog('login_locked', [
                'portal' => $portal,
                'identifier' => strpos($safeId, '*') !== false ? $safeId : strtolower($safeId),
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
        $rateId = hash('sha256', strtolower($identifier));
        $safeId = Security::redactIfNic($identifier);
        $logId = strpos($safeId, '*') !== false ? $safeId : strtolower($safeId);

        $this->rateLimiter->hit('login_ip:' . $portal . ':' . $ip, self::WINDOW_SECONDS);
        $this->rateLimiter->hit('login_user:' . $portal . ':' . $ip . ':' . $rateId, self::WINDOW_SECONDS);

        Security::auditLog('login_failed', [
            'portal' => $portal,
            'identifier' => $logId,
            'reason' => $reason,
        ]);
        UserActivityLog::record([
            'actor_type' => strtoupper($portal),
            'actor_username' => $logId,
            'action_type' => 'LOGIN',
            'module' => 'auth',
            'target_table' => $portal === 'admin' ? 'admin_user_account' : 'user_account',
            'description' => "Failed login attempt ({$reason})",
            'action_status' => 'FAILED',
        ]);
    }

    private function clearRateLimits(string $portal, string $identifier): void
    {
        $ip = Security::clientIp();
        $rateId = hash('sha256', strtolower($identifier));
        $this->rateLimiter->clear('login_user:' . $portal . ':' . $ip . ':' . $rateId);
    }

    private function upgradeAccountPassword(
        int $userId,
        string $username,
        string $accessLevel,
        string $plain,
        bool $isAdminAccount
    ): ?string {
        try {
            $newHash = Security::hashPassword($plain);
            if ($isAdminAccount) {
                AdminUserAccount::updatePasswordHash($userId, $newHash);
            } else {
                UserAccount::updatePasswordHash($userId, $newHash);
            }
            Security::auditLog('password_upgraded', [
                'user_id' => $userId,
                'username' => $username,
                'access_level' => $accessLevel,
            ]);
            return $newHash;
        } catch (PDOException|RuntimeException $exception) {
            // Do not fail login if opportunistic rehash fails
            return null;
        }
    }

    /**
     * @return array{ok: false, status: int, user: null, error: string}
     */
    private function fail(int $status, string $message): array
    {
        return [
            'ok' => false,
            'status' => $status,
            'user' => null,
            'error' => $message,
        ];
    }
}
