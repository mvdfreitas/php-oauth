<?php

declare(strict_types=1);

namespace App\Contracts;

interface StorageInterface
{
    /** @return array<string, mixed> */
    public function load(): array;

    /** @param array<string, mixed> $data */
    public function save(array $data): void;

    public function clear(): void;

    public function path(): string;
}
