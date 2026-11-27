<?php

declare(strict_types=1);

namespace App\Contracts;

interface ClientRepositoryInterface
{
    /** @return array<string, mixed>|null */
    public function find(string $clientId): ?array;

    /** @return array<string, array<string, mixed>> */
    public function all(): array;

    public function isPublic(string $clientId): bool;
}
