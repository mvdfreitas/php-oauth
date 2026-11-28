<?php

declare(strict_types=1);

namespace App\Repositories;

use App\Contracts\StorageInterface;
use App\Contracts\TokenRepositoryInterface;
use App\Enums\TokenType;
use App\Models\AccessToken;

final readonly class TokenRepository implements TokenRepositoryInterface
{
    public function __construct(private StorageInterface $storage)
    {
    }

    /** @param array<string, mixed> $data */
    public function save(string $token, string $type, array $data): void
    {
        $storage = $this->storage->load();
        $storage[$this->bucket($type)][$token] = $data;
        $this->storage->save($storage);
    }

    /** @return array<string, mixed>|null */
    public function find(string $token, string $type): ?array
    {
        $storage = $this->storage->load();
        $data = $storage[$this->bucket($type)][$token] ?? null;

        return is_array($data) ? $data : null;
    }

    /** @return array<string, array<string, mixed>> */
    public function all(string $type): array
    {
        $data = $this->storage->load()[$this->bucket($type)] ?? [];

        return is_array($data) ? $data : [];
    }

    public function delete(string $token, string $type): bool
    {
        $storage = $this->storage->load();
        $bucket = $this->bucket($type);

        if (!isset($storage[$bucket][$token])) {
            return false;
        }

        unset($storage[$bucket][$token]);
        $this->storage->save($storage);

        return true;
    }

    public function deleteExpired(string $type): int
    {
        $storage = $this->storage->load();
        $bucket = $this->bucket($type);
        $removed = 0;

        foreach ($storage[$bucket] ?? [] as $token => $data) {
            if (time() > (int) ($data['expires_at'] ?? 0)) {
                unset($storage[$bucket][$token]);
                $removed++;
            }
        }

        if ($removed > 0) {
            $this->storage->save($storage);
        }

        return $removed;
    }

    public function findModel(string $token, string $type): ?AccessToken
    {
        $data = $this->find($token, $type);

        return $data === null ? null : AccessToken::fromArray($token, $data);
    }

    /** @return array<string, AccessToken> */
    public function allModels(string $type): array
    {
        $models = [];

        foreach ($this->all($type) as $token => $data) {
            $models[$token] = AccessToken::fromArray($token, $data);
        }

        return $models;
    }

    private function bucket(string $type): string
    {
        return match (TokenType::normalize($type)) {
            TokenType::REFRESH_TOKEN, TokenType::URN_REFRESH_TOKEN => 'refresh_tokens',
            default => 'access_tokens',
        };
    }
}
