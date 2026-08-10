<?php

declare(strict_types=1);

namespace App\Routing;

use App\Http\Request;
use App\Http\Response;
use InvalidArgumentException;
use ReflectionClass;

class Router
{
    /** @var array<string, array<string, array|callable>> */
    private array $staticRoutes = [];

    /** @var array<string, array<int, array{pattern: string, params: list<string>, handler: array|callable}>> */
    private array $dynamicRoutes = [];

    public function get(string $path, array|callable $handler): void
    {
        $this->addRoute('GET', $path, $handler);
    }

    public function post(string $path, array|callable $handler): void
    {
        $this->addRoute('POST', $path, $handler);
    }

    public function dispatch(Request $request): Response
    {
        $path = $request->getUri();
        $method = $request->getMethod();

        if (isset($this->staticRoutes[$method][$path])) {
            return $this->handle($this->staticRoutes[$method][$path], $request);
        }

        if (isset($this->dynamicRoutes[$method])) {
            foreach ($this->dynamicRoutes[$method] as $route) {
                if (preg_match($route['pattern'], $path, $matches) !== 1) {
                    continue;
                }

                $params = [];
                foreach ($route['params'] as $index => $name) {
                    $params[] = $matches[$index + 1];
                }

                return $this->handle($route['handler'], $request, $params);
            }
        }

        return new Response(404, [], '404 Not Found');
    }

    private function addRoute(string $method, string $path, array|callable $handler): void
    {
        if (str_contains($path, '{')) {
            [$pattern, $params] = $this->compilePattern($path);
            $this->dynamicRoutes[$method][] = [
                'pattern' => $pattern,
                'params' => $params,
                'handler' => $handler,
            ];

            return;
        }

        $this->staticRoutes[$method][$path] = $handler;
    }

    /**
     * @return array{0: string, 1: list<string>}
     */
    private function compilePattern(string $path): array
    {
        $params = [];
        $quoted = preg_quote($path, '#');
        $pattern = preg_replace_callback(
            '/\\\\\{([a-zA-Z_][a-zA-Z0-9_]*)\\\\\}/',
            function (array $matches) use (&$params): string {
                $params[] = $matches[1];

                return '([^/]+)';
            },
            $quoted
        );

        return ['#^' . $pattern . '$#', $params];
    }

    /**
     * @param list<string> $params
     */
    private function handle(array|callable $handler, Request $request, array $params = []): Response
    {
        if (is_array($handler)) {
            $result = $this->invokeController($handler, $request, $params);
        } else {
            $result = $handler($request, ...$params);
        }

        if ($result instanceof Response) {
            return $result;
        }

        return new Response(200, [], (string) $result);
    }

    /**
     * @param array{class-string, string} $handler
     * @param list<string> $params
     */
    private function invokeController(array $handler, Request $request, array $params): mixed
    {
        [$controllerClass, $action] = $handler;

        if (!class_exists($controllerClass)) {
            throw new InvalidArgumentException(sprintf('Controller class "%s" does not exist.', $controllerClass));
        }

        $reflection = new ReflectionClass($controllerClass);

        if (!$reflection->hasMethod($action)) {
            throw new InvalidArgumentException(sprintf('Method "%s" does not exist on controller "%s".', $action, $controllerClass));
        }

        $method = $reflection->getMethod($action);
        if (!$method->isPublic()) {
            throw new InvalidArgumentException(sprintf('Method "%s" on controller "%s" is not public.', $action, $controllerClass));
        }

        $controller = $reflection->newInstance();

        return $controller->{$action}($request, ...$params);
    }
}
