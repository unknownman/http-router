# Custom PHP HTTP Router (Built With 8its)

> **Coding is an Art.**  
> A clean, lightweight, and fully tested HTTP Router built from scratch in PHP 8.2+ without external dependencies.

## Problem
Traditional PHP applications often suffer from messy URL routing, high coupling with global state (`$_SERVER`), and lack of a structured middleware pipeline.

## Architecture
This router implements standard software engineering principles:
- **Front Controller Pattern**: All traffic routes through `public/index.php`.
- **HTTP Abstraction**: `Request` and `Response` Value Objects decouple logic from superglobals.
- **Hybrid Matching**: $O(1)$ Hash Map lookup for static routes + Fallback Regex matching for dynamic parameters (`/users/{id}`).
- **Onion Pipeline**: Chain of Responsibility pattern for Middlewares.
- **Domain Exceptions**: Decoupled 404 and 405 error handling.

## Concepts Learned
- Request/Response Lifecycle in PHP.
- PHP Reflection API for dynamic controller invocation and security checks (`isPublic()`).
- Pipeline Architecture with nested closures.
- Protocol Compliance (RFC HTTP 405 `Allow` header).

## Trade-offs
- **Linear Regex Matching vs Trie Tree**: Uses linear dynamic route scanning ($O(N)$) for simplicity rather than a Tree Data Structure ($O(1)$).
- **No DI Container**: Controllers are instantiated without constructor dependency injection.

## Project Structure
```text
.
├── public/
│   └── index.php
├── src/
│   ├── Http/
│   │   ├── MiddlewareInterface.php
│   │   ├── Request.php
│   │   └── Response.php
│   └── Routing/
│       ├── Exceptions/
│       │   ├── MethodNotAllowedException.php
│       │   └── RouteNotFoundException.php
│       ├── Route.php
│       └── Router.php
└── tests/
    ├── HttpTest.php
    ├── MiddlewareTest.php
    └── RouterTest.php
```

## Running the Project
```bash
composer install
php -S localhost:8000 -t public
```

## Running Tests
```bash
./vendor/bin/phpunit
```
