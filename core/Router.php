<?php

declare(strict_types=1);

namespace Core;

class Router
{
    /** @var array<string, array<int, array{pattern: string, regex: string, handler: array{0: string, 1: string}}>> */
    private array $routes = [];
    private array $appConfig;
    private string $basePath;

    public function __construct(array $appConfig = [], string $basePath = '')
    {
        $this->appConfig = $appConfig;
        $this->basePath = rtrim($basePath, '/');
    }

    /**
     * @param array{0: string, 1: string} $handler
     */
    public function get(string $path, array $handler): void
    {
        $this->addRoute('GET', $path, $handler);
    }

    /**
     * @param array{0: string, 1: string} $handler
     */
    public function post(string $path, array $handler): void
    {
        $this->addRoute('POST', $path, $handler);
    }

    public function dispatch(string $method, string $requestUri): void
    {
        $method = strtoupper($method);
        $path = $this->normalizeRequestPath($requestUri);

        foreach ($this->routes[$method] ?? [] as $route) {
            if (preg_match($route['regex'], $path, $matches) === 1) {
                $params = array_values(array_filter(
                    $matches,
                    static fn($key): bool => !is_int($key),
                    ARRAY_FILTER_USE_KEY
                ));

                [$controllerClass, $action] = $route['handler'];
                $controller = new $controllerClass($this->appConfig, $this->basePath);
                $controller->$action(...$params);
                return;
            }
        }

        http_response_code(404);
        header('Content-Type: text/html; charset=UTF-8');
        echo '<!DOCTYPE html><html lang="en"><head><meta charset="UTF-8"><title>404 Not Found</title></head>'
            . '<body style="font-family: system-ui, sans-serif; padding: 2rem;">'
            . '<h1>404 &mdash; Page Not Found</h1>'
            . '<p>No route matched <code>' . htmlspecialchars($path, ENT_QUOTES, 'UTF-8') . '</code>.</p>'
            . '</body></html>';
    }

    /**
     * @param array{0: string, 1: string} $handler
     */
    private function addRoute(string $method, string $path, array $handler): void
    {
        $normalized = '/' . trim($path, '/');
        $regex = preg_replace('/\{([a-zA-Z_][a-zA-Z0-9_]*)\}/', '(?P<$1>[^/]+)', $normalized);

        $this->routes[$method][] = [
            'pattern' => $normalized,
            'regex' => '#^' . $regex . '$#',
            'handler' => $handler,
        ];
    }

    private function normalizeRequestPath(string $requestUri): string
    {
        $rawPath = parse_url($requestUri, PHP_URL_PATH);
        $path = rawurldecode(is_string($rawPath) ? $rawPath : '/');

        if (
            $this->basePath !== ''
            && ($path === $this->basePath || strpos($path, $this->basePath . '/') === 0)
        ) {
            $path = substr($path, strlen($this->basePath));
        }

        $trimmed = trim($path, '/');
        return $trimmed === '' ? '/' : '/' . $trimmed;
    }
}
