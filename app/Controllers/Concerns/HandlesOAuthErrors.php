<?php

declare(strict_types=1);

namespace App\Controllers\Concerns;

use App\Core\Response;
use App\Services\OAuth\OAuthException;

trait HandlesOAuthErrors
{
    protected function oauthError(OAuthException $exception): Response
    {
        return Response::json([
            'error' => $exception->errorCode->value,
            'error_description' => $exception->description,
        ], $exception->status);
    }

    /** @param array<string, mixed> $data */
    protected function noStoreJson(array $data, int $status = 200): Response
    {
        return Response::json($data, $status, [
            'Cache-Control' => 'no-store',
            'Pragma' => 'no-cache',
        ]);
    }
}
