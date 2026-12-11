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
    protected function requireRole(string $role): array
    {
        Security::sendNoCacheHeaders();
        $user = Security::currentAuthUser();
        $loginPath = $role === 'driver' ? '/driver/login' : '/admin/login';

        if ($user === null) {
            Security::auditLog('unauthorized_access', [
                'required_role' => $role,
                'reason' => 'unauthenticated',
                'uri' => (string) ($_SERVER['REQUEST_URI'] ?? ''),
            ]);
            $this->redirect($loginPath, 'info', 'Please sign in to access this portal.');
        }

        $actualRole = (string) ($user['role'] ?? '');
        if ($actualRole !== $role) {
            Security::auditLog('unauthorized_access', [
                'required_role' => $role,
                'actual_role' => $actualRole !== '' ? $actualRole : 'none',
                'username' => $user['username'] ?? 'unknown',
                'uri' => (string) ($_SERVER['REQUEST_URI'] ?? ''),
            ]);

            $roleDashboards = [
                'admin' => '/admin/dashboard',
                'operator' => '/operator/dashboard',
                'driver' => '/driver/dashboard',
            ];
            $target = $roleDashboards[$actualRole] ?? $loginPath;
            $this->redirect($target, 'error', 'You do not have permission to access that portal.');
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
