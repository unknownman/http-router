<?php

declare(strict_types=1);

namespace App\Tests;

use App\Http\Request;
use App\Http\Response;
use App\Routing\Router;
use InvalidArgumentException;
use PHPUnit\Framework\TestCase;

final class RouterTest extends TestCase
{
    public function testGetRouteMatchesExactPathWithStringHandler(): void
    {
        $router = new Router();
        $router->get('/hello', fn (): string => 'Hello, World!');

        $response = $router->dispatch(new Request('GET', '/hello'));

        $this->assertSame(200, $response->getStatusCode());
        $this->assertSame('Hello, World!', $response->getContent());
    }

    public function testPostRouteMatchesExactPath(): void
    {
        $router = new Router();
        $router->post('/users', fn (): string => 'User created');

        $response = $router->dispatch(new Request('POST', '/users'));

        $this->assertSame(200, $response->getStatusCode());
        $this->assertSame('User created', $response->getContent());
    }

    public function testHandlerReturningResponseObjectIsReturnedAsIs(): void
    {
        $router = new Router();
        $router->get('/json', fn (): Response => new Response(201, ['Content-Type' => 'application/json'], '{"ok":true}'));

        $response = $router->dispatch(new Request('GET', '/json'));

        $this->assertSame(201, $response->getStatusCode());
        $this->assertSame(['Content-Type' => 'application/json'], $response->getHeaders());
        $this->assertSame('{"ok":true}', $response->getContent());
    }

    public function testExactPathMatchingIgnoresQueryString(): void
    {
        $router = new Router();
        $router->get('/users', fn (): string => 'Users');

        $response = $router->dispatch(new Request('GET', '/users?id=1'));

        $this->assertSame('Users', $response->getContent());
    }

    public function testMethodMismatchReturns404(): void
    {
        $router = new Router();
        $router->get('/users', fn (): string => 'Users');

        $response = $router->dispatch(new Request('POST', '/users'));

        $this->assertSame(404, $response->getStatusCode());
        $this->assertSame('404 Not Found', $response->getContent());
    }

    public function testUnknownPathReturns404(): void
    {
        $router = new Router();
        $router->get('/users', fn (): string => 'Users');

        $response = $router->dispatch(new Request('GET', '/unknown'));

        $this->assertSame(404, $response->getStatusCode());
        $this->assertSame('404 Not Found', $response->getContent());
    }

    public function testHandlerReceivesTheRequest(): void
    {
        $router = new Router();
        $router->post('/echo', fn (Request $request): string => $request->getPostData()['name']);

        $response = $router->dispatch(new Request('POST', '/echo', [], ['name' => 'Ali']));

        $this->assertSame('Ali', $response->getContent());
    }

    public function testDynamicRouteWithSingleParameter(): void
    {
        $router = new Router();
        $router->get('/users/{id}', fn (Request $request, string $id): string => sprintf('User %s', $id));

        $response = $router->dispatch(new Request('GET', '/users/42'));

        $this->assertSame(200, $response->getStatusCode());
        $this->assertSame('User 42', $response->getContent());
    }

    public function testDynamicRouteWithMultipleParameters(): void
    {
        $router = new Router();
        $router->get(
            '/posts/{slug}/comments/{id}',
            fn (Request $request, string $slug, string $id): string => sprintf('%s comment %s', $slug, $id)
        );

        $response = $router->dispatch(new Request('GET', '/posts/my-post/comments/7'));

        $this->assertSame('my-post comment 7', $response->getContent());
    }

    public function testDynamicRouteIgnoresQueryString(): void
    {
        $router = new Router();
        $router->get('/users/{id}', fn (Request $request, string $id): string => sprintf('User %s', $id));

        $response = $router->dispatch(new Request('GET', '/users/42?page=2'));

        $this->assertSame('User 42', $response->getContent());
    }

    public function testStaticRouteTakesPrecedenceOverDynamicRoute(): void
    {
        $router = new Router();
        $router->get('/users/{id}', fn (Request $request, string $id): string => sprintf('User %s', $id));
        $router->get('/users/me', fn (Request $request): string => 'Me');

        $response = $router->dispatch(new Request('GET', '/users/me'));

        $this->assertSame('Me', $response->getContent());
    }

    public function testDynamicRouteMismatchReturns404(): void
    {
        $router = new Router();
        $router->get('/users/{id}', fn (Request $request, string $id): string => 'User');

        $response = $router->dispatch(new Request('GET', '/other/42'));

        $this->assertSame(404, $response->getStatusCode());
        $this->assertSame('404 Not Found', $response->getContent());
    }

    public function testControllerArrayHandlerWithDynamicParameters(): void
    {
        $router = new Router();
        $router->get('/users/{id}', [UserController::class, 'show']);

        $response = $router->dispatch(new Request('GET', '/users/42'));

        $this->assertSame(200, $response->getStatusCode());
        $this->assertSame('User 42', $response->getContent());
    }

    public function testControllerArrayHandlerThrowsWhenClassDoesNotExist(): void
    {
        $router = new Router();
        $router->get('/users/{id}', ['App\Tests\MissingController', 'show']);

        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('Controller class "App\Tests\MissingController" does not exist.');

        $router->dispatch(new Request('GET', '/users/42'));
    }

    public function testControllerArrayHandlerThrowsWhenMethodDoesNotExist(): void
    {
        $router = new Router();
        $router->get('/users/{id}', [UserController::class, 'missing']);

        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('Method "missing" does not exist on controller "App\Tests\UserController".');

        $router->dispatch(new Request('GET', '/users/42'));
    }
}
