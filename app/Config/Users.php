<?php

declare(strict_types=1);

namespace App\Config;

final readonly class Users
{
    /**
     * Credenciais de desenvolvimento: as senhas permanecem em texto puro para
     * compatibilidade com o servidor procedural até a migração dos repositórios.
     *
     * @var array<string, array<string, mixed>>
     */
    public const DEFAULTS = [
        'usuario1' => [
            'password' => 'senha123',
            'mfa' => true,
            'email' => 'usuario1@example.com',
            'name' => 'Usuário Um',
            'phone_number' => '+55 11 98765-4321',
            'address' => 'Rua A, 123',
            'city' => 'São Paulo',
            'country' => 'Brasil',
            'picture' => 'https://via.placeholder.com/150',
            'locale' => 'pt_BR',
            'email_verified' => true,
            'phone_number_verified' => false,
        ],
        'usuario2' => [
            'password' => 'senha456',
            'email' => 'usuario2@example.com',
            'name' => 'Usuário Dois',
            'phone_number' => '+55 21 99876-5432',
            'address' => 'Avenida B, 456',
            'city' => 'Rio de Janeiro',
            'country' => 'Brasil',
            'picture' => 'https://via.placeholder.com/150',
            'locale' => 'pt_BR',
            'email_verified' => true,
            'phone_number_verified' => true,
        ],
    ];

    /** @param array<string, array<string, mixed>> $items */
    public function __construct(public array $items = self::DEFAULTS)
    {
    }

    /** @return array<string, mixed>|null */
    public function find(string $username): ?array
    {
        return $this->items[$username] ?? null;
    }

    /** @return array<string, array<string, mixed>> */
    public function all(): array
    {
        return $this->items;
    }

    public function passwordFor(string $username): ?string
    {
        $password = $this->find($username)['password'] ?? null;

        return is_string($password) ? $password : null;
    }

    public function requiresMfa(string $username): bool
    {
        return (bool) ($this->find($username)['mfa'] ?? false);
    }

    public function verifyCredentials(string $username, string $password): bool
    {
        $expected = $this->passwordFor($username);

        return $expected !== null && hash_equals($expected, $password);
    }
}
