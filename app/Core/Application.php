<?php

declare(strict_types=1);

namespace App\Core;

final readonly class Application
{
    public function __construct(private Router $router)
    {
    }

    public function router(): Router
    {
        return $this->router;
    }

    public function handle(Request $request): Response
    {
        return $this->router->dispatch($request);
    }

    public function run(?Request $request = null): void
    {
        $this->handle($request ?? Request::fromGlobals())->send();
    }
}
