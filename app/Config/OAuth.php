<?php

declare(strict_types=1);

namespace App\Config;

final readonly class OAuth
{
    public const DEFAULT_SCOPE = 'openid profile';
    public const DEFAULT_CODE_CHALLENGE_METHOD = 'plain';

    /** @var array<string, array{description: string, claims: list<string>}> */
    public const SCOPES = [
        'openid' => [
            'description' => 'Acesso básico',
            'claims' => ['sub'],
        ],
        'profile' => [
            'description' => 'Informações de perfil',
            'claims' => ['name', 'picture', 'locale', 'family_name', 'given_name'],
        ],
        'email' => [
            'description' => 'Acesso ao email',
            'claims' => ['email', 'email_verified'],
        ],
        'address' => [
            'description' => 'Acesso ao endereço',
            'claims' => ['address'],
        ],
        'phone' => [
            'description' => 'Acesso ao telefone',
            'claims' => ['phone_number', 'phone_number_verified'],
        ],
    ];

    /** @param array<string, array{description: string, claims: list<string>}> $scopes */
    public function __construct(
        public int $accessTokenTtl = 3600,
        public int $refreshTokenTtl = 2592000,
        public int $authorizationCodeTtl = 600,
        public int $deviceCodeTtl = 600,
        public int $devicePollingInterval = 5,
        public string $jwtSecret = 'segredo_jwt_local_dev_1234567890',
        public string $defaultScope = self::DEFAULT_SCOPE,
        public string $defaultCodeChallengeMethod = self::DEFAULT_CODE_CHALLENGE_METHOD,
        public array $scopes = self::SCOPES,
    ) {
    }

    public function isScopeKnown(string $scope): bool
    {
        return array_key_exists($scope, $this->scopes);
    }

    /** @param list<string> $scopes @return list<string> */
    public function claimsForScopes(array $scopes): array
    {
        $claims = [];

        foreach ($scopes as $scope) {
            foreach ($this->scopes[$scope]['claims'] ?? [] as $claim) {
                if (!in_array($claim, $claims, true)) {
                    $claims[] = $claim;
                }
            }
        }

        return $claims;
    }
}
