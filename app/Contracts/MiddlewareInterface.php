<?php

declare(strict_types=1);

namespace App\Contracts;

use App\Core\Request;
use App\Core\Response;

interface MiddlewareInterface
{
    public function handle(Request $request, callable $next): Response;
}
