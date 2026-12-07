<?php

declare(strict_types=1);

namespace Ledger\Http;

/**
 * Minimal regex router. Path parameters are written as {name} and match one path segment.
 */
final class Router
{
    /** @var list<array{method: string, regex: string, handler: callable, auth: bool}> */
    private array $routes = [];

    public function add(string $method, string $pattern, callable $handler, bool $auth = true): void
    {
        $regex = preg_replace('/\\\\\{(\w+)\\\\\}/', '(?P<$1>[^/]+)', preg_quote($pattern, '#'));
        $this->routes[] = [
            'method' => $method,
            'regex' => '#^' . $regex . '$#D',
            'handler' => $handler,
            'auth' => $auth,
        ];
    }

    /**
     * @return array{handler: callable, auth: bool, params: array<string, string>}|null
     */
    public function match(string $method, string $path): ?array
    {
        foreach ($this->routes as $route) {
            if ($route['method'] !== $method || preg_match($route['regex'], $path, $m) !== 1) {
                continue;
            }
            $params = array_filter($m, 'is_string', ARRAY_FILTER_USE_KEY);
            return ['handler' => $route['handler'], 'auth' => $route['auth'], 'params' => $params];
        }
        return null;
    }
}
