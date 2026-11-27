<?php

declare(strict_types=1);

namespace App\Contracts;

use App\Enums\GrantType;

interface OAuthServiceInterface
{
    /** @param array<string, mixed> $parameters @return array<string, mixed> */
    public function grant(GrantType $grantType, array $parameters): array;

    public function authenticateClient(string $clientId, ?string $secret, ?string $assertion = null): bool;
}
