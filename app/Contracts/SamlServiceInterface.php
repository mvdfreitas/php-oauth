<?php

declare(strict_types=1);

namespace App\Contracts;

interface SamlServiceInterface
{
    /** @return array<string, mixed> */
    public function parse(string $xml): array;

    public function issuer(string $assertion): ?string;

    /**
     * @param array<string, mixed> $trustConfig
     * @return array<string, mixed>
     */
    public function validateAssertion(
        string $assertion,
        array $trustConfig,
        string $recipient,
        ?string $clientId = null,
    ): array;
}
