<?php

declare(strict_types=1);

namespace App\Middleware;

use App\Contracts\MiddlewareInterface;
use App\Core\Request;
use App\Core\Response;

final readonly class SecurityHeadersMiddleware implements MiddlewareInterface
{
    /** @var list<string> */
    private array $formActionSources;

    /** @param list<string> $formActionSources */
    public function __construct(array $formActionSources = ["'self'"])
    {
        $sources = array_values(array_filter(
            $formActionSources,
            static fn(string $source): bool => $source !== '',
        ));

        $this->formActionSources = $sources === [] ? ["'self'"] : $sources;
    }

    public static function allowingFormAction(string ...$sources): self
    {
        return new self(["'self'", ...array_values($sources)]);
    }

    public function handle(Request $request, callable $next): Response
    {
        return $next($request)
            ->withHeader('X-Content-Type-Options', 'nosniff')
            ->withHeader('X-Frame-Options', 'DENY')
            ->withHeader('Referrer-Policy', 'no-referrer')
            ->withHeader('Content-Security-Policy', sprintf(
                "frame-ancestors 'none'; base-uri 'self'; form-action %s",
                implode(' ', $this->formActionSources),
            ));
    }
}
