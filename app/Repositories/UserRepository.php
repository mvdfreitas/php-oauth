<?php

declare(strict_types=1);

namespace App\Repositories;

use App\Config\Users;
use App\Contracts\UserRepositoryInterface;
use App\Models\User;

final readonly class UserRepository implements UserRepositoryInterface
{
    public function __construct(private Users $config)
    {
    }

    /** @return array<string, mixed>|null */
    public function find(string $username): ?array
    {
        return $this->config->find($username);
    }

    /** @return array<string, array<string, mixed>> */
    public function all(): array
    {
        return $this->config->all();
    }

    public function verifyCredentials(string $username, string $password): bool
    {
        return $this->config->verifyCredentials($username, $password);
    }

    public function findModel(string $username): ?User
    {
        $data = $this->find($username);

        return $data === null ? null : User::fromArray($username, $data);
    }

    /** @return array<string, User> */
    public function allModels(): array
    {
        $models = [];

        foreach ($this->all() as $username => $data) {
            $models[$username] = User::fromArray($username, $data);
        }

        return $models;
    }
}
