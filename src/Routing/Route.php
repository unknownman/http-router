<?php

declare(strict_types=1);

namespace App\Routing;

use App\Http\MiddlewareInterface;

final class Route
{
    private string $method;
    private string $path;

    /** @var array|callable */
    private $handler;

    /** @var array<int, string|MiddlewareInterface> */
    private array $middlewares = [];

    /**
     * @param array|callable $handler
     */
    public function __construct(string $method, string $path, array|callable $handler)
    {
        $this->method = $method;
        $this->path = $path;
        $this->handler = $handler;
    }

    public function getMethod(): string
    {
        return $this->method;
    }

    public function getPath(): string
    {
        return $this->path;
    }

    public function getHandler(): array|callable
    {
        return $this->handler;
    }

    /**
     * @param string|MiddlewareInterface ...$middlewares
     */
    public function middleware(string|MiddlewareInterface ...$middlewares): self
    {
        foreach ($middlewares as $middleware) {
            $this->middlewares[] = $middleware;
        }

        return $this;
    }

    /**
     * @return array<int, string|MiddlewareInterface>
     */
    public function getMiddlewares(): array
    {
        return $this->middlewares;
    }
}
