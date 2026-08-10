<?php

declare(strict_types=1);

namespace App\Tests;

use App\Http\MiddlewareInterface;
use App\Http\Request;
use App\Http\Response;

final class LogMiddleware implements MiddlewareInterface
{
    public function process(Request $request, callable $next): Response
    {
        $this->record($request, 'enter');
        $request->setAttribute('tag', $request->getAttribute('tag', '') . 'mw;');

        $response = $next($request);

        $this->record($request, 'exit');

        return $response;
    }

    private function record(Request $request, string $step): void
    {
        $log = $request->getAttribute('log', []);
        $log[] = $step;
        $request->setAttribute('log', $log);
    }
}
