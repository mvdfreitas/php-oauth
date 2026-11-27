<?php

declare(strict_types=1);

namespace App\Contracts;

interface UserRepositoryInterface
{
    /** @return array<string, mixed>|null */
    public function find(string $username): ?array;

    /** @return array<string, array<string, mixed>> */
    public function all(): array;

    public function verifyCredentials(string $username, string $password): bool;
}
