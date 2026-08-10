<?php

declare(strict_types=1);

namespace App\Routing;

use App\Container\ContainerInterface;
use App\Http\MiddlewareInterface;
use App\Http\Request;
use App\Http\Response;
use App\Routing\Exceptions\MethodNotAllowedException;
use App\Routing\Exceptions\RouteNotFoundException;
use App\Routing\Trie\RouteTree;
use InvalidArgumentException;
use ReflectionClass;

class Router
{
    /** @var array<string, array<string, Route>> */
    private array $staticLookup = [];

    /** @var array<string, Route> */
    private array $namedRoutes = [];

    /**
     * @var list<array{prefix: string, middlewares: list<string|MiddlewareInterface>}>
     */
    private array $groupStack = [];

    private RouteTree $routeTree;

    private ?ContainerInterface $container;

    public function __construct(?ContainerInterface $container = null)
    {
        $this->container = $container;
        $this->routeTree = new RouteTree();
    }

    public function setContainer(ContainerInterface $container): void
    {
        $this->container = $container;
    }

    public function get(string $path, array|callable $handler): Route
    {
        return $this->addRoute('GET', $path, $handler);
    }

    public function post(string $path, array|callable $handler): Route
    {
        return $this->addRoute('POST', $path, $handler);
    }

    /**
     * Registers a group of routes sharing a prefix and/or middlewares.
     *
     * @param array{prefix?: string, middleware?: string|MiddlewareInterface|list<string|MiddlewareInterface>}|string $attributes
     */
    public function group(array|string $attributes, callable $callback): void
    {
        if (is_string($attributes)) {
            $attributes = ['prefix' => $attributes];
        }

        $prefix = $attributes['prefix'] ?? '';
        $middlewares = $attributes['middleware'] ?? $attributes['middlewares'] ?? [];
        $middlewares = is_array($middlewares) ? $middlewares : [$middlewares];

        $this->groupStack[] = ['prefix' => trim($prefix, '/'), 'middlewares' => $middlewares];

        try {
            $callback($this);
        } finally {
            array_pop($this->groupStack);
        }
    }

    /**
     * Generates the URL path for a named route, substituting parameters.
     *
     * @param array<string, string|int|float> $params
     */
    public function generate(string $name, array $params = []): string
    {
        $route = $this->namedRoutes[$name] ?? null;

        if ($route === null) {
            throw new InvalidArgumentException(sprintf('Named route "%s" does not exist.', $name));
        }

        $path = preg_replace_callback(
            '/\{([a-zA-Z_][a-zA-Z0-9_]*)(?::[^{}]*)?\}/',
            function (array $matches) use ($name, $params): string {
                $paramName = $matches[1];

                if (!array_key_exists($paramName, $params)) {
                    throw new InvalidArgumentException(sprintf('Missing parameter "%s" for named route "%s".', $paramName, $name));
                }

                return (string) $params[$paramName];
            },
            $route->getPath()
        );

        return $path;
    }

    public function dispatch(Request $request): Response
    {
        $path = $request->getUri();
        $method = $request->getMethod();

        if (isset($this->staticLookup[$method][$path])) {
            return $this->dispatchRoute($this->staticLookup[$method][$path], $request);
        }

        $match = $this->routeTree->match($method, $path);
        if ($match !== null) {
            return $this->dispatchRoute($match['route'], $request, $match['params']);
        }

        $allowedMethods = $this->routeTree->allowedMethods($path);
        if ($allowedMethods !== []) {
            throw new MethodNotAllowedException($path, $allowedMethods);
        }

        throw new RouteNotFoundException($path);
    }

    private function addRoute(string $method, string $path, array|callable $handler): Route
    {
        $path = $this->mergeGroupPath($path);
        $route = new Route($method, $path, $handler);

        $inheritedMiddlewares = $this->collectGroupMiddlewares();
        if ($inheritedMiddlewares !== []) {
            $route->middleware(...$inheritedMiddlewares);
        }

        $route->registerNameListener(function (string $name, Route $route): void {
            $this->namedRoutes[$name] = $route;
        });

        $this->routeTree->addRoute($method, $path, $route);

        if (!str_contains($path, '{')) {
            $this->staticLookup[$method][$path] = $route;
        }

        return $route;
    }

    private function mergeGroupPath(string $path): string
    {
        $segments = [];

        foreach ($this->groupStack as $group) {
            if ($group['prefix'] !== '') {
                $segments[] = trim($group['prefix'], '/');
            }
        }

        $segments[] = trim($path, '/');

        return '/' . implode('/', $segments);
    }

    /**
     * @return list<string|MiddlewareInterface>
     */
    private function collectGroupMiddlewares(): array
    {
        $middlewares = [];

        foreach ($this->groupStack as $group) {
            foreach ($group['middlewares'] as $middleware) {
                $middlewares[] = $middleware;
            }
        }

        return $middlewares;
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

        $controller = $this->resolveController($controllerClass, $reflection);

        return $controller->{$action}($request, ...$params);
    }

    /**
     * @param class-string $controllerClass
     */
    private function resolveController(string $controllerClass, ReflectionClass $reflection): object
    {
        if ($this->container !== null && $this->container->has($controllerClass)) {
            $controller = $this->container->get($controllerClass);

            if (is_object($controller) && $controller instanceof $controllerClass) {
                return $controller;
            }
        }

        return $reflection->newInstance();
    }
}
