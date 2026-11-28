<?php

declare(strict_types=1);

namespace App\Controllers\Discovery;

use App\Attributes\Route;
use App\Config\App;
use App\Config\OAuth;
use App\Core\Controller;
use App\Core\Request;
use App\Core\Response;
use App\Enums\GrantType;
use App\Enums\ResponseType;

final readonly class WellKnownController extends Controller
{
    public function __construct(
        Request $request,
        private App $app,
        private OAuth $oauth,
    ) {
        parent::__construct($request);
    }

    #[Route(method: 'GET', path: '/.well-known/openid-configuration')]
    public function index(): Response
    {
        $base = rtrim($this->app->baseUrl, '/');

        return $this->json([
            'issuer' => $base,
            'authorization_endpoint' => $base . '/authorize',
            'token_endpoint' => $base . '/token',
            'userinfo_endpoint' => $base . '/userinfo',
            'device_authorization_endpoint' => $base . '/device',
            'device_verification_uri' => $base . '/device/verify',
            'revocation_endpoint' => $base . '/revoke',
            'introspection_endpoint' => $base . '/introspect',
            'response_types_supported' => array_map(
                static fn (ResponseType $case): string => $case->value,
                ResponseType::cases(),
            ),
            'grant_types_supported' => $this->grantTypes(),
            'subject_types_supported' => ['public'],
            'id_token_signing_alg_values_supported' => ['HS256', 'RS256'],
            'scopes_supported' => array_keys($this->oauth->scopes),
            'claims_supported' => $this->claims(),
            'token_endpoint_auth_methods_supported' => [
                'client_secret_basic',
                'client_secret_post',
                'none',
                'client_assertion_jwt',
                'client_assertion_saml2',
            ],
            'code_challenge_methods_supported' => ['plain', 'S256'],
        ]);
    }

    /** @return list<string> */
    private function grantTypes(): array
    {
        $types = [];

        foreach (GrantType::cases() as $case) {
            if ($case === GrantType::TOKEN_EXCHANGE_OPAQUE) {
                continue;
            }

            $types[] = $case->value;
        }

        return $types;
    }

    /** @return list<string> */
    private function claims(): array
    {
        $claims = [];

        foreach ($this->oauth->scopes as $scope) {
            foreach ($scope['claims'] ?? [] as $claim) {
                $claims[] = $claim;
            }
        }

        return array_values(array_unique($claims));
    }
}
