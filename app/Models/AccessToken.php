<?php

declare(strict_types=1);

namespace App\Models;

final class AccessToken
{
    /**
     * @param array<string, mixed> $metadata
     */
    public function __construct(
        public readonly string $token,
        public readonly string $clientId,
        public readonly string $username,
        public readonly string $scope,
        public readonly int $createdAt,
        public readonly int $expiresAt,
        public readonly array $metadata = [],
    ) {
    }

    public bool $expired {
        get => time() > $this->expiresAt;
    }

    /** @param array<string, mixed> $data */
    public static function fromArray(string $token, array $data): self
    {
        $known = [
            'client_id',
            'username',
            'scope',
            'created_at',
            'expires_at',
        ];

        return new self(
            token: $token,
            clientId: (string) ($data['client_id'] ?? ''),
            username: (string) ($data['username'] ?? ''),
            scope: (string) ($data['scope'] ?? ''),
            createdAt: (int) ($data['created_at'] ?? 0),
            expiresAt: (int) ($data['expires_at'] ?? 0),
            metadata: array_diff_key($data, array_flip($known)),
        );
    }

    /** @return array<string, mixed> */
    public function toArray(): array
    {
        return array_merge($this->metadata, [
            'client_id' => $this->clientId,
            'username' => $this->username,
            'scope' => $this->scope,
            'created_at' => $this->createdAt,
            'expires_at' => $this->expiresAt,
        ]);
    }
}
