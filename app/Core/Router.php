<?php
declare(strict_types=1);

namespace App\Core;

final class Router
{
    /** @var array<string, callable> */
    private array $routes = [];

    public function get(string $path, callable $handler): void
    {
        $this->routes['GET ' . $path] = $handler;
    }

    public function post(string $path, callable $handler): void
    {
        $this->routes['POST ' . $path] = $handler;
    }

    public static function basePath(): string
    {
        $script = str_replace('\\', '/', (string) ($_SERVER['SCRIPT_NAME'] ?? '/index.php'));
        $base = rtrim(dirname($script), '/');
        return $base === '.' || $base === '/' ? '' : $base;
    }

    public static function path(string $basePath): string
    {
        $path = parse_url((string) ($_SERVER['REQUEST_URI'] ?? '/'), PHP_URL_PATH) ?: '/';
        if ($basePath !== '' && ($path === $basePath || str_starts_with($path, $basePath . '/'))) {
            $path = substr($path, strlen($basePath)) ?: '/';
        }
        return $path === '/index.php' ? '/' : $path;
    }

    public function dispatch(string $method, string $path): bool
    {
        $handler = $this->routes[strtoupper($method) . ' ' . $path] ?? null;
        if ($handler === null) {
            return false;
        }
        $handler();
        return true;
    }
}
