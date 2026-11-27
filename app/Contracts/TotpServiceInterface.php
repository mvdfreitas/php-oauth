<?php

declare(strict_types=1);

namespace App\Contracts;

interface TotpServiceInterface
{
    public function generateSecret(): string;

    public function generate(string $secret, ?int $time = null): string;

    public function verify(string $secret, string $code, int $window = 1): bool;

    public function otpauthUri(string $username, string $secret): string;
}
