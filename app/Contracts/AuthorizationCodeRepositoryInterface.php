<?php

declare(strict_types=1);

namespace App\Contracts;

interface AuthorizationCodeRepositoryInterface
{
    /** @param array<string, mixed> $data */
    public function save(string $code, array $data): void;

    /** @return array<string, mixed>|null */
    public function find(string $code): ?array;

    public function consume(string $code): bool;
}
