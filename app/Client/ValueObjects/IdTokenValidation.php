<?php

declare(strict_types=1);

namespace App\Client\ValueObjects;

final readonly class IdTokenValidation
{
    /** @param array<string, mixed> $claims */
    public function __construct(
        public bool $valid,
        public ?string $error,
        public array $claims = [],
    ) {
    }
}
