<?php

declare(strict_types=1);

namespace App\Tests;

use App\Container\ContainerInterface;
use App\Http\Request;
use App\Routing\Exceptions\RouteNotFoundException;
use App\Routing\Router;
use InvalidArgumentException;
use PHPUnit\Framework\TestCase;

final class AdvancedRoutingTest extends TestCase
{
    public function testTrieMatchesStaticAndDynamicRoutes(): void
    {
        $router = new Router();
        $router->get('/users', fn (): string => 'Users');
        $router->get('/users/{id}', fn (Request $request, string $id): string => sprintf('User %s', $id));
        $router->get('/users/{id}/posts', fn (Request $request, string $id): string => sprintf('Posts of %s', $id));

        $this->assertSame('Users', $router->dispatch(new Request('GET', '/users'))->getContent());
        $this->assertSame('User 42', $router->dispatch(new Request('GET', '/users/42'))->getContent());
        $this->assertSame('Posts of 42', $router->dispatch(new Request('GET', '/users/42/posts'))->getContent());
    }

    public function testTrieMatchesDeepDynamicPath(): void
    {
        $router = new Router();
        $router->get(
            '/api/v1/items/{itemId}/comments/{commentId}',
            fn (Request $request, string $itemId, string $commentId): string => sprintf('%s:%s', $itemId, $commentId)
        );

        $response = $router->dispatch(new Request('GET', '/api/v1/items/7/comments/99'));

        $this->assertSame('7:99', $response->getContent());
    }

    public function testTrieStaticChildTakesPrecedenceOverParameterSibling(): void
    {
        $router = new Router();
        $router->get('/users/{id}', fn (Request $request, string $id): string => sprintf('User %s', $id));
        $router->get('/users/me', fn (): string => 'Me');

        $this->assertSame('Me', $router->dispatch(new Request('GET', '/users/me'))->getContent());
        $this->assertSame('User 7', $router->dispatch(new Request('GET', '/users/7'))->getContent());
    }

    public function testTrieBacktracksFromStaticDeadEndToParameterRoute(): void
    {
        $router = new Router();
        $router->get('/files/{name}', fn (Request $request, string $name): string => sprintf('File %s', $name));
        $router->get('/files/config/view', fn (): string => 'Config view');

        $this->assertSame('Config view', $router->dispatch(new Request('GET', '/files/config/view'))->getContent());
        $this->assertSame('File config', $router->dispatch(new Request('GET', '/files/config'))->getContent());
    }

    public function testTrieScalesToManyRoutes(): void
    {
        $router = new Router();

        for ($i = 0; $i < 500; $i++) {
            $router->get(sprintf('/resource/%d/{id}', $i), fn (Request $request, string $id): string => $id);
        }

        $response = $router->dispatch(new Request('GET', '/resource/499/abc'));

        $this->assertSame('abc', $response->getContent());
    }

    public function testControllerIsResolvedFromContainer(): void
    {
        $container = new class implements ContainerInterface {
            public function get(string $id): mixed
            {
                return new ContainerController('injected');
            }

            public function has(string $id): bool
            {
                return $id === ContainerController::class;
            }
        };

        $router = new Router($container);
        $router->get('/users/{id}', [ContainerController::class, 'show']);

        $response = $router->dispatch(new Request('GET', '/users/42'));

        $this->assertSame('injected 42', $response->getContent());
    }

    public function testControllerFallsBackToReflectionWithoutContainer(): void
    {
        $router = new Router();
        $router->get('/users/{id}', [ContainerController::class, 'show']);

        $response = $router->dispatch(new Request('GET', '/users/42'));

        $this->assertSame('reflection 42', $response->getContent());
    }

    public function testSetContainerAllowsResolutionAfterConstruction(): void
    {
        $container = new class implements ContainerInterface {
            public function get(string $id): mixed
            {
                return new ContainerController('late');
            }

            public function has(string $id): bool
            {
                return true;
            }
        };

        $router = new Router();
        $router->setContainer($container);
        $router->get('/users/{id}', [ContainerController::class, 'show']);

        $response = $router->dispatch(new Request('GET', '/users/1'));

        $this->assertSame('late 1', $response->getContent());
    }

    public function testGroupAppliesUriPrefix(): void
    {
        $router = new Router();
        $router->group('/admin', function (Router $router): void {
            $router->get('/users', fn (): string => 'Admin users');
        });

        $this->assertSame('Admin users', $router->dispatch(new Request('GET', '/admin/users'))->getContent());
        $this->expectException(RouteNotFoundException::class);
        $router->dispatch(new Request('GET', '/users'));
    }

    public function testNestedGroupsMergePrefixes(): void
    {
        $router = new Router();
        $router->group('/api', function (Router $router): void {
            $router->group('/v1', function (Router $router): void {
                $router->get('/users', fn (): string => 'API v1 users');
            });
        });

        $response = $router->dispatch(new Request('GET', '/api/v1/users'));

        $this->assertSame('API v1 users', $response->getContent());
    }

    public function testGroupMiddlewaresAreInheritedByRoutes(): void
    {
        $router = new Router();
        $router->group(['prefix' => '/api', 'middleware' => LogMiddleware::class], function (Router $router): void {
            $router->get('/ping', fn (Request $request): string => $request->getAttribute('tag', 'none'));
        });

        $response = $router->dispatch(new Request('GET', '/api/ping'));

        $this->assertSame('mw;', $response->getContent());
    }

    public function testNestedGroupsStackMiddlewaresInOrder(): void
    {
        $router = new Router();
        $router->group('/api', function (Router $router): void {
            $router->group(['prefix' => '/admin', 'middleware' => [LogMiddleware::class, LogMiddleware::class]], function (Router $router): void {
                $router->get('/ping', fn (Request $request): string => $request->getAttribute('tag', 'none'));
            });
        });

        $response = $router->dispatch(new Request('GET', '/api/admin/ping'));

        $this->assertSame('mw;mw;', $response->getContent());
    }

    public function testGroupPrefixAppliesToDynamicRoutes(): void
    {
        $router = new Router();
        $router->group('/admin', function (Router $router): void {
            $router->get('/users/{id}', fn (Request $request, string $id): string => sprintf('Admin user %s', $id));
        });

        $response = $router->dispatch(new Request('GET', '/admin/users/7'));

        $this->assertSame('Admin user 7', $response->getContent());
    }

    public function testNamedRouteGeneratesUrl(): void
    {
        $router = new Router();
        $router->get('/users/{id}', fn (): string => 'x')->name('users.show');

        $this->assertSame('/users/42', $router->generate('users.show', ['id' => 42]));
    }

    public function testNamedRouteGeneratesUrlWithMultipleParams(): void
    {
        $router = new Router();
        $router->get(
            '/posts/{slug}/comments/{id}',
            fn (): string => 'x'
        )->name('posts.comments.show');

        $this->assertSame('/posts/my-post/comments/7', $router->generate('posts.comments.show', ['slug' => 'my-post', 'id' => 7]));
    }

    public function testNamedRouteInsideGroupIncludesPrefix(): void
    {
        $router = new Router();
        $router->group('/admin', function (Router $router): void {
            $router->get('/users/{id}', fn (): string => 'x')->name('admin.users.show');
        });

        $this->assertSame('/admin/users/42', $router->generate('admin.users.show', ['id' => 42]));
    }

    public function testGenerateThrowsForUnknownRouteName(): void
    {
        $router = new Router();

        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('Named route "users.show" does not exist.');

        $router->generate('users.show', ['id' => 1]);
    }

    public function testGenerateThrowsForMissingParameter(): void
    {
        $router = new Router();
        $router->get('/users/{id}', fn (): string => 'x')->name('users.show');

        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('Missing parameter "id" for named route "users.show".');

        $router->generate('users.show');
    }

    public function testCustomRegexConstraintMatchesValidPath(): void
    {
        $router = new Router();
        $router->get('/users/{id:\d+}', fn (Request $request, string $id): string => sprintf('User %s', $id));

        $response = $router->dispatch(new Request('GET', '/users/42'));

        $this->assertSame('User 42', $response->getContent());
    }

    public function testCustomRegexConstraintRejectsInvalidPath(): void
    {
        $router = new Router();
        $router->get('/users/{id:\d+}', fn (Request $request, string $id): string => 'User');

        $this->expectException(RouteNotFoundException::class);

        $router->dispatch(new Request('GET', '/users/abc'));
    }

    public function testSlugConstraintMatchesValidPath(): void
    {
        $router = new Router();
        $router->get('/posts/{slug:[a-z0-9-]+}', fn (Request $request, string $slug): string => sprintf('Post %s', $slug));

        $response = $router->dispatch(new Request('GET', '/posts/my-post-1'));

        $this->assertSame('Post my-post-1', $response->getContent());
    }

    public function testSlugConstraintRejectsInvalidCharacters(): void
    {
        $router = new Router();
        $router->get('/posts/{slug:[a-z0-9-]+}', fn (Request $request, string $slug): string => 'Post');

        $this->expectException(RouteNotFoundException::class);

        $router->dispatch(new Request('GET', '/posts/My_Post'));
    }

    public function testConstrainedRouteFallsThroughToDefaultParameterRoute(): void
    {
        $router = new Router();
        $router->get('/users/{id:\d+}', fn (Request $request, string $id): string => sprintf('Numeric %s', $id));
        $router->get('/users/{username}', fn (Request $request, string $username): string => sprintf('Named %s', $username));

        $this->assertSame('Numeric 7', $router->dispatch(new Request('GET', '/users/7'))->getContent());
        $this->assertSame('Named ali', $router->dispatch(new Request('GET', '/users/ali'))->getContent());
    }
}
