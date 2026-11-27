<?php

declare(strict_types=1);

namespace App\Core;

abstract readonly class Controller
{
    public function __construct(protected Request $request)
    {
    }

    protected function json(mixed $data, int $status = 200): Response
    {
        return Response::json($data, $status);
    }

    protected function html(string $html, int $status = 200): Response
    {
        return Response::html($html, $status);
    }

    protected function redirect(string $location, int $status = 302): Response
    {
        return Response::redirect($location, $status);
    }
}
