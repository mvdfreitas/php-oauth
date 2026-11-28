<?php

declare(strict_types=1);

namespace App\Contracts;

interface TokenRepositoryInterface
{
    /** @param array<string, mixed> $data */
    public function save(string $token, string $type, array $data): void;

    /** @return array<string, mixed>|null */
    public function find(string $token, string $type): ?array;

    /** @return array<string, array<string, mixed>> */
    public function all(string $type): array;

    public function delete(string $token, string $type): bool;

    public function deleteExpired(string $type): int;
}
