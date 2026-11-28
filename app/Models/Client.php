<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\GrantType;
use App\Enums\ResponseType;
use BackedEnum;

final readonly class Client
{
    /**
     * @param list<string>           $redirectUris
     * @param list<GrantType>        $grantTypes
     * @param list<ResponseType>     $responseTypes
     * @param list<string>           $allowedAudiences
     * @param array<string, mixed>   $samlTrust
     */
    public function __construct(
        public string $clientId,
        public ?string $secret,
        public string $name,
        public array $redirectUris = [],
        public array $grantTypes = [],
        public array $responseTypes = [],
        public array $allowedAudiences = [],
        public array $samlTrust = [],
        public bool $isPublic = false,
        public ?string $tokenEndpointAuthMethod = null,
    ) {
    }

    /** @param array<string, mixed> $data */
    public static function fromArray(array $data): self
    {
        $secret = $data['client_secret'] ?? null;

        return new self(
            clientId: (string) ($data['client_id'] ?? ''),
            secret: self::nullableString($secret),
            name: (string) ($data['client_name'] ?? ''),
            redirectUris: self::stringList($data['redirect_uris'] ?? []),
            grantTypes: self::enumList(GrantType::class, $data['grant_types'] ?? []),
            responseTypes: self::enumList(ResponseType::class, $data['response_types'] ?? []),
            allowedAudiences: self::stringList($data['allowed_audiences'] ?? []),
            samlTrust: is_array($data['saml_trust'] ?? null) ? $data['saml_trust'] : [],
            isPublic: (bool) ($data['public'] ?? false) || $secret === null,
            tokenEndpointAuthMethod: self::nullableString($data['token_endpoint_auth_method'] ?? null),
        );
    }

    public function isPublic(): bool
    {
        return $this->isPublic || $this->secret === null;
    }

    public function allowsGrant(GrantType $grantType): bool
    {
        return in_array($grantType, $this->grantTypes, true);
    }

    public function allowsResponseType(ResponseType $responseType): bool
    {
        return in_array($responseType, $this->responseTypes, true);
    }

    public function allowsRedirectUri(string $uri): bool
    {
        return in_array($uri, $this->redirectUris, true);
    }

    public function allowsAudience(string $audience): bool
    {
        return in_array($audience, $this->allowedAudiences, true);
    }

    private static function nullableString(mixed $value): ?string
    {
        return is_string($value) && $value !== '' ? $value : null;
    }

    /** @return list<string> */
    private static function stringList(mixed $values): array
    {
        if (!is_array($values)) {
            return [];
        }

        return array_values(array_filter($values, static fn (mixed $value): bool => is_string($value)));
    }

    /**
     * @template T of BackedEnum
     * @param class-string<T> $enumClass
     * @return list<T>
     */
    private static function enumList(string $enumClass, mixed $values): array
    {
        if (!is_array($values)) {
            return [];
        }

        $cases = [];

        foreach ($values as $value) {
            if (!is_string($value)) {
                continue;
            }

            $case = $enumClass::tryFrom($value);

            if ($case !== null) {
                $cases[] = $case;
            }
        }

        return $cases;
    }
}
