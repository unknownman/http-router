<?php

declare(strict_types=1);

require __DIR__ . '/../vendor/autoload.php';

use App\Http\Request;
use App\Http\Response;
use App\Routing\Exceptions\MethodNotAllowedException;
use App\Routing\Exceptions\RouteNotFoundException;
use App\Routing\Router;

// Build the request from the current HTTP request.
$request = Request::createFromGlobals();

$router = new Router();

// Example routes.
$router->get('/', fn (): string => 'Welcome homepage');
$router->get('/users/{id}', fn (Request $request, string $id): string => sprintf('User profile: %s', $id));
$router->post('/users', fn (): Response => new Response(201, [], 'User created'));

try {
    $response = $router->dispatch($request);
} catch (RouteNotFoundException) {
    $response = new Response(404, [], '404 Not Found');
} catch (MethodNotAllowedException $exception) {
    $response = new Response(
        405,
        ['Allow' => implode(', ', $exception->getAllowedMethods())],
        '405 Method Not Allowed'
    );
} catch (Throwable) {
    $response = new Response(500, [], '500 Internal Server Error');
}

$response->send();
