<?php

declare(strict_types=1);

namespace App\Repositories;

use App\Contracts\AuthorizationCodeRepositoryInterface;
use App\Contracts\StorageInterface;
use App\Models\AuthorizationCode;

final readonly class AuthCodeRepository implements AuthorizationCodeRepositoryInterface
{
    public function __construct(private StorageInterface $storage)
    {
    }

    /** @param array<string, mixed> $data */
    public function save(string $code, array $data): void
    {
        $storage = $this->storage->load();
        $storage['auth_codes'][$code] = $data;
        $this->storage->save($storage);
    }

    /** @return array<string, mixed>|null */
    public function find(string $code): ?array
    {
        $data = $this->storage->load()['auth_codes'][$code] ?? null;

        return is_array($data) ? $data : null;
    }

    /** @return array<string, array<string, mixed>> */
    public function all(): array
    {
        $data = $this->storage->load()['auth_codes'] ?? [];

        return is_array($data) ? $data : [];
    }

    public function consume(string $code): bool
    {
        $storage = $this->storage->load();

        if (!isset($storage['auth_codes'][$code])) {
            return false;
        }

        unset($storage['auth_codes'][$code]);
        $this->storage->save($storage);

        return true;
    }

    public function findModel(string $code): ?AuthorizationCode
    {
        $data = $this->find($code);

        return $data === null ? null : AuthorizationCode::fromArray($code, $data);
    }

    /** @return array<string, AuthorizationCode> */
    public function allModels(): array
    {
        $models = [];

        foreach ($this->all() as $code => $data) {
            $models[$code] = AuthorizationCode::fromArray($code, $data);
        }

        return $models;
    }
}
