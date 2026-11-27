<?php

declare(strict_types=1);

namespace App\Contracts;

interface TokenServiceInterface
{
    /** @return array<string, mixed> */
    public function issue(string $clientId, string $username, string $scope, int $ttl): array;

    /** @return array<string, mixed>|null */
    public function find(string $token, ?string $typeHint = null): ?array;

    public function revoke(string $token, ?string $typeHint = null): bool;
}
