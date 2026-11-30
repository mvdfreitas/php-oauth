<?php

declare(strict_types=1);

namespace Tests\Unit\Core;

use App\Core\Request;
use App\Core\Response;
use App\Core\Router;
use App\Middleware\OAuthCacheControlMiddleware;
use App\Middleware\SecurityHeadersMiddleware;
use PHPUnit\Framework\TestCase;

final class RouterTest extends TestCase
{
    public function testUnknownRouteReturnsNotFound(): void
    {
        $response = (new Router())->dispatch(new Request('GET', '/missing'));

        self::assertSame(404, $response->status());
        self::assertSame(['error' => 'not_found'], json_decode($response->body(), true));
    }

    public function testMethodNotAllowedListsAllowedMethods(): void
    {
        $router = new Router();
        $router->register('GET', '/ping', static fn(): Response => Response::text('pong'));

        $response = $router->dispatch(new Request('POST', '/ping'));

        self::assertSame(405, $response->status());
        self::assertSame('GET', $response->headers()['Allow'] ?? null);
    }

    public function testGlobalMiddlewaresAddSecurityHeaders(): void
    {
        $router = new Router();
        $router->middleware(new SecurityHeadersMiddleware());
        $router->middleware(new OAuthCacheControlMiddleware());
        $router->register('GET', '/ping', static fn(): Response => Response::text('pong'));

        $response = $router->dispatch(new Request('GET', '/ping'));
        $headers = $response->headers();

        self::assertSame(200, $response->status());
        self::assertSame('pong', $response->body());
        self::assertSame('nosniff', $headers['X-Content-Type-Options'] ?? null);
        self::assertSame('DENY', $headers['X-Frame-Options'] ?? null);
        self::assertSame('no-store', $headers['Cache-Control'] ?? null);
    }
}
