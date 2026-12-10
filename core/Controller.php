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

    protected function render(string $view, array $data = [], string $layout = 'main'): void
    {
        $viewsRoot = realpath(dirname(__DIR__) . '/app/Views');
        if ($viewsRoot === false) {
            throw new RuntimeException('Views directory not found.');
        }

        $viewPath = $this->resolveViewPath($viewsRoot, $view);
        $layoutPath = $this->resolveViewPath($viewsRoot, 'layouts/' . $layout);

        $helpers = [
            'appConfig' => $this->appConfig,
            'basePath' => $this->basePath,
            'csrfToken' => $this->csrfToken(),
            'flash' => $this->pullFlash(),
            'e' => static fn($value): string => htmlspecialchars((string) $value, ENT_QUOTES, 'UTF-8'),
            'url' => fn(string $path = '/'): string => $this->url($path),
            'asset' => fn(string $path): string => $this->url('/' . ltrim($path, '/')),
        ];

        $shared = array_merge($helpers, $data);
        $content = $this->renderFile($viewPath, $shared);

        echo $this->renderFile($layoutPath, array_merge($shared, ['content' => $content]));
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
