<?php

declare(strict_types=1);

namespace App\Services;

use App\Models\Driver;
use App\Models\Turn;
use App\Models\UserAccount;
use App\Models\Vehicle;
use Core\RateLimiter;
use Core\Security;
use PDOException;
use RuntimeException;

/**
 * Security-hardened authentication service for Admin/Operator & Driver portals.
 * Uses only QueryBuilder-backed Models (zero raw SQL).
 */
class AuthService
{
    private const MAX_USERNAME_LEN = 100;
    private const MAX_PASSWORD_LEN = 256;

    private const USER_MAX_ATTEMPTS = 5;
    private const ACCOUNT_MAX_ATTEMPTS = 10; // IP-independent per-account cap against distributed brute force
    private const IP_MAX_ATTEMPTS = 15;
    private const WINDOW_SECONDS = 900; // 15 minutes

    /** @var array<int, string> */
    private const BLOCKED_WEAK_PASSWORDS = [
        'password',
        'password1',
        'password123',
        '12345678',
        '123456789',
        '1234567890',
        'qwerty123',
        'driver123',
        'owner123',
        'admin123',
        'oper1234',
        'metergo123',
        'taxigo123',
    ];

    private const GENERIC_LOGIN_ERROR = 'Invalid credentials. Please check your details and try again.';

    /** Staff access levels permitted on /admin/login */
    private const STAFF_ACCESS_LEVELS = ['ADMIN', 'OPERATOR', 'ASA_USER', 'ASA_SUP', 'DUTY_MANAGER'];
    private const OPERATOR_ACCESS_LEVELS = ['OPERATOR', 'ASA_USER'];

    /** @var array<string, bool> Per-request cache for live session validation */
    private static array $liveSessionCache = [];

    private RateLimiter $rateLimiter;

    public function __construct(?RateLimiter $rateLimiter = null)
    {
        $this->rateLimiter = $rateLimiter ?? new RateLimiter();
    }

    /**
<<<<<<< Updated upstream
     * Authenticate an administrator or operator via the Admin Portal login.
=======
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
>>>>>>> Stashed changes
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
            $account = UserAccount::findByUsernameAndRoles($cleanUser, self::STAFF_ACCESS_LEVELS);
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
        $accessLevel = strtoupper(trim((string) ($account['access_level'] ?? '')));

        if ((int) ($account['is_active'] ?? 1) === 0) {
            Security::auditLog('login_blocked_inactive', [
                'portal' => 'admin',
                'user_id' => $userId,
                'username' => $accountUsername,
            ]);
            return $this->fail(403, 'Your account is currently inactive. Please contact system administration.');
        }

        $role = in_array($accessLevel, self::OPERATOR_ACCESS_LEVELS, true) ? 'operator' : 'admin';

        $activeHash = (string) ($account['password'] ?? '');
        if ($verification['needsRehash'] && $userId > 0) {
<<<<<<< Updated upstream
            $this->upgradeAccountPassword($userId, $accountUsername, $accessLevel, $password);
=======
            $upgradedHash = $this->upgradeAccountPassword($userId, $accountUsername, $accessLevel, $password, true);
            if ($upgradedHash !== null) {
                $activeHash = $upgradedHash;
            }
>>>>>>> Stashed changes
        }

        if ($userId > 0) {
            try {
                UserAccount::touchLastLogin($userId);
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

        return [
            'ok' => true,
            'status' => 200,
            'user' => [
                'user_id' => $userId,
                'role' => $role,
                'username' => $accountUsername,
                'name' => ucfirst($accountUsername),
                'access_level' => $accessLevel,
                '_pw_sig' => Security::passwordSignature($activeHash),
            ],
            'error' => null,
        ];
    }

    /**
     * Authenticate a driver against access_level = 'DRIVER' + driver/account active status.
     * Supports signing in with custom username, NIC, mobile number, or driver ID.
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
                            (string) ($driver['nic_number'] ?? ''),
                            $dId > 0 ? (string) $dId : '',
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
        $accountUsername = (string) ($account['username'] ?? '');

        if ((int) ($account['is_active'] ?? 1) === 0 || (int) ($driver['is_active'] ?? 1) === 0) {
            Security::auditLog('login_blocked_inactive', [
                'portal' => 'driver',
                'user_id' => $userId,
                'driver_id' => $driverId,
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
                    $turnName = (string) ($turn['turn_name'] ?? Turn::formatTurnNo($turn['turn_no'] ?? ''));
                }
            }
        } catch (PDOException|RuntimeException $exception) {
            // Vehicle table optional during auth check
        }

        if ($vehicle !== null && (int) ($vehicle['is_suspended'] ?? 0) === 1) {
            Security::auditLog('login_blocked_suspended', [
                'portal' => 'driver',
                'driver_id' => $driverId,
            ]);
            return $this->fail(403, 'Your driver account is currently suspended. Please contact fleet administration.');
        }

        $activeHash = (string) ($account['password'] ?? '');
        if ($verification['needsRehash'] && $userId > 0) {
<<<<<<< Updated upstream
            $this->upgradeAccountPassword($userId, $accountUsername, 'DRIVER', $password);
=======
            $upgradedHash = $this->upgradeAccountPassword($userId, $accountUsername, 'DRIVER', $password, false);
            if ($upgradedHash !== null) {
                $activeHash = $upgradedHash;
            }
>>>>>>> Stashed changes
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

        return [
            'ok' => true,
            'status' => 200,
            'user' => [
                'user_id' => $userId,
                'role' => 'driver',
                'username' => $accountUsername,
                'driver_id' => $driverId,
                'name' => (string) ($driver['name'] ?? $driverId),
                'nic' => (string) ($driver['nic_number'] ?? ''),
                'phone' => (string) ($driver['contact'] ?? ''),
                'vehicle_no' => $vehicle !== null ? (string) ($vehicle['registration_no'] ?? '') : '',
                'vehicle_type' => $vehicle !== null ? (string) ($vehicle['vehicle_type'] ?? '') : '',
                'turn_name' => $turnName,
                'access_level' => 'DRIVER',
                'must_change_credentials' => $mustChange,
                '_pw_sig' => Security::passwordSignature($activeHash),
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

<<<<<<< Updated upstream
        if (strlen($newPassword) < 8 || strlen($newPassword) > 128) {
            return $this->fail(422, 'New password must be at least 8 characters long.');
        }
        if (!hash_equals($newPassword, $confirmPassword)) {
            return $this->fail(422, 'New password and confirmation do not match.');
        }

=======
>>>>>>> Stashed changes
        $nic = strtoupper(trim((string) ($sessionUser['nic'] ?? '')));
        $pwError = $this->validateNewPassword($newPassword, $confirmPassword, $cleanUsername, $nic);
        if ($pwError !== null) {
            return $this->fail(422, $pwError);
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
                'old_username' => $account['username'] ?? '',
                'new_username' => $cleanUsername,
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
<<<<<<< Updated upstream
=======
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
                        $nicStr = (string) ($owner['nic_number'] ?? '');
                        $candidates = array_values(array_unique(array_filter([
                            $nicStr,
                            $nicStr !== '' ? 'OWN-' . $nicStr : '',
                            $oId > 0 ? (string) $oId : '',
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

        $activeHash = (string) ($account['password'] ?? '');
        if ($verification['needsRehash'] && $userId > 0) {
            $upgradedHash = $this->upgradeAccountPassword($userId, $accountUsername, 'OWNER', $password, false);
            if ($upgradedHash !== null) {
                $activeHash = $upgradedHash;
            }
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
                'nic' => (string) ($owner['nic_number'] ?? ''),
                'phone' => (string) ($owner['contact'] ?? ''),
                'access_level' => 'OWNER',
                'must_change_credentials' => $mustChange,
                '_pw_sig' => Security::passwordSignature($activeHash),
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

        $nic = strtoupper(trim((string) ($sessionUser['nic'] ?? '')));
        $pwError = $this->validateNewPassword($newPassword, $confirmPassword, $cleanUsername, $nic);
        if ($pwError !== null) {
            return $this->fail(422, $pwError);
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
                'old_username' => $account['username'] ?? '',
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

    private function validateNewPassword(
        string $newPassword,
        string $confirmPassword,
        string $username,
        string $nic
    ): ?string {
        if (strlen($newPassword) < 8 || strlen($newPassword) > self::MAX_PASSWORD_LEN) {
            return 'New password must be between 8 and 72 characters long.';
        }
        if (!hash_equals($newPassword, $confirmPassword)) {
            return 'New password and confirmation do not match.';
        }
        if (preg_match('/[A-Za-z]/', $newPassword) !== 1 || preg_match('/\d/', $newPassword) !== 1) {
            return 'New password must contain at least one letter and one number.';
        }
        if ($nic !== '' && strcasecmp($newPassword, $nic) === 0) {
            return 'New password must be different from your NIC number.';
        }
        if ($username !== '' && strcasecmp($newPassword, $username) === 0) {
            return 'New password must be different from your username.';
        }
        if (in_array(strtolower($newPassword), self::BLOCKED_WEAK_PASSWORDS, true)) {
            return 'That password is too common. Please choose a stronger password.';
        }
        return null;
    }

    /**
>>>>>>> Stashed changes
     * @return array{ok: bool, status: int, user: null, error: string}|null
     */
    private function checkRateLimits(string $portal, string $identifier): ?array
    {
        $ip = Security::clientIp();
        $lowerId = strtolower($identifier);
        $ipKey = 'login_ip:' . $portal . ':' . $ip;
        $userKey = 'login_user:' . $portal . ':' . $ip . ':' . $lowerId;
        $acctKey = 'login_acct:' . $portal . ':' . $lowerId;

        $ipStatus = $this->rateLimiter->check($ipKey, self::IP_MAX_ATTEMPTS, self::WINDOW_SECONDS);
        $userStatus = $this->rateLimiter->check($userKey, self::USER_MAX_ATTEMPTS, self::WINDOW_SECONDS);
        $acctStatus = $this->rateLimiter->check($acctKey, self::ACCOUNT_MAX_ATTEMPTS, self::WINDOW_SECONDS);

        if (!$ipStatus['allowed'] || !$userStatus['allowed'] || !$acctStatus['allowed']) {
            $retryAfter = max($ipStatus['retryAfter'], $userStatus['retryAfter'], $acctStatus['retryAfter']);
            $minutes = (int) ceil($retryAfter / 60);

            Security::auditLog('login_locked', [
                'portal' => $portal,
                'identifier' => $lowerId,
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
        $lowerId = strtolower($identifier);
        $this->rateLimiter->hit('login_ip:' . $portal . ':' . $ip, self::WINDOW_SECONDS);
        $this->rateLimiter->hit('login_user:' . $portal . ':' . $ip . ':' . $lowerId, self::WINDOW_SECONDS);
        $this->rateLimiter->hit('login_acct:' . $portal . ':' . $lowerId, self::WINDOW_SECONDS);

        Security::auditLog('login_failed', [
            'portal' => $portal,
            'identifier' => $lowerId,
            'reason' => $reason,
        ]);
<<<<<<< Updated upstream
=======
        UserActivityLog::record([
            'actor_type' => strtoupper($portal),
            'actor_username' => $lowerId,
            'action_type' => 'LOGIN',
            'module' => 'auth',
            'target_table' => $portal === 'admin' ? 'admin_user_account' : 'user_account',
            'description' => "Failed login attempt ({$reason})",
            'action_status' => 'FAILED',
        ]);
>>>>>>> Stashed changes
    }

    private function clearRateLimits(string $portal, string $identifier): void
    {
        $ip = Security::clientIp();
        $lowerId = strtolower($identifier);
        $this->rateLimiter->clear('login_user:' . $portal . ':' . $ip . ':' . $lowerId);
        $this->rateLimiter->clear('login_acct:' . $portal . ':' . $lowerId);
    }

<<<<<<< Updated upstream
    private function upgradeAccountPassword(int $userId, string $username, string $accessLevel, string $plain): void
    {
=======
    private function upgradeAccountPassword(
        int $userId,
        string $username,
        string $accessLevel,
        string $plain,
        bool $isAdminAccount
    ): ?string {
>>>>>>> Stashed changes
        try {
            $newHash = Security::hashPassword($plain);
            UserAccount::updatePasswordHash($userId, $newHash);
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
