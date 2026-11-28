<?php

declare(strict_types=1);

namespace App\Models;

final class AuthorizationCode
{
    public function __construct(
        public readonly string $code,
        public readonly string $clientId,
        public readonly string $username,
        public readonly string $scope,
        public readonly string $redirectUri,
        public readonly ?string $nonce,
        public readonly ?string $responseType,
        public readonly ?string $codeChallenge,
        public readonly ?string $codeChallengeMethod,
        public readonly int $createdAt,
        public readonly int $expiresAt,
    ) {
    }

    public bool $expired {
        get => time() > $this->expiresAt;
    }

    /** @param array<string, mixed> $data */
    public static function fromArray(string $code, array $data): self
    {
        return new self(
            code: $code,
            clientId: (string) ($data['client_id'] ?? ''),
            username: (string) ($data['username'] ?? ''),
            scope: (string) ($data['scope'] ?? ''),
            redirectUri: (string) ($data['redirect_uri'] ?? ''),
            nonce: self::nullableString($data['nonce'] ?? null),
            responseType: self::nullableString($data['response_type'] ?? null),
            codeChallenge: self::nullableString($data['code_challenge'] ?? null),
            codeChallengeMethod: self::nullableString($data['code_challenge_method'] ?? null),
            createdAt: (int) ($data['created_at'] ?? 0),
            expiresAt: (int) ($data['expires_at'] ?? 0),
        );
    }

    /** @return array<string, mixed> */
    public function toArray(): array
    {
        return [
            'client_id' => $this->clientId,
            'username' => $this->username,
            'scope' => $this->scope,
            'redirect_uri' => $this->redirectUri,
            'nonce' => $this->nonce,
            'response_type' => $this->responseType,
            'code_challenge' => $this->codeChallenge,
            'code_challenge_method' => $this->codeChallengeMethod,
            'created_at' => $this->createdAt,
            'expires_at' => $this->expiresAt,
        ];
    }

    private static function nullableString(mixed $value): ?string
    {
        return is_string($value) && $value !== '' ? $value : null;
    }
}
