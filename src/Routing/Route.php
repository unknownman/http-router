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

    private ?string $name = null;

    /** @var \Closure|null */
    private $nameListener = null;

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
     * Assigns a unique name used for URL generation.
     */
    public function name(string $name): self
    {
        $this->name = $name;

        if ($this->nameListener !== null) {
            ($this->nameListener)($name, $this);
        }

        return $this;
    }

    public function getName(): ?string
    {
        return $this->name;
    }

    /**
     * Registers a callback invoked whenever the route receives a name.
     *
     * @param \Closure(string, Route): void $listener
     */
    public function registerNameListener(\Closure $listener): void
    {
        $this->nameListener = $listener;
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
