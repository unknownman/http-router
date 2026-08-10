<?php

declare(strict_types=1);

namespace App\Routing;

use App\Http\Request;
use App\Http\Response;

class Router
{
    /** @var array<string, array<string, callable>> */
    private array $routes = [];

    public function get(string $path, callable $handler): void
    {
        $this->addRoute('GET', $path, $handler);
    }

    public function post(string $path, callable $handler): void
    {
        $this->addRoute('POST', $path, $handler);
    }

    public function dispatch(Request $request): Response
    {
        $path = $request->getUri();
        $method = $request->getMethod();

        if (!isset($this->routes[$method][$path])) {
            return new Response(404, [], '404 Not Found');
        }

        $result = ($this->routes[$method][$path])($request);

        if ($result instanceof Response) {
            return $result;
        }

        return new Response(200, [], (string) $result);
    }

    private function addRoute(string $method, string $path, callable $handler): void
    {
        $this->routes[$method][$path] = $handler;
    }
}
