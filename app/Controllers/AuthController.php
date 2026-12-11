<?php

declare(strict_types=1);

namespace App\Controllers;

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
            $this->redirect('/driver/dashboard');
        }

        $this->render('driver_login', [], null);
    }

    public function adminLogin(): void
    {
        Security::sendNoCacheHeaders();
        $user = $this->authUser();
        if ($user !== null) {
            $role = (string) ($user['role'] ?? '');
            if ($role === 'admin') {
                $this->redirect('/admin/dashboard');
            }
            if ($role === 'operator') {
                $this->redirect('/operator/dashboard');
            }
        }

        $this->render('admin_login', [], null);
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

        $this->json([
            'ok' => true,
            'redirect' => $this->url('/driver/dashboard'),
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
            ? '/operator/dashboard'
            : '/admin/dashboard';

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
        }

        Security::destroyAuthSession();
        $this->redirect('/', 'success', 'You have been signed out safely.');
    }

    public function forgotPassword(): void
    {
        $role = isset($_GET['role']) && is_string($_GET['role']) ? strtolower(trim($_GET['role'])) : 'driver';
        $target = $role === 'admin' ? '/admin/login' : '/driver/login';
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
