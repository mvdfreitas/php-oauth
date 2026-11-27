<?php

declare(strict_types=1);

namespace App\Contracts;

interface JwtServiceInterface
{
    /** @param array<string, mixed> $payload */
    public function sign(array $payload, string $clientId, string $algorithm = 'HS256'): string;

    /** @return array<string, mixed> */
    public function verify(string $jwt, ?string $clientId = null): array;

    public function idToken(string $username, string $clientId, ?string $nonce = null): string;
}
