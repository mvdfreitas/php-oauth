<?php

declare(strict_types=1);

namespace App\Models;

final readonly class User
{
    /** @param array<string, mixed> $claims */
    public function __construct(
        public string $username,
        public ?string $password,
        public bool $mfa,
        public array $claims,
    ) {
    }

    /** @param array<string, mixed> $data */
    public static function fromArray(string $username, array $data): self
    {
        $password = $data['password'] ?? null;
        $claims = $data;
        unset($claims['password'], $claims['mfa']);

        return new self(
            username: $username,
            password: is_string($password) && $password !== '' ? $password : null,
            mfa: (bool) ($data['mfa'] ?? false),
            claims: $claims,
        );
    }

    public function verifyPassword(string $password): bool
    {
        return $this->password !== null && hash_equals($this->password, $password);
    }

    public function requiresMfa(): bool
    {
        return $this->mfa;
    }

    public function claim(string $name): mixed
    {
        return $this->claims[$name] ?? null;
    }

    /** @return array<string, mixed> */
    public function toArray(): array
    {
        return array_merge($this->claims, [
            'password' => $this->password,
            'mfa' => $this->mfa,
        ]);
    }
}
