<?php

declare(strict_types=1);

namespace App\Tests;

use App\Http\Request;
use App\Http\Response;
use App\Routing\Router;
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
}
