<?php

declare(strict_types=1);

namespace App\Controllers\Concerns;

trait AuthenticatesClients
{
    /** @param array<string, mixed> $parameters @return array<string, mixed> */
    protected function withClientCredentials(array $parameters): array
    {
        $header = $this->request->header('Authorization');

        if ($header === null || preg_match('/^Basic\s+(.+)$/i', $header, $matches) !== 1) {
            return $parameters;
        }

        $decoded = base64_decode($matches[1], true);

        if ($decoded === false || !str_contains($decoded, ':')) {
            return $parameters;
        }

        [$clientId, $secret] = explode(':', $decoded, 2);

        $parameters['client_id'] ??= rawurldecode($clientId);
        $parameters['client_secret'] ??= rawurldecode($secret);

        return $parameters;
    }
}
