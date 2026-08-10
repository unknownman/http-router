<?php

declare(strict_types=1);

namespace App\Tests;

use App\Http\Request;
use App\Routing\Router;
use PHPUnit\Framework\TestCase;

final class MiddlewareTest extends TestCase
{
    public function testMiddlewaresExecuteInOrderAroundTheHandler(): void
    {
        $router = new Router();
        $router
            ->get('/hello', fn (Request $request): string => sprintf('Hello %s', $request->getAttribute('tag', 'none')))
            ->middleware(new LogMiddleware(), new LogMiddleware());

        $request = new Request('GET', '/hello');
        $response = $router->dispatch($request);

        $this->assertSame(200, $response->getStatusCode());
        $this->assertSame('Hello mw;mw;', $response->getContent());
        $this->assertSame(['enter', 'enter', 'exit', 'exit'], $request->getAttribute('log'));
    }

    public function testMiddlewareShortCircuitsBeforeHandlerRuns(): void
    {
        $router = new Router();
        $handled = false;
        $router
            ->get('/admin', function () use (&$handled): string {
                $handled = true;

                return 'Dashboard';
            })
            ->middleware(AuthMiddleware::class);

        $response = $router->dispatch(new Request('GET', '/admin'));

        $this->assertSame(401, $response->getStatusCode());
        $this->assertSame('Unauthorized', $response->getContent());
        $this->assertFalse($handled);
    }

    public function testMiddlewareClassStringAllowsRequestToProceed(): void
    {
        $router = new Router();
        $router
            ->get('/admin', fn (): string => 'Dashboard')
            ->middleware(AuthMiddleware::class);

        $request = new Request('GET', '/admin');
        $request->setAttribute('authenticated', true);

        $response = $router->dispatch($request);

        $this->assertSame(200, $response->getStatusCode());
        $this->assertSame('Dashboard', $response->getContent());
    }

    public function testMiddlewareRunsBeforeDynamicRouteHandlerWithParams(): void
    {
        $router = new Router();
        $router
            ->get('/users/{id}', fn (Request $request, string $id): string => sprintf('User %s via %s', $id, $request->getAttribute('tag')))
            ->middleware(LogMiddleware::class);

        $response = $router->dispatch(new Request('GET', '/users/42'));

        $this->assertSame('User 42 via mw;', $response->getContent());
    }
}
