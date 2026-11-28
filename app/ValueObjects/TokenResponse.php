<?php

declare(strict_types=1);

namespace App\ValueObjects;

use App\Enums\TokenType;

final readonly class TokenResponse
{
    public const BEARER = TokenType::BEARER->value;

    public function __construct(
        public string $accessToken,
        public string $tokenType = self::BEARER,
        public int $expiresIn = 0,
        public ?string $refreshToken = null,
        public string $scope = '',
        public ?string $idToken = null,
        public ?string $issuedTokenType = null,
    ) {
    }

    /** @param array<string, mixed> $data */
    public static function fromArray(array $data): self
    {
        return new self(
            accessToken: (string) ($data['access_token'] ?? ''),
            tokenType: (string) ($data['token_type'] ?? self::BEARER),
            expiresIn: (int) ($data['expires_in'] ?? 0),
            refreshToken: self::nullableString($data['refresh_token'] ?? null),
            scope: (string) ($data['scope'] ?? ''),
            idToken: self::nullableString($data['id_token'] ?? null),
            issuedTokenType: self::nullableString($data['issued_token_type'] ?? null),
        );
    }

    /** @return array<string, mixed> */
    public function toArray(): array
    {
        $data = [
            'access_token' => $this->accessToken,
            'token_type' => $this->tokenType,
            'expires_in' => $this->expiresIn,
            'scope' => $this->scope,
        ];

        $optional = [
            'refresh_token' => $this->refreshToken,
            'id_token' => $this->idToken,
            'issued_token_type' => $this->issuedTokenType,
        ];

        foreach ($optional as $key => $value) {
            if ($value !== null) {
                $data[$key] = $value;
            }
        }

        return $data;
    }

    private static function nullableString(mixed $value): ?string
    {
        return is_string($value) && $value !== '' ? $value : null;
    }
}
