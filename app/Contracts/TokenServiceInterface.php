<?php

declare(strict_types=1);

namespace App\Contracts;

use App\Enums\TokenType;

interface TokenServiceInterface
{
    /**
     * @param array<string, mixed> $metadata
     * @return array<string, mixed>
     */
    public function issue(
        string $clientId,
        string $username,
        string $scope,
        int $ttl,
        bool $withRefreshToken = true,
        array $metadata = [],
        ?string $nonce = null,
    ): array;

    /** @return array{type: TokenType, data: array<string, mixed>}|null */
    public function find(string $token, ?string $typeHint = null): ?array;

    /** @return array<string, mixed>|null */
    public function consumeRefreshToken(string $token, ?string $clientId = null): ?array;

    public function revoke(string $token, ?string $typeHint = null, ?string $clientId = null): bool;
}
