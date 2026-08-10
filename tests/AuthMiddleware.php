<?php

declare(strict_types=1);

namespace App\Tests;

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
