<?php

declare(strict_types=1);

namespace App\Routing;

use App\Http\MiddlewareInterface;
use App\Http\Request;
use App\Http\Response;
use App\Routing\Exceptions\MethodNotAllowedException;
use App\Routing\Exceptions\RouteNotFoundException;
use InvalidArgumentException;
use ReflectionClass;

class Router
{
    /** @var array<string, array<string, Route>> */
    private array $staticRoutes = [];

    /** @var array<string, array<int, array{route: Route, pattern: string, params: list<string>}>> */
    private array $dynamicRoutes = [];

    public function get(string $path, array|callable $handler): Route
    {
        return $this->addRoute('GET', $path, $handler);
    }

    public function post(string $path, array|callable $handler): Route
    {
        return $this->addRoute('POST', $path, $handler);
    }

    public function dispatch(Request $request): Response
    {
        $path = $request->getUri();
        $method = $request->getMethod();

        if (isset($this->staticRoutes[$method][$path])) {
            return $this->dispatchRoute($this->staticRoutes[$method][$path], $request);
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

                return $this->dispatchRoute($route['route'], $request, $params);
            }
        }

        $allowedMethods = $this->resolveAllowedMethods($path);

        if ($allowedMethods !== []) {
            throw new MethodNotAllowedException($path, $allowedMethods);
        }

        throw new RouteNotFoundException($path);
    }

    /**
     * @return list<string>
     */
    private function resolveAllowedMethods(string $path): array
    {
        $allowed = [];

        foreach ($this->staticRoutes as $method => $routes) {
            if (isset($routes[$path])) {
                $allowed[] = $method;
            }
        }

        foreach ($this->dynamicRoutes as $method => $routes) {
            foreach ($routes as $route) {
                if (preg_match($route['pattern'], $path) === 1) {
                    $allowed[] = $method;

                    break;
                }
            }
        }

        return array_values(array_unique($allowed));
    }

    private function addRoute(string $method, string $path, array|callable $handler): Route
    {
        $route = new Route($method, $path, $handler);

        if (str_contains($path, '{')) {
            [$pattern, $params] = $this->compilePattern($path);
            $this->dynamicRoutes[$method][] = [
                'route' => $route,
                'pattern' => $pattern,
                'params' => $params,
            ];

            return $route;
        }

        $this->staticRoutes[$method][$path] = $route;

        return $route;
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
    private function dispatchRoute(Route $route, Request $request, array $params = []): Response
    {
        $core = function (Request $req) use ($route, $params): Response {
            $result = $this->invokeHandler($route->getHandler(), $req, $params);

            if ($result instanceof Response) {
                return $result;
            }

            return new Response(200, [], (string) $result);
        };

        $pipeline = $core;
        foreach (array_reverse($this->resolveMiddlewares($route->getMiddlewares())) as $middleware) {
            $pipeline = fn (Request $req): Response => $middleware->process($req, $pipeline);
        }

        return $pipeline($request);
    }

    /**
     * @param array<int, string|MiddlewareInterface> $middlewares
     * @return array<int, MiddlewareInterface>
     */
    private function resolveMiddlewares(array $middlewares): array
    {
        return array_map(function (string|MiddlewareInterface $middleware): MiddlewareInterface {
            if ($middleware instanceof MiddlewareInterface) {
                return $middleware;
            }

            if (!class_exists($middleware)) {
                throw new InvalidArgumentException(sprintf('Middleware class "%s" does not exist.', $middleware));
            }

            $reflection = new ReflectionClass($middleware);

            if (!$reflection->implementsInterface(MiddlewareInterface::class)) {
                throw new InvalidArgumentException(sprintf('Class "%s" does not implement MiddlewareInterface.', $middleware));
            }

            return $reflection->newInstance();
        }, $middlewares);
    }

    /**
     * @param list<string> $params
     */
    private function invokeHandler(array|callable $handler, Request $request, array $params): mixed
    {
        if (is_array($handler)) {
            return $this->invokeController($handler, $request, $params);
        }

        return $handler($request, ...$params);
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
