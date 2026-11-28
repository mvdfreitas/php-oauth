<?php

declare(strict_types=1);

namespace App\Services\Token;

use App\Config\OAuth;
use App\Contracts\JwtServiceInterface;
use App\Contracts\StorageInterface;
use App\Contracts\TokenServiceInterface;
use App\Enums\TokenType;
use InvalidArgumentException;

use function App\Helpers\parseScopes;
use function App\Helpers\randomToken;

final readonly class TokenService implements TokenServiceInterface
{
    public function __construct(
        private StorageInterface $storage,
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

        $storage = $this->storage->load();
        $now = time();
        $accessToken = randomToken(32);

        $storage['access_tokens'][$accessToken] = array_merge([
            'client_id' => $clientId,
            'username' => $username,
            'scope' => $scope,
            'created_at' => $now,
            'expires_at' => $now + $ttl,
        ], $metadata);

        $response = [
            'access_token' => $accessToken,
            'token_type' => TokenType::BEARER->value,
            'expires_in' => $ttl,
            'scope' => $scope,
        ];

        if ($withRefreshToken) {
            $refreshToken = randomToken(32);
            $storage['refresh_tokens'][$refreshToken] = [
                'client_id' => $clientId,
                'username' => $username,
                'scope' => $scope,
                'created_at' => $now,
                'expires_at' => $now + $this->oauth->refreshTokenTtl,
            ];
            $response['refresh_token'] = $refreshToken;
        }

        $this->storage->save($storage);

        if (in_array('openid', parseScopes($scope), true)) {
            $response['id_token'] = $this->jwt->idToken($username, $clientId, $nonce);
        }

        return $response;
    }

    public function find(string $token, ?string $typeHint = null): ?array
    {
        $storage = $this->storage->load();
        $hint = $this->hintType($typeHint);

        $buckets = $hint === TokenType::REFRESH_TOKEN || $hint === TokenType::URN_REFRESH_TOKEN
            ? [TokenType::REFRESH_TOKEN, TokenType::ACCESS_TOKEN]
            : [TokenType::ACCESS_TOKEN, TokenType::REFRESH_TOKEN];

        foreach ($buckets as $type) {
            $data = $storage[$this->bucket($type)][$token] ?? null;

            if (!is_array($data)) {
                continue;
            }

            if (time() > (int) ($data['expires_at'] ?? 0)) {
                return null;
            }

            return ['type' => $type, 'data' => $data];
        }

        return null;
    }

    public function revoke(string $token, ?string $typeHint = null, ?string $clientId = null): bool
    {
        $storage = $this->storage->load();
        $hint = $this->hintType($typeHint);

        $types = $hint === TokenType::REFRESH_TOKEN || $hint === TokenType::URN_REFRESH_TOKEN
            ? [TokenType::REFRESH_TOKEN, TokenType::ACCESS_TOKEN]
            : [TokenType::ACCESS_TOKEN, TokenType::REFRESH_TOKEN];

        $revoked = false;

        foreach ($types as $type) {
            $bucket = $this->bucket($type);
            $data = $storage[$bucket][$token] ?? null;

            if (!is_array($data) || ($clientId !== null && ($data['client_id'] ?? null) !== $clientId)) {
                continue;
            }

            unset($storage[$bucket][$token]);
            $revoked = true;

            if ($type === TokenType::REFRESH_TOKEN) {
                $this->revokeRelatedAccessTokens($storage, $clientId, $data['username'] ?? null);
            }
        }

        $this->storage->save($storage);

        return $revoked;
    }

    /** @param array<string, mixed> $storage */
    private function revokeRelatedAccessTokens(array &$storage, ?string $clientId, mixed $username): void
    {
        foreach ($storage['access_tokens'] ?? [] as $accessToken => $data) {
            if (($data['client_id'] ?? null) === $clientId && ($data['username'] ?? null) === $username) {
                unset($storage['access_tokens'][$accessToken]);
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

    private function bucket(TokenType $type): string
    {
        return match ($type) {
            TokenType::REFRESH_TOKEN, TokenType::URN_REFRESH_TOKEN => 'refresh_tokens',
            default => 'access_tokens',
        };
    }
}
