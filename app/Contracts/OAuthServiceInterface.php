<?php

declare(strict_types=1);

namespace App\Contracts;

use App\Enums\GrantType;

interface OAuthServiceInterface
{
    /** @param array<string, mixed> $parameters @return array<string, mixed> */
    public function grant(GrantType $grantType, array $parameters): array;

    public function authenticateClient(string $clientId, ?string $secret, ?string $assertion = null): bool;

    /** @return array{client_id: string, authenticated: bool} */
    public function authenticate(
        string $clientId,
        ?string $secret,
        ?string $assertionType = null,
        ?string $assertion = null,
        ?GrantType $grantType = null,
    ): array;

    /**
     * @param array<string, mixed> $parameters
     * @return array{client_id: string, authenticated: bool}
     */
    public function resolveClient(array $parameters, ?GrantType $grantType = null): array;

    /** @param array<string, mixed> $authParams */
    public function completeAuthorization(array $authParams, string $username): string;

    /** @return array<string, mixed> */
    public function authorizeDevice(string $clientId, string $scope): array;

    /** @return array<string, mixed> */
    public function userInfo(string $accessToken): array;

    /** @return array<string, mixed> */
    public function introspect(string $token, ?string $typeHint = null): array;

    public function revoke(string $token, ?string $clientId = null, ?string $typeHint = null): bool;
}
