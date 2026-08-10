<?php

declare(strict_types=1);

namespace App\Http;

class Request
{
    public string $method;
    public string $uri;
    public array $queryParams;
    public array $postData;
    public array $attributes = [];

    public function __construct(
        string $method,
        string $uri,
        array $queryParams = [],
        array $postData = []
    ) {
        $this->method = strtoupper($method);
        $this->uri = $uri;
        $this->queryParams = $queryParams;
        $this->postData = $postData;
    }

    public static function createFromGlobals(): self
    {
        return new self(
            $_SERVER['REQUEST_METHOD'] ?? 'GET',
            $_SERVER['REQUEST_URI'] ?? '/',
            $_GET,
            $_POST
        );
    }

    public function getMethod(): string
    {
        return $this->method;
    }

    public function getUri(): string
    {
        $path = explode('?', $this->uri, 2)[0];

        return $path === '' ? '/' : $path;
    }

    public function getQueryParams(): array
    {
        return $this->queryParams;
    }

    public function getPostData(): array
    {
        return $this->postData;
    }

    public function setAttribute(string $key, mixed $value): void
    {
        $this->attributes[$key] = $value;
    }

    public function getAttribute(string $key, mixed $default = null): mixed
    {
        return $this->attributes[$key] ?? $default;
    }
}
