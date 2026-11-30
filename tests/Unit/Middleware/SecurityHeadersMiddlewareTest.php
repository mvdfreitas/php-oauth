<?php

declare(strict_types=1);

namespace Tests\Unit\Middleware;

use App\Core\Request;
use App\Core\Response;
use App\Middleware\SecurityHeadersMiddleware;
use PHPUnit\Framework\TestCase;

final class SecurityHeadersMiddlewareTest extends TestCase
{
    public function testDefaultPolicyAllowsOnlySelfFormActions(): void
    {
        $response = (new SecurityHeadersMiddleware())->handle(
            new Request(),
            static fn(): Response => Response::text('ok'),
        );

        self::assertSame(
            "frame-ancestors 'none'; base-uri 'self'; form-action 'self'",
            $response->headers()['Content-Security-Policy'] ?? null,
        );
    }

    public function testCustomFormActionSourceIsIncluded(): void
    {
        $middleware = SecurityHeadersMiddleware::allowingFormAction('http://localhost:8000');
        $response = $middleware->handle(
            new Request(),
            static fn(): Response => Response::text('ok'),
        );

        self::assertSame(
            "frame-ancestors 'none'; base-uri 'self'; form-action 'self' http://localhost:8000",
            $response->headers()['Content-Security-Policy'] ?? null,
        );
    }
}
