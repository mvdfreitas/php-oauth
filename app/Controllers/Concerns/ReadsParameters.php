<?php

declare(strict_types=1);

namespace App\Controllers\Concerns;

use App\Services\OAuth\OAuthException;

trait ReadsParameters
{
    /** @param array<string, mixed> $source */
    protected function stringParam(array $source, string $key): ?string
    {
        $value = $source[$key] ?? null;

        if ($value === null || $value === '') {
            return null;
        }

        if (is_string($value)) {
            return $value;
        }

        if (is_int($value) || is_float($value)) {
            return (string) $value;
        }

        throw OAuthException::invalidRequest(sprintf('Parâmetro %s inválido.', $key));
    }
}
