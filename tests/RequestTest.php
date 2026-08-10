<?php

declare(strict_types=1);

namespace App\Tests;

use App\Http\Request;
use PHPUnit\Framework\TestCase;

final class RequestTest extends TestCase
{
    protected function tearDown(): void
    {
        unset($_SERVER['REQUEST_METHOD'], $_SERVER['REQUEST_URI'], $_GET, $_POST);
    }

    public function testGetUriStripsQueryString(): void
    {
        $request = new Request('GET', '/users?id=1&page=2');

        $this->assertSame('/users', $request->getUri());
    }

    public function testGetUriWithoutQueryStringIsKept(): void
    {
        $request = new Request('GET', '/users');

        $this->assertSame('/users', $request->getUri());
    }

    public function testGetUriReturnsSlashForEmptyPath(): void
    {
        $request = new Request('GET', '?foo=bar');

        $this->assertSame('/', $request->getUri());
    }

    public function testGetMethodReturnsUppercaseVerb(): void
    {
        $request = new Request('get', '/users');

        $this->assertSame('GET', $request->getMethod());
    }

    public function testCreateFromGlobalsReadsServerAndParams(): void
    {
        $_SERVER['REQUEST_METHOD'] = 'post';
        $_SERVER['REQUEST_URI'] = '/users?id=5';
        $_GET = ['id' => '5'];
        $_POST = ['name' => 'Ali'];

        $request = Request::createFromGlobals();

        $this->assertSame('POST', $request->getMethod());
        $this->assertSame('/users', $request->getUri());
        $this->assertSame(['id' => '5'], $request->getQueryParams());
        $this->assertSame(['name' => 'Ali'], $request->getPostData());
    }
}
