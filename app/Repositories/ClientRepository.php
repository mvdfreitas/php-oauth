<?php

declare(strict_types=1);

namespace App\Repositories;

use App\Config\Clients;
use App\Contracts\ClientRepositoryInterface;
use App\Models\Client;

final readonly class ClientRepository implements ClientRepositoryInterface
{
    public function __construct(private Clients $config)
    {
    }

    /** @return array<string, mixed>|null */
    public function find(string $clientId): ?array
    {
        return $this->config->find($clientId);
    }

    /** @return array<string, array<string, mixed>> */
    public function all(): array
    {
        return $this->config->all();
    }

    public function isPublic(string $clientId): bool
    {
        return $this->config->isPublic($clientId);
    }

    public function findModel(string $clientId): ?Client
    {
        $data = $this->find($clientId);

        return $data === null ? null : Client::fromArray($data);
    }

    /** @return array<string, Client> */
    public function allModels(): array
    {
        $models = [];

        foreach ($this->all() as $clientId => $data) {
            $models[$clientId] = Client::fromArray($data);
        }

        return $models;
    }
}
