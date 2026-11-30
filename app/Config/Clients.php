<?php

declare(strict_types=1);

namespace App\Config;

use App\Enums\GrantType;
use App\Enums\ResponseType;

final readonly class Clients
{
    /** @var array<string, array<string, mixed>> */
    public const DEFAULTS = [
        'cliente_teste' => [
            'client_id' => 'cliente_teste',
            'client_secret' => 'senha_secreta_123',
            'client_name' => 'Aplicação de Teste',
            'redirect_uris' => [
                'http://localhost:8001/oauth2_client.php',
                'http://localhost:8001/index.php',
                'http://localhost:8001/callback.php',
                'http://localhost:3000/callback',
            ],
            'response_types' => [
                ResponseType::CODE->value,
                ResponseType::TOKEN->value,
                ResponseType::ID_TOKEN->value,
                ResponseType::ID_TOKEN_TOKEN->value,
                ResponseType::CODE_TOKEN->value,
                ResponseType::CODE_ID_TOKEN->value,
                ResponseType::CODE_ID_TOKEN_TOKEN->value,
            ],
            'grant_types' => [
                GrantType::AUTHORIZATION_CODE->value,
                GrantType::REFRESH_TOKEN->value,
                GrantType::IMPLICIT->value,
                GrantType::DEVICE_CODE->value,
                GrantType::DEVICE_CODE_ALIAS->value,
                GrantType::JWT_BEARER->value,
                GrantType::TOKEN_EXCHANGE->value,
            ],
            'allowed_audiences' => ['http://localhost:8000/api', 'api://gateway'],
            'token_endpoint_auth_method' => 'client_secret_basic',
            'logo_uri' => 'https://via.placeholder.com/200',
            'contacts' => ['admin@example.com'],
        ],
        'api_recursos' => [
            'client_id' => 'api_recursos',
            'client_secret' => 'segredo_api_456',
            'client_name' => 'API de Recursos (Resource Server)',
            'redirect_uris' => [],
            'response_types' => [],
            'grant_types' => [],
            'token_endpoint_auth_method' => 'client_secret_basic',
        ],
        'spa_publica' => [
            'client_id' => 'spa_publica',
            'client_secret' => null,
            'public' => true,
            'client_name' => 'SPA Pública (React/Angular)',
            'redirect_uris' => [
                'http://localhost:3000/callback',
                'http://localhost:8001/oauth2_client.php',
            ],
            'response_types' => [
                ResponseType::CODE->value,
                ResponseType::CODE_TOKEN->value,
                ResponseType::CODE_ID_TOKEN->value,
                ResponseType::CODE_ID_TOKEN_TOKEN->value,
            ],
            'grant_types' => [
                GrantType::AUTHORIZATION_CODE->value,
                GrantType::REFRESH_TOKEN->value,
            ],
            'token_endpoint_auth_method' => 'none',
        ],
        'cliente_saml' => [
            'client_id' => 'cliente_saml',
            'client_secret' => null,
            'client_name' => 'Cliente SAML 2.0 Bearer',
            'redirect_uris' => [],
            'response_types' => [],
            'grant_types' => [GrantType::SAML2_BEARER->value],
            'allowed_scopes' => ['openid', 'profile', 'email'],
            'token_endpoint_auth_method' => 'client_secret_basic',
            'saml_trust' => [
                'issuers' => ['test-saml-issuer', 'https://idp.example.com/issuer'],
                'audience' => ['http://localhost:8000/oauth2_complete.php', 'cliente_saml'],
                'keys' => [
                    'public_key_pem' => null,
                    'x509' => null,
                ],
                'clock_skew' => 60,
            ],
        ],
    ];

    public static function forDevelopment(): self
    {
        $publicKeyPath = dirname(__DIR__, 2) . '/tests/Fixtures/saml_test_public.pem';
        $publicKey = is_file($publicKeyPath) ? file_get_contents($publicKeyPath) : false;

        if (!is_string($publicKey) || $publicKey === '') {
            return new self();
        }

        $items = self::DEFAULTS;
        $items['cliente_saml']['saml_trust']['keys']['public_key_pem'] = $publicKey;

        return new self($items);
    }

    /** @param array<string, array<string, mixed>> $items */
    public function __construct(public array $items = self::DEFAULTS)
    {
    }

    /** @return array<string, mixed>|null */
    public function find(string $clientId): ?array
    {
        return $this->items[$clientId] ?? null;
    }

    /** @return array<string, array<string, mixed>> */
    public function all(): array
    {
        return $this->items;
    }

    public function isPublic(string $clientId): bool
    {
        $client = $this->find($clientId);

        return $client !== null && (bool) ($client['public'] ?? $client['client_secret'] === null);
    }

    /** @return list<string> */
    public function redirectUris(string $clientId): array
    {
        return $this->find($clientId)['redirect_uris'] ?? [];
    }

    /** @return list<string> */
    public function grantTypes(string $clientId): array
    {
        return $this->find($clientId)['grant_types'] ?? [];
    }

    /** @return list<string> */
    public function responseTypes(string $clientId): array
    {
        return $this->find($clientId)['response_types'] ?? [];
    }

    /** @return list<string> */
    public function allowedScopes(string $clientId): array
    {
        return $this->find($clientId)['allowed_scopes'] ?? [];
    }

    /** @return array<string, mixed> */
    public function samlTrust(string $clientId): array
    {
        return $this->find($clientId)['saml_trust'] ?? [];
    }
}
