# Custom PHP HTTP Router (Built With 8its)

> **Coding is an Art.**
> A clean, lightweight, fully tested HTTP Router built from scratch in PHP 8.2+, with zero runtime dependencies.

[![PHP](https://img.shields.io/badge/PHP-8.2%2B-8892BF?logo=php)](https://www.php.net/)

## Problem

Traditional PHP applications couple URL handling to global state (`$_SERVER`), scatter routing
logic across files, and offer no structured way to intercept requests or resolve controllers.
The result: untestable code, duplicated matching logic, and a rigid architecture that cannot
grow.

This project solves that by building a **production-ready HTTP router from scratch** — one small
abstraction at a time — so the entire request lifecycle stays explicit, decoupled, and testable.

## Core Architecture

- **Front Controller Pattern** — every request funnels through `public/index.php`, which boots
  the router and sends the response.
- **HTTP Abstraction** — `Request` and `Response` value objects decouple your application logic
  from superglobals.
- **Radix Tree Router Engine** — a compressed trie over path segments delivers **O(K)** matching
  (K = path depth) regardless of the number of registered routes.
- **IoC Container Resolution** — controllers are resolved through a PSR-11–style container when
  available, falling back to Reflection construction.
- **Onion Middleware Pipeline** — a chain-of-responsibility pipeline lets middlewares intercept
  the request before (and after) the final handler.
- **Domain Exceptions** — routing failures are modelled as `RouteNotFoundException` (404) and
  `MethodNotAllowedException` (405) instead of opaque status codes.

## Feature Showcase

### 1. Static & Dynamic Routing

```php
use App\Http\Request;
use App\Routing\Router;

$router = new Router();

$router->get('/', fn (): string => 'Welcome homepage');
$router->get('/users/{id}', fn (Request $request, string $id): string => "User profile: {$id}");
$router->post('/users', fn (): Response => new Response(201, [], 'User created'));
```

Dynamic parameters are extracted in order and passed to the handler after the `Request`.

### 2. Custom Regex Parameter Constraints

Constrain a placeholder by appending `:regex` — otherwise it defaults to `[^/]+`.

```php
$router->get('/users/{id:\d+}', fn (Request $request, string $id): string => "User {$id}");
$router->get('/posts/{slug:[a-z0-9-]+}', fn (Request $request, string $slug): string => "Post {$slug}");

// GET /users/42  -> matches  ("42" is numeric)
// GET /users/abc -> 404 RouteNotFoundException (does not match \d+)
```

### 3. Route Grouping & Nested Prefixes/Middlewares

Groups merge URI prefixes and stack group-level middlewares onto every route inside them.
Groups can be nested arbitrarily.

```php
$router->group('/api', function (Router $router): void {
    $router->group(['prefix' => '/v1', 'middleware' => AuthMiddleware::class], function (Router $router): void {
        $router->get('/users/{id}', [UserController::class, 'show'])->name('users.show');
    });
});

// GET /api/v1/users/42 -> handled, AuthMiddleware runs first
```

### 4. Named Routes & URL Generation

Name a route with the fluent `name()` method, then generate URLs without hard-coding paths.

```php
$router->get('/users/{id}', [UserController::class, 'show'])->name('users.show');

$url = $router->generate('users.show', ['id' => 42]); // '/users/42'
```

Unknown route names or missing parameters throw an `InvalidArgumentException`.

### 5. Controllers & IoC Container Resolution

Register a controller as a `[Class, method]` pair. The action always receives the `Request`
first, followed by the extracted route parameters.

```php
use App\Http\Request;

final class UserController
{
    public function show(Request $request, string $id): string
    {
        return sprintf('User %s', $id);
    }
}
```

If a container is provided, controllers are resolved through it — enabling constructor
dependency injection — and fall back to `new $controllerClass()` otherwise.

```php
use App\Container\ContainerInterface;

$container = new class implements ContainerInterface {
    public function get(string $id): mixed { return new UserController(); }
    public function has(string $id): bool { return true; }
};

$router = new Router($container); // or $router->setContainer($container);
```

### 6. Middleware Pipeline

Middlewares implement `App\Http\MiddlewareInterface` and run onion-style: each one may act
before calling `$next($request)` and after it returns. A middleware can short-circuit by
returning a `Response` without calling `$next`.

```php
use App\Http\MiddlewareInterface;
use App\Http\Request;
use App\Http\Response;

final class AuthMiddleware implements MiddlewareInterface
{
    public function process(Request $request, callable $next): Response
    {
        if (!$request->getAttribute('authenticated', false)) {
            return new Response(401, [], 'Unauthorized');
        }

        return $next($request);
    }
}

$router->get('/admin', fn (): string => 'Dashboard')->middleware(AuthMiddleware::class);
```

`Request` exposes an attribute store (`setAttribute()` / `getAttribute()`) so middlewares can
decorate the request as it flows through the pipeline.

## Architecture Trade-offs & Engineering Decisions

### v1 Linear Scan vs v2 Radix Tree

| Concern | v1 (linear) | v2 (radix trie) |
| --- | --- | --- |
| Matching time | **O(N)** — scans every registered dynamic route | **O(K)** — walks only the segments of the request path |
| Static lookups | O(1) hash map | O(1) hash fast-path, integrated into the trie |
| Parameter regex | per-route compiled regex | segment-local patterns with backtracking |
| Complexity | simple | higher, but bounded and constant per segment |

The trie also gives exact-match precedence naturally (static children are tried before parameter
children) and supports overlapping routes via controlled backtracking — matching the behaviour a
framework user expects without hidden surprises.

### IoC Container Integration

Controller construction is a cross-cutting concern. By accepting a PSR-11–style
`ContainerInterface` (constructor or `setContainer()`), the router no longer decides *how* a
controller is built — the container decides. Reflection construction remains the dependency-free
default, keeping the library usable with or without a container.

## Project Structure

```text
.
├── public/
│   └── index.php                 # Front controller (boot + error handling)
├── src/
│   ├── Container/
│   │   └── ContainerInterface.php # PSR-11 style get()/has()
│   ├── Http/
│   │   ├── MiddlewareInterface.php
│   │   ├── Request.php
│   │   └── Response.php
│   └── Routing/
│       ├── Exceptions/
│       │   ├── MethodNotAllowedException.php
│       │   └── RouteNotFoundException.php
│       ├── Trie/
│       │   ├── RouteTree.php      # O(K) segment-based matcher
│       │   └── TrieNode.php
│       ├── Route.php              # Handler, middlewares, name
│       └── Router.php             # Registration, grouping, generation, dispatch
└── tests/
    ├── AdvancedRoutingTest.php    # Trie, IoC, groups, named routes, constraints
    ├── MiddlewareTest.php
    ├── RequestTest.php
    ├── ResponseTest.php
    ├── RouterTest.php
    ├── AuthMiddleware.php         # test fixture
    ├── ContainerController.php    # test fixture
    ├── LogMiddleware.php          # test fixture
    └── UserController.php         # test fixture
```

## Quick Start & Usage

```bash
composer install
php -S localhost:8000 -t public
```

Now visit `http://localhost:8000/` (welcome homepage), `http://localhost:8000/users/42`,
or POST to `/users`.

Run the full test suite:

```bash
./vendor/bin/phpunit
```

Expected output:

```text
OK (55 tests, 85 assertions)
```

## Exercises & Refactor Challenges

Interested in pushing this further? Try one of these:

1. **Method overloading** — add `put()`, `patch()`, `delete()` and a catch-all `any()` to
   reduce registration boilerplate.
2. **Group-level 404s** — make `RouteNotFoundException` carry the matching group so front
   controllers can render group-specific error pages.
3. **Parameter coercion** — map `{id:\d+}` matches to `int` before invoking the handler.
4. **Caching the trie** — serialize the compiled `RouteTree` to disk and reload it between
   requests to skip registration work in long-running workers.
5. **Middleware groups** — support `before`/`after` hooks or `except`/`only` filters on group
   middlewares.
6. **PSR-7 interoperability** — adapt the router to accept `Psr\Http\Message\ServerRequestInterface`
   and emit `Psr\Http\Message\ResponseInterface`.

## References & Credits

- **"Built With 8its"** — *Coding is an Art.* This project is built from scratch to teach the
  engineering behind modern PHP frameworks.
- **PSR-4** — Autoloading (`App\` → `src/`, `App\Tests\` → `tests/`).
- **PSR-11** — Container interface (`get()` / `has()`), kept dependency-free but
  signature-compatible.
- **RFC 9110** — HTTP semantics, including 404/405 status codes and the `Allow` header emitted
  by `MethodNotAllowedException`.
