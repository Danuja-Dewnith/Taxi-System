<?php

declare(strict_types=1);

namespace Core;

use RuntimeException;

class Controller
{
    protected array $appConfig;
    protected string $basePath;

    public function __construct(array $appConfig = [], string $basePath = '')
    {
        $this->appConfig = $appConfig;
        $this->basePath = rtrim($basePath, '/');
    }

    protected function render(string $view, array $data = [], ?string $layout = 'main'): void
    {
        $viewsRoot = realpath(dirname(__DIR__) . '/app/Views');
        if ($viewsRoot === false) {
            throw new RuntimeException('Views directory not found.');
        }

        $viewPath = $this->resolveViewPath($viewsRoot, $view);

        $helpers = [
            'appConfig' => $this->appConfig,
            'basePath' => $this->basePath,
            'csrfToken' => $this->csrfToken(),
            'cspNonce' => Security::cspNonce(),
            'flash' => $this->pullFlash(),
            'authUser' => Security::currentAuthUser(),
            'e' => static fn($value): string => htmlspecialchars((string) $value, ENT_QUOTES, 'UTF-8'),
            'url' => fn(string $path = '/'): string => $this->url($path),
            'asset' => fn(string $path): string => $this->url('/' . ltrim($path, '/')),
        ];

        $shared = array_merge($helpers, $data);
        $content = $this->renderFile($viewPath, $shared);

        if ($layout === null || $layout === '') {
            echo $content;
            return;
        }

        $layoutPath = $this->resolveViewPath($viewsRoot, 'layouts/' . $layout);
        echo $this->renderFile($layoutPath, array_merge($shared, ['content' => $content]));
    }

    /**
     * Detect phone vs laptop. Order: ?view= override (cookie) > Sec-CH-UA-Mobile > User-Agent.
     */
    protected function isMobileRequest(): bool
    {
        $override = isset($_GET['view']) && is_string($_GET['view']) ? strtolower($_GET['view']) : '';
        if (in_array($override, ['mobile', 'desktop', 'auto'], true) && !headers_sent()) {
            setcookie('view_mode', $override, [
                'expires' => $override === 'auto' ? time() - 3600 : time() + 86400 * 30,
                'path' => '/',
                'samesite' => 'Lax',
            ]);
            $_COOKIE['view_mode'] = $override;
        }
        $mode = (string) ($_COOKIE['view_mode'] ?? '');
        if ($mode === 'mobile') {
            return true;
        }
        if ($mode === 'desktop') {
            return false;
        }

        $ch = trim((string) ($_SERVER['HTTP_SEC_CH_UA_MOBILE'] ?? ''));
        if ($ch === '?1') {
            return true;
        }
        if ($ch === '?0') {
            return false;
        }

        $ua = (string) ($_SERVER['HTTP_USER_AGENT'] ?? '');
        return preg_match('/iPhone|iPod|Android.*Mobile|Windows Phone|IEMobile|Opera Mini|BlackBerry|webOS|Mobile/i', $ua) === 1;
    }

    /**
     * Render the mobile view on phones and the desktop view elsewhere, on the same URL.
     */
    protected function renderForDevice(string $desktopView, string $mobileView, array $data = [], ?string $layout = null, ?string $mobileLayout = null): void
    {
        if (!headers_sent()) {
            header('Vary: User-Agent, Sec-CH-UA-Mobile, Cookie');
        }
        if ($this->isMobileRequest()) {
            $this->render($mobileView, $data, $mobileLayout);
            return;
        }
        $this->render($desktopView, $data, $layout);
    }

    /**
     * @param array<string, mixed> $payload
     */
    protected function json(array $payload, int $status = 200): void
    {
        Security::sendNoCacheHeaders();
        http_response_code($status);
        header('Content-Type: application/json; charset=UTF-8');
        echo json_encode($payload, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
    }

    /**
     * @return array<string, mixed>|null
     */
    protected function authUser(): ?array
    {
        return Security::currentAuthUser();
    }

    /**
     * Enforce that the current visitor is authenticated with the exact required role.
     *
     * @return array<string, mixed>
     */
    protected function requireRole(string $role, bool $allowFirstLogin = false): array
    {
        return $this->requireAnyRole([$role], $allowFirstLogin);
    }

    /**
     * Enforce that the current visitor is authenticated with one of the allowed roles.
     *
     * @param array<int, string> $roles
     * @return array<string, mixed>
     */
    protected function requireAnyRole(array $roles, bool $allowFirstLogin = false): array
    {
        Security::sendNoCacheHeaders();
        $user = Security::currentAuthUser();
        $primaryRole = (string) ($roles[0] ?? 'admin');
        $loginPath = $primaryRole === 'driver'
            ? '/driver/login'
            : ($primaryRole === 'owner' ? '/owner/login' : '/admin/login');

        if ($user === null) {
            Security::auditLog('unauthorized_access', [
                'required_roles' => $roles,
                'reason' => 'unauthenticated',
                'uri' => (string) ($_SERVER['REQUEST_URI'] ?? ''),
            ]);
            $this->redirect($loginPath, 'info', 'Please sign in to access this portal.');
        }

        $actualRole = (string) ($user['role'] ?? '');
        if (!in_array($actualRole, $roles, true)) {
            Security::auditLog('unauthorized_access', [
                'required_roles' => $roles,
                'actual_role' => $actualRole !== '' ? $actualRole : 'none',
                'username' => $user['username'] ?? 'unknown',
                'uri' => (string) ($_SERVER['REQUEST_URI'] ?? ''),
            ]);

            $roleDashboards = [
                'admin' => !empty($user['must_change_credentials']) ? '/admin/first-login' : '/admin/dashboard',
                'operator' => !empty($user['must_change_credentials']) ? '/operator/first-login' : '/operator/dashboard',
                'driver' => !empty($user['must_change_credentials']) ? '/driver/first-login' : '/driver/dashboard',
                'owner' => !empty($user['must_change_credentials']) ? '/owner/first-login' : '/owner/dashboard',
            ];
            $target = $roleDashboards[$actualRole] ?? $loginPath;
            $this->redirect($target, 'error', 'You do not have permission to access that portal.');
        }

        if ($actualRole === 'admin' && !$allowFirstLogin && !empty($user['must_change_credentials'])) {
            $this->redirect('/admin/first-login', 'info', 'Please set a new username and password before continuing.');
        }

        if ($actualRole === 'operator' && !$allowFirstLogin && !empty($user['must_change_credentials'])) {
            $this->redirect('/operator/first-login', 'info', 'Please set a new username and password before continuing.');
        }

        if ($actualRole === 'driver' && !$allowFirstLogin && !empty($user['must_change_credentials'])) {
            $this->redirect('/driver/first-login', 'info', 'Please set a new username and password before continuing.');
        }

        if ($actualRole === 'owner' && !$allowFirstLogin && !empty($user['must_change_credentials'])) {
            $this->redirect('/owner/first-login', 'info', 'Please set a new username and password before continuing.');
        }

        return $user;
    }

    /**
     * Enforce that the current visitor is an authenticated admin-portal user
     * with one of the allowed `access_level` values.
     *
     * @param array<int, string> $levels
     * @return array<string, mixed>
     */
    protected function requireAccessLevel(array $levels): array
    {
        $user = $this->requireRole('admin');
        $actual = strtoupper(trim((string) ($user['access_level'] ?? '')));
        $allowed = array_map(static fn(string $level): string => strtoupper(trim($level)), $levels);

        if ($actual === '' || !in_array($actual, $allowed, true)) {
            Security::auditLog('unauthorized_access', [
                'required_levels' => $allowed,
                'actual_level' => $actual !== '' ? $actual : 'none',
                'username' => $user['username'] ?? 'unknown',
                'uri' => (string) ($_SERVER['REQUEST_URI'] ?? ''),
            ]);
            $this->redirect('/admin/dashboard', 'error', 'You do not have permission to open that page.');
        }

        return $user;
    }

    protected function redirect(string $path, ?string $flashType = null, ?string $flashMessage = null): void
    {
        if ($flashType !== null && $flashMessage !== null) {
            $_SESSION['_flash'] = [
                'type' => $flashType,
                'message' => $flashMessage,
            ];
        }

        header('Location: ' . $this->url($path), true, 302);
        exit;
    }

    protected function url(string $path = '/'): string
    {
        $normalizedPath = '/' . ltrim($path, '/');
        if ($this->basePath === '') {
            return $normalizedPath;
        }

        $encodedBase = implode('/', array_map('rawurlencode', explode('/', $this->basePath)));
        return $encodedBase . $normalizedPath;
    }

    protected function csrfToken(): string
    {
        if (empty($_SESSION['_csrf_token']) || !is_string($_SESSION['_csrf_token'])) {
            $_SESSION['_csrf_token'] = bin2hex(random_bytes(32));
        }

        return $_SESSION['_csrf_token'];
    }

    protected function verifyCsrf(?string $token): bool
    {
        $expected = $_SESSION['_csrf_token'] ?? '';
        return is_string($token) && is_string($expected) && $expected !== '' && hash_equals($expected, $token);
    }

    private function pullFlash(): ?array
    {
        if (!isset($_SESSION['_flash']) || !is_array($_SESSION['_flash'])) {
            return null;
        }

        $flash = $_SESSION['_flash'];
        unset($_SESSION['_flash']);
        return $flash;
    }

    private function resolveViewPath(string $viewsRoot, string $relativeView): string
    {
        $clean = str_replace('\\', '/', ltrim($relativeView, '/'));
        $fullPath = realpath($viewsRoot . DIRECTORY_SEPARATOR . $clean . '.php');

        if ($fullPath === false || strpos($fullPath, $viewsRoot . DIRECTORY_SEPARATOR) !== 0) {
            throw new RuntimeException('View not found: ' . $relativeView);
        }

        return $fullPath;
    }

    private function renderFile(string $__filePath, array $__variables): string
    {
        $renderer = static function (string $file, array $vars): string {
            extract($vars, EXTR_SKIP);
            ob_start();
            require $file;
            return (string) ob_get_clean();
        };

        return $renderer($__filePath, $__variables);
    }
}
