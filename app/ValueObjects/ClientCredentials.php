<?php

declare(strict_types=1);

namespace App\ValueObjects;

use InvalidArgumentException;

final readonly class ClientCredentials
{
    public function __construct(
        public ?string $clientId = null,
        public ?string $secret = null,
        public ?string $assertionType = null,
        public ?string $assertion = null,
    ) {
    }

    /** @param array<string, mixed> $parameters */
    public static function fromArray(array $parameters): self
    {
        return new self(
            clientId: self::stringParam($parameters, 'client_id'),
            secret: self::stringParam($parameters, 'client_secret'),
            assertionType: self::stringParam($parameters, 'client_assertion_type'),
            assertion: self::stringParam($parameters, 'client_assertion'),
        );
    }

    public function hasAssertion(): bool
    {
        return $this->assertion !== null;
    }

    /** @param array<string, mixed> $parameters */
    private static function stringParam(array $parameters, string $key): ?string
    {
        $value = $parameters[$key] ?? null;

        if ($value === null || $value === '') {
            return null;
        }

        if (is_string($value)) {
            return $value;
        }

        if (is_int($value) || is_float($value)) {
            return (string) $value;
        }

        throw new InvalidArgumentException(sprintf('Parâmetro %s inválido.', $key));
    }
}
