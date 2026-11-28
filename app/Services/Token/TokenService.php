<?php

declare(strict_types=1);

namespace App\Services\Token;

use App\Config\OAuth;
use App\Contracts\JwtServiceInterface;
use App\Contracts\TokenRepositoryInterface;
use App\Contracts\TokenServiceInterface;
use App\Enums\TokenType;
use InvalidArgumentException;

use function App\Helpers\parseScopes;
use function App\Helpers\randomToken;

final readonly class TokenService implements TokenServiceInterface
{
    public function __construct(
        private TokenRepositoryInterface $tokens,
        private OAuth $oauth,
        private JwtServiceInterface $jwt,
    ) {
    }

    public function issue(
        string $clientId,
        string $username,
        string $scope,
        int $ttl,
        bool $withRefreshToken = true,
        array $metadata = [],
        ?string $nonce = null,
    ): array {
        if ($ttl <= 0) {
            throw new InvalidArgumentException('TTL do token deve ser positivo.');
        }

        $now = time();
        $accessToken = randomToken(32);

        $this->tokens->deleteExpired(TokenType::ACCESS_TOKEN->value);
        $this->tokens->deleteExpired(TokenType::REFRESH_TOKEN->value);
        $this->tokens->save($accessToken, TokenType::ACCESS_TOKEN->value, array_merge([
            'client_id' => $clientId,
            'username' => $username,
            'scope' => $scope,
            'created_at' => $now,
            'expires_at' => $now + $ttl,
        ], $metadata));

        $response = [
            'access_token' => $accessToken,
            'token_type' => TokenType::BEARER->value,
            'expires_in' => $ttl,
            'scope' => $scope,
        ];

        if ($withRefreshToken) {
            $refreshToken = randomToken(32);
            $this->tokens->save($refreshToken, TokenType::REFRESH_TOKEN->value, [
                'client_id' => $clientId,
                'username' => $username,
                'scope' => $scope,
                'created_at' => $now,
                'expires_at' => $now + $this->oauth->refreshTokenTtl,
            ]);
            $response['refresh_token'] = $refreshToken;
        }

        if (in_array('openid', parseScopes($scope), true)) {
            $response['id_token'] = $this->jwt->idToken($username, $clientId, $nonce);
        }

        return $response;
    }

    public function find(string $token, ?string $typeHint = null): ?array
    {
        $hint = $this->hintType($typeHint);

        $buckets = $hint === TokenType::REFRESH_TOKEN || $hint === TokenType::URN_REFRESH_TOKEN
            ? [TokenType::REFRESH_TOKEN, TokenType::ACCESS_TOKEN]
            : [TokenType::ACCESS_TOKEN, TokenType::REFRESH_TOKEN];

        foreach ($buckets as $type) {
            $data = $this->tokens->find($token, $type->value);

            if ($data === null) {
                continue;
            }

            if (time() > (int) ($data['expires_at'] ?? 0)) {
                return null;
            }

            return ['type' => $type, 'data' => $data];
        }

        return null;
    }

    /** @return array<string, mixed>|null */
    public function consumeRefreshToken(string $token, ?string $clientId = null): ?array
    {
        $data = $this->tokens->find($token, TokenType::REFRESH_TOKEN->value);

        if ($data === null) {
            return null;
        }

        if ($clientId !== null && ($data['client_id'] ?? null) !== $clientId) {
            return null;
        }

        $this->tokens->delete($token, TokenType::REFRESH_TOKEN->value);

        return $data;
    }

    public function revoke(string $token, ?string $typeHint = null, ?string $clientId = null): bool
    {
        $hint = $this->hintType($typeHint);

        $types = $hint === TokenType::REFRESH_TOKEN || $hint === TokenType::URN_REFRESH_TOKEN
            ? [TokenType::REFRESH_TOKEN, TokenType::ACCESS_TOKEN]
            : [TokenType::ACCESS_TOKEN, TokenType::REFRESH_TOKEN];

        $revoked = false;

        foreach ($types as $type) {
            $data = $this->tokens->find($token, $type->value);

            if ($data === null || ($clientId !== null && ($data['client_id'] ?? null) !== $clientId)) {
                continue;
            }

            $this->tokens->delete($token, $type->value);
            $revoked = true;

            if ($type === TokenType::REFRESH_TOKEN) {
                $this->revokeRelatedAccessTokens($clientId, $data['username'] ?? null);
            }
        }

        return $revoked;
    }

    private function revokeRelatedAccessTokens(?string $clientId, mixed $username): void
    {
        foreach ($this->tokens->all(TokenType::ACCESS_TOKEN->value) as $accessToken => $data) {
            if (($data['client_id'] ?? null) === $clientId && ($data['username'] ?? null) === $username) {
                $this->tokens->delete($accessToken, TokenType::ACCESS_TOKEN->value);
            }
        }
    }

    private function hintType(?string $hint): ?TokenType
    {
        if ($hint === null || $hint === '') {
            return null;
        }

        try {
            return TokenType::normalize($hint);
        } catch (InvalidArgumentException) {
            return null;
        }
    }
}
