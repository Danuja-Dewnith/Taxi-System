<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Models\UserActivityLog;
use App\Services\AuthService;
use Core\Controller;
use Core\Security;

class AuthController extends Controller
{
    private AuthService $authService;

    public function __construct(array $appConfig = [], string $basePath = '')
    {
        parent::__construct($appConfig, $basePath);
        $this->authService = new AuthService();
    }

    public function driverLogin(): void
    {
        Security::sendNoCacheHeaders();
        $user = $this->authUser();
        if ($user !== null && ($user['role'] ?? '') === 'driver') {
            $target = !empty($user['must_change_credentials']) ? '/driver/first-login' : '/driver/dashboard';
            $this->redirect($target);
        }

        $this->renderForDevice('driver_login', 'driver/mobile/login', [], null);
    }

    public function driverFirstLogin(): void
    {
        $user = $this->requireRole('driver', true);
        if (empty($user['must_change_credentials'])) {
            $this->redirect('/driver/dashboard');
        }

        $oldUsername = (string) ($_SESSION['_first_login_username'] ?? $user['username'] ?? '');
        unset($_SESSION['_first_login_username']);

        $this->renderForDevice('driver/first_login', 'driver/mobile/first_login', [
            'sessionUser' => $user,
            'oldUsername' => $oldUsername,
        ], null, null);
    }

    public function submitDriverFirstLogin(): void
    {
        $user = $this->requireRole('driver', true);
        if (empty($user['must_change_credentials'])) {
            $this->redirect('/driver/dashboard');
        }

        if (!$this->verifyPostCsrf()) {
            Security::auditLog('csrf_failed', ['portal' => 'driver_first_login']);
            $this->redirect('/driver/first-login', 'error', 'Session expired. Please try again.');
        }

        $newUsername = (string) ($_POST['new_username'] ?? '');
        $newPassword = (string) ($_POST['new_password'] ?? '');
        $confirmPassword = (string) ($_POST['confirm_password'] ?? '');

        $result = $this->authService->completeDriverFirstLogin($user, $newUsername, $newPassword, $confirmPassword);
        if (!$result['ok'] || $result['user'] === null) {
            $_SESSION['_first_login_username'] = trim($newUsername);
            $this->redirect('/driver/first-login', 'error', $result['error'] ?? 'Could not update credentials.');
        }

        Security::establishAuthSession($result['user']);
        $this->redirect('/driver/dashboard', 'success', 'Your username and password have been updated. Welcome to AASL Taxi Go!');
    }

    public function ownerLogin(): void
    {
        Security::sendNoCacheHeaders();
        $user = $this->authUser();
        if ($user !== null && ($user['role'] ?? '') === 'owner') {
            $target = !empty($user['must_change_credentials']) ? '/owner/first-login' : '/owner/dashboard';
            $this->redirect($target);
        }

        $this->renderForDevice('owner_login', 'owner/mobile/login', [], null);
    }

    public function ownerFirstLogin(): void
    {
        $user = $this->requireRole('owner', true);
        if (empty($user['must_change_credentials'])) {
            $this->redirect('/owner/dashboard');
        }

        $oldUsername = (string) ($_SESSION['_owner_first_login_username'] ?? $user['username'] ?? '');
        unset($_SESSION['_owner_first_login_username']);

        $this->renderForDevice('owner/first_login', 'owner/mobile/first_login', [
            'sessionUser' => $user,
            'oldUsername' => $oldUsername,
        ], null, null);
    }

    public function submitOwnerFirstLogin(): void
    {
        $user = $this->requireRole('owner', true);
        if (empty($user['must_change_credentials'])) {
            $this->redirect('/owner/dashboard');
        }

        if (!$this->verifyPostCsrf()) {
            Security::auditLog('csrf_failed', ['portal' => 'owner_first_login']);
            $this->redirect('/owner/first-login', 'error', 'Session expired. Please try again.');
        }

        $newUsername = (string) ($_POST['new_username'] ?? '');
        $newPassword = (string) ($_POST['new_password'] ?? '');
        $confirmPassword = (string) ($_POST['confirm_password'] ?? '');

        $result = $this->authService->completeOwnerFirstLogin($user, $newUsername, $newPassword, $confirmPassword);
        if (!$result['ok'] || $result['user'] === null) {
            $_SESSION['_owner_first_login_username'] = trim($newUsername);
            $this->redirect('/owner/first-login', 'error', $result['error'] ?? 'Could not update credentials.');
        }

        Security::establishAuthSession($result['user']);
        $this->redirect('/owner/dashboard', 'success', 'Your username and password have been updated. Welcome to AASL Taxi Go!');
    }

    public function submitOwnerLogin(): void
    {
        if (!$this->verifyPostCsrf()) {
            Security::auditLog('csrf_failed', ['portal' => 'owner']);
            $this->json(['error' => 'Session expired. Please refresh the page and try again.'], 419);
            return;
        }

        $username = (string) ($_POST['username'] ?? '');
        $password = (string) ($_POST['password'] ?? '');

        $result = $this->authService->attemptOwnerLogin($username, $password);
        if (!$result['ok'] || $result['user'] === null) {
            $this->json(['error' => $result['error'] ?? 'Sign-in failed.'], $result['status']);
            return;
        }

        Security::establishAuthSession($result['user']);

        $redirectPath = !empty($result['user']['must_change_credentials'])
            ? '/owner/first-login'
            : '/owner/dashboard';

        $this->json([
            'ok' => true,
            'redirect' => $this->url($redirectPath),
        ]);
    }

    public function adminLogin(): void
    {
        Security::sendNoCacheHeaders();
        $user = $this->authUser();
        if ($user !== null) {
            $role = (string) ($user['role'] ?? '');
            if ($role === 'admin') {
                $target = !empty($user['must_change_credentials']) ? '/admin/first-login' : '/admin/dashboard';
                $this->redirect($target);
            }
            if ($role === 'operator') {
                $target = !empty($user['must_change_credentials']) ? '/operator/first-login' : '/operator/dashboard';
                $this->redirect($target);
            }
        }

        $this->render('admin_login', [], null);
    }

    public function adminFirstLogin(): void
    {
        $user = $this->requireRole('admin', true);
        if (empty($user['must_change_credentials'])) {
            $this->redirect('/admin/dashboard');
        }

        $oldUsername = (string) ($_SESSION['_staff_first_login_username'] ?? $user['username'] ?? '');
        unset($_SESSION['_staff_first_login_username']);

        $this->render('operator/first_login', [
            'sessionUser' => $user,
            'oldUsername' => $oldUsername,
            'formAction' => '/admin/first-login',
            'portalLabel' => 'Admin Portal',
        ], null);
    }

    public function submitAdminFirstLogin(): void
    {
        $user = $this->requireRole('admin', true);
        if (empty($user['must_change_credentials'])) {
            $this->redirect('/admin/dashboard');
        }

        if (!$this->verifyPostCsrf()) {
            Security::auditLog('csrf_failed', ['portal' => 'admin_first_login']);
            $this->redirect('/admin/first-login', 'error', 'Session expired. Please try again.');
        }

        $newUsername = (string) ($_POST['new_username'] ?? '');
        $newPassword = (string) ($_POST['new_password'] ?? '');
        $confirmPassword = (string) ($_POST['confirm_password'] ?? '');

        $result = $this->authService->completeStaffFirstLogin($user, $newUsername, $newPassword, $confirmPassword);
        if (!$result['ok'] || $result['user'] === null) {
            $_SESSION['_staff_first_login_username'] = trim($newUsername);
            $this->redirect('/admin/first-login', 'error', $result['error'] ?? 'Could not update credentials.');
        }

        Security::establishAuthSession($result['user']);
        $this->redirect('/admin/dashboard', 'success', 'Your username and password have been updated. Welcome to AASL Taxi Go!');
    }

    public function operatorFirstLogin(): void
    {
        $user = $this->requireRole('operator', true);
        if (empty($user['must_change_credentials'])) {
            $this->redirect('/operator/dashboard');
        }

        $oldUsername = (string) ($_SESSION['_operator_first_login_username'] ?? $user['username'] ?? '');
        unset($_SESSION['_operator_first_login_username']);

        $this->render('operator/first_login', [
            'sessionUser' => $user,
            'oldUsername' => $oldUsername,
            'formAction' => '/operator/first-login',
            'portalLabel' => 'Operator Portal',
        ], null);
    }

    public function submitOperatorFirstLogin(): void
    {
        $user = $this->requireRole('operator', true);
        if (empty($user['must_change_credentials'])) {
            $this->redirect('/operator/dashboard');
        }

        if (!$this->verifyPostCsrf()) {
            Security::auditLog('csrf_failed', ['portal' => 'operator_first_login']);
            $this->redirect('/operator/first-login', 'error', 'Session expired. Please try again.');
        }

        $newUsername = (string) ($_POST['new_username'] ?? '');
        $newPassword = (string) ($_POST['new_password'] ?? '');
        $confirmPassword = (string) ($_POST['confirm_password'] ?? '');

        $result = $this->authService->completeOperatorFirstLogin($user, $newUsername, $newPassword, $confirmPassword);
        if (!$result['ok'] || $result['user'] === null) {
            $_SESSION['_operator_first_login_username'] = trim($newUsername);
            $this->redirect('/operator/first-login', 'error', $result['error'] ?? 'Could not update credentials.');
        }

        Security::establishAuthSession($result['user']);
        $this->redirect('/operator/dashboard', 'success', 'Your username and password have been updated. Welcome to AASL Taxi Go!');
    }

    public function submitDriverLogin(): void
    {
        if (!$this->verifyPostCsrf()) {
            Security::auditLog('csrf_failed', ['portal' => 'driver']);
            $this->json(['error' => 'Session expired. Please refresh the page and try again.'], 419);
            return;
        }

        $username = (string) ($_POST['username'] ?? '');
        $password = (string) ($_POST['password'] ?? '');

        $result = $this->authService->attemptDriverLogin($username, $password);
        if (!$result['ok'] || $result['user'] === null) {
            $this->json(['error' => $result['error'] ?? 'Sign-in failed.'], $result['status']);
            return;
        }

        Security::establishAuthSession($result['user']);

        $redirectPath = !empty($result['user']['must_change_credentials'])
            ? '/driver/first-login'
            : '/driver/dashboard';

        $this->json([
            'ok' => true,
            'redirect' => $this->url($redirectPath),
        ]);
    }

    public function submitAdminLogin(): void
    {
        if (!$this->verifyPostCsrf()) {
            Security::auditLog('csrf_failed', ['portal' => 'admin']);
            $this->json(['error' => 'Session expired. Please refresh the page and try again.'], 419);
            return;
        }

        $username = (string) ($_POST['username'] ?? '');
        $password = (string) ($_POST['password'] ?? '');

        $result = $this->authService->attemptAdminLogin($username, $password);
        if (!$result['ok'] || $result['user'] === null) {
            $this->json(['error' => $result['error'] ?? 'Sign-in failed.'], $result['status']);
            return;
        }

        Security::establishAuthSession($result['user']);

        $redirectPath = ($result['user']['role'] ?? '') === 'operator'
            ? (!empty($result['user']['must_change_credentials']) ? '/operator/first-login' : '/operator/dashboard')
            : (!empty($result['user']['must_change_credentials']) ? '/admin/first-login' : '/admin/dashboard');

        $this->json([
            'ok' => true,
            'redirect' => $this->url($redirectPath),
        ]);
    }

    public function logout(): void
    {
        if (!$this->verifyPostCsrf()) {
            Security::auditLog('csrf_failed', ['action' => 'logout']);
            $this->redirect('/', 'error', 'Invalid sign-out request.');
        }

        $user = $this->authUser();
        if ($user !== null) {
            Security::auditLog('logout', [
                'role' => $user['role'] ?? 'unknown',
                'username' => $user['username'] ?? 'unknown',
            ]);
            UserActivityLog::record([
                'actor_type' => strtoupper((string) ($user['role'] ?? 'USER')),
                'actor_user_id' => isset($user['user_id']) ? (int) $user['user_id'] : null,
                'actor_username' => (string) ($user['username'] ?? ''),
                'actor_name' => (string) ($user['name'] ?? ''),
                'action_type' => 'LOGOUT',
                'module' => 'auth',
                'description' => 'User signed out',
                'action_status' => 'SUCCESS',
            ]);
        }

        Security::destroyAuthSession();
        $this->redirect('/');
    }

    public function forgotPassword(): void
    {
        $role = isset($_GET['role']) && is_string($_GET['role']) ? strtolower(trim($_GET['role'])) : 'driver';
        $target = $role === 'admin'
            ? '/admin/login'
            : ($role === 'owner' ? '/owner/login' : '/driver/login');
        $this->redirect($target, 'info', 'Please contact fleet administration to reset your password.');
    }

    public function redirectToDriverLogin(): void
    {
        $this->redirect('/driver/login');
    }

    public function redirectToAdminLogin(): void
    {
        $this->redirect('/admin/login');
    }

    public function redirectToHome(): void
    {
        $this->redirect('/');
    }

    private function verifyPostCsrf(): bool
    {
        $token = $_POST['_token'] ?? ($_SERVER['HTTP_X_CSRF_TOKEN'] ?? null);
        return $this->verifyCsrf(is_string($token) ? $token : null);
    }
}
