<?php

declare(strict_types=1);

namespace App\Tests;

use App\Http\Response;
use PHPUnit\Framework\TestCase;

final class ResponseTest extends TestCase
{
    public function testDefaultState(): void
    {
        $response = new Response();

        $this->assertSame(200, $response->getStatusCode());
        $this->assertSame([], $response->getHeaders());
        $this->assertSame('', $response->getContent());
    }

    public function testSetStatusCode(): void
    {
        $response = new Response();
        $response->setStatusCode(404);

        $this->assertSame(404, $response->getStatusCode());
    }

    public function testSetHeader(): void
    {
        $response = new Response();
        $response->setHeader('Content-Type', 'application/json');
        $response->setHeader('X-Custom', 'foo');

        $this->assertSame([
            'Content-Type' => 'application/json',
            'X-Custom' => 'foo',
        ], $response->getHeaders());
    }

    public function testSetContent(): void
    {
        $response = new Response();
        $response->setContent('Hello, World!');

        $this->assertSame('Hello, World!', $response->getContent());
    }

    public function testConstructorAcceptsInitialState(): void
    {
        $response = new Response(201, ['Location' => '/created'], 'Created');

        $this->assertSame(201, $response->getStatusCode());
        $this->assertSame(['Location' => '/created'], $response->getHeaders());
        $this->assertSame('Created', $response->getContent());
    }

    public function testSendEchoesContent(): void
    {
        $response = new Response();
        $response->setContent('Hello, World!');

        ob_start();
        $response->send();
        $output = ob_get_clean();

        $this->assertSame('Hello, World!', $output);
    }
}
