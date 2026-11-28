<?php

declare(strict_types=1);

namespace App\Services\OAuth;

use App\Config\App;
use App\Config\Clients;
use App\Config\OAuth;
use App\Config\Users;
use App\Contracts\JwtServiceInterface;
use App\Contracts\OAuthServiceInterface;
use App\Contracts\SamlServiceInterface;
use App\Contracts\StorageInterface;
use App\Contracts\TokenServiceInterface;
use App\Enums\GrantType;
use App\Enums\ResponseType;
use App\Enums\TokenType;
use InvalidArgumentException;

use function App\Helpers\filterUserDataByClaims;
use function App\Helpers\isScopeSubset;
use function App\Helpers\parseScopes;
use function App\Helpers\randomToken;
use function App\Helpers\userCode;
use function App\Helpers\validateScopes;
use function App\Helpers\verifyPkce;

final class OAuthService implements OAuthServiceInterface
{
    public function __construct(
        private readonly Clients $clients,
        private readonly Users $users,
        private readonly OAuth $oauth,
        private readonly App $app,
        private readonly StorageInterface $storage,
        private readonly TokenServiceInterface $tokens,
        private readonly JwtServiceInterface $jwt,
        private readonly SamlServiceInterface $saml,
    ) {
    }

    public function grant(GrantType $grantType, array $parameters): array
    {
        $client = $this->resolveClient($parameters, $grantType);
        $clientId = $client['client_id'];
        $storage = $this->storage->load();

        try {
            $outcome = match ($grantType) {
                GrantType::AUTHORIZATION_CODE => $this->authorizationCode($clientId, $parameters, $storage),
                GrantType::REFRESH_TOKEN => $this->refreshToken($clientId, $parameters, $storage),
                GrantType::PASSWORD => $this->password($parameters),
                GrantType::CLIENT_CREDENTIALS => $this->clientCredentials($clientId, $parameters),
                GrantType::JWT_BEARER => $this->jwtBearer($parameters),
                GrantType::SAML2_BEARER => $this->samlBearer($clientId, $parameters),
                GrantType::DEVICE_CODE, GrantType::DEVICE_CODE_ALIAS => $this->deviceCode($clientId, $parameters, $storage),
                GrantType::TOKEN_EXCHANGE => $this->tokenExchange($clientId, $parameters),
                GrantType::IMPLICIT, GrantType::TOKEN_EXCHANGE_OPAQUE => throw OAuthException::unsupportedGrantType(),
            };
        } finally {
            $this->storage->save($storage);
        }

        $response = $this->tokens->issue(
            $clientId,
            $outcome['username'],
            $outcome['scope'],
            $this->oauth->accessTokenTtl,
            $outcome['with_refresh_token'],
            $outcome['metadata'],
            $outcome['nonce'],
        );

        if ($outcome['issued_token_type'] !== null) {
            $response['issued_token_type'] = $outcome['issued_token_type'];
        }

        return $response;
    }

    public function authenticateClient(string $clientId, ?string $secret, ?string $assertion = null): bool
    {
        $assertionType = null;

        if ($assertion !== null) {
            $assertionType = substr_count($assertion, '.') === 2
                ? TokenType::CLIENT_ASSERTION_JWT->value
                : TokenType::CLIENT_ASSERTION_SAML2->value;
        }

        try {
            return $this->authenticate($clientId, $secret, $assertionType, $assertion)['authenticated'];
        } catch (OAuthException) {
            return false;
        }
    }

    /** @return array{client_id: string, authenticated: bool} */
    public function authenticate(
        string $clientId,
        ?string $secret,
        ?string $assertionType = null,
        ?string $assertion = null,
        ?GrantType $grantType = null,
    ): array {
        return $this->resolveClient([
            'client_id' => $clientId,
            'client_secret' => $secret,
            'client_assertion_type' => $assertionType,
            'client_assertion' => $assertion,
            'grant_type' => $grantType?->value,
        ], $grantType);
    }

    /**
     * @param array<string, mixed> $parameters
     * @return array{client_id: string, authenticated: bool}
     */
    public function resolveClient(array $parameters, ?GrantType $grantType = null): array
    {
        $clientId = $this->stringParam($parameters, 'client_id');
        $secret = $this->stringParam($parameters, 'client_secret');
        $assertionType = $this->stringParam($parameters, 'client_assertion_type');
        $assertion = $this->stringParam($parameters, 'client_assertion');

        if ($assertion !== null) {
            return match ($assertionType) {
                TokenType::CLIENT_ASSERTION_JWT->value => $this->authenticateJwtAssertion($assertion, $clientId),
                TokenType::CLIENT_ASSERTION_SAML2->value => $this->authenticateSamlAssertion($assertion, $clientId),
                default => throw OAuthException::invalidClient('client_assertion_type não suportado'),
            };
        }

        if ($clientId === null || $this->clients->find($clientId) === null) {
            throw OAuthException::invalidClient('Client ID inválido', 400);
        }

        $assertionGrant = $grantType !== null
            && in_array($grantType, [GrantType::JWT_BEARER, GrantType::SAML2_BEARER], true);

        if (!$assertionGrant && !$this->clients->isPublic($clientId)) {
            $expected = $this->clients->find($clientId)['client_secret'] ?? null;

            if (!is_string($expected) || $secret === null || !hash_equals($expected, $secret)) {
                throw OAuthException::invalidClient('Client secret inválido');
            }
        }

        return ['client_id' => $clientId, 'authenticated' => true];
    }

    /** @param array<string, mixed> $authParams */
    public function completeAuthorization(array $authParams, string $username): string
    {
        $clientId = $this->stringParam($authParams, 'client_id')
            ?? throw OAuthException::invalidRequest('client_id ausente');
        $redirectUri = $this->stringParam($authParams, 'redirect_uri')
            ?? throw OAuthException::invalidRequest('redirect_uri ausente');

        try {
            $responseType = ResponseType::normalize($this->stringParam($authParams, 'response_type') ?? 'code');
        } catch (InvalidArgumentException) {
            throw OAuthException::invalidRequest('response_type inválido');
        }

        $scope = $this->scope($authParams);
        $state = $this->stringParam($authParams, 'state');
        $nonce = $this->stringParam($authParams, 'nonce');
        $storage = $this->storage->load();
        $query = [];
        $fragment = [];

        if ($responseType->includesCode()) {
            $code = randomToken(16);
            $storage['auth_codes'][$code] = [
                'client_id' => $clientId,
                'username' => $username,
                'scope' => $scope,
                'redirect_uri' => $redirectUri,
                'nonce' => $nonce,
                'response_type' => $responseType->value,
                'code_challenge' => $this->stringParam($authParams, 'code_challenge'),
                'code_challenge_method' => $this->stringParam($authParams, 'code_challenge_method'),
                'created_at' => time(),
                'expires_at' => time() + $this->oauth->authorizationCodeTtl,
            ];
            $query['code'] = $code;
        }

        if ($responseType->includesAccessToken()) {
            $issued = $this->tokens->issue(
                $clientId,
                $username,
                $scope,
                $this->oauth->accessTokenTtl,
                false,
                [],
                $nonce,
            );
            $fragment['access_token'] = $issued['access_token'];
            $fragment['token_type'] = TokenType::BEARER->value;
            $fragment['expires_in'] = $issued['expires_in'];
            $fragment['scope'] = $scope;
        }

        if ($responseType->includesIdToken()) {
            $fragment['id_token'] = $this->jwt->idToken($username, $clientId, $nonce);
        }

        if ($state !== null) {
            if ($responseType->includesCode()) {
                $query['state'] = $state;
            } else {
                $fragment['state'] = $state;
            }
        }

        $this->storage->save($storage);

        if (!$responseType->includesCode()) {
            return $this->redirectUrl($redirectUri, [], $fragment);
        }

        if ($responseType->includesAccessToken() || $responseType->includesIdToken()) {
            $combined = array_merge($query, $fragment);

            return match ($this->stringParam($authParams, 'response_mode')) {
                'fragment' => $this->redirectUrl($redirectUri, [], $combined),
                'query' => $this->redirectUrl($redirectUri, $combined, []),
                default => $this->redirectUrl($redirectUri, $query, $fragment),
            };
        }

        return $this->redirectUrl($redirectUri, $query, []);
    }

    public function authorizeDevice(string $clientId, string $scope): array
    {
        if ($this->clients->find($clientId) === null) {
            throw OAuthException::invalidClient('Client ID inválido', 400);
        }

        if (!validateScopes(parseScopes($scope), array_keys($this->oauth->scopes))) {
            throw OAuthException::invalidScope('Scope inválido');
        }

        $storage = $this->storage->load();
        $deviceCode = randomToken(16);
        $userCode = userCode();
        $now = time();

        $storage['device_codes'][$deviceCode] = [
            'device_code' => $deviceCode,
            'user_code' => $userCode,
            'client_id' => $clientId,
            'scope' => $scope,
            'status' => 'pending',
            'username' => null,
            'created_at' => $now,
            'expires_at' => $now + $this->oauth->deviceCodeTtl,
            'interval' => $this->oauth->devicePollingInterval,
            'last_poll' => 0,
        ];

        $this->storage->save($storage);
        $verificationUri = $this->app->endpoint('device');

        return [
            'device_code' => $deviceCode,
            'user_code' => $userCode,
            'verification_uri' => $verificationUri,
            'verification_uri_complete' => $verificationUri . '&user_code=' . rawurlencode($userCode),
            'expires_in' => $this->oauth->deviceCodeTtl,
            'interval' => $this->oauth->devicePollingInterval,
        ];
    }

    public function userInfo(string $accessToken): array
    {
        $found = $this->tokens->find($accessToken, TokenType::ACCESS_TOKEN->value);

        if ($found === null || $found['type'] !== TokenType::ACCESS_TOKEN) {
            throw OAuthException::invalidToken();
        }

        $username = (string) ($found['data']['username'] ?? '');
        $user = $this->users->find($username);

        if ($user === null) {
            throw OAuthException::userNotFound();
        }

        $claims = $this->oauth->claimsForScopes(parseScopes((string) ($found['data']['scope'] ?? '')));

        return array_merge(['sub' => $username], filterUserDataByClaims($user, $claims));
    }

    public function introspect(string $token, ?string $typeHint = null): array
    {
        $found = $this->tokens->find($token, $typeHint);

        if ($found === null) {
            return ['active' => false];
        }

        $data = $found['data'];
        $response = [
            'active' => true,
            'scope' => $data['scope'] ?? '',
            'client_id' => $data['client_id'] ?? '',
            'sub' => $data['username'] ?? '',
            'token_type' => $found['type'] === TokenType::REFRESH_TOKEN
                ? TokenType::REFRESH_TOKEN->value
                : TokenType::BEARER->value,
            'exp' => $data['expires_at'] ?? 0,
            'iat' => $data['created_at'] ?? 0,
            'iss' => $this->app->baseUrl,
        ];

        if (($data['username'] ?? null) !== ($data['client_id'] ?? null)) {
            $response['username'] = $data['username'];
        }

        if (isset($data['actor_id'])) {
            $response['act'] = ['sub' => $data['actor_id']];
        }

        if (isset($data['audience'])) {
            $response['aud'] = $data['audience'];
        }

        return $response;
    }

    public function revoke(string $token, ?string $clientId = null, ?string $typeHint = null): bool
    {
        return $this->tokens->revoke($token, $typeHint, $clientId);
    }

    /** @return array{client_id: string, authenticated: bool} */
    private function authenticateJwtAssertion(string $assertion, ?string $clientId): array
    {
        $verified = $this->jwt->verify($assertion);

        if (!$verified['valid']) {
            throw OAuthException::invalidClient('Client assertion inválido: ' . ($verified['error'] ?? 'unknown'));
        }

        $payload = $verified['payload'];

        if (($payload['iss'] ?? null) !== ($payload['sub'] ?? null)) {
            throw OAuthException::invalidClient('iss e sub devem ser idênticos');
        }

        $issuer = $payload['iss'] ?? null;

        if (!is_string($issuer) || $this->clients->find($issuer) === null) {
            throw OAuthException::invalidClient('Issuer do client assertion desconhecido');
        }

        if ($clientId !== null && !hash_equals($clientId, $issuer)) {
            throw OAuthException::invalidClient('client_id não corresponde ao iss');
        }

        return ['client_id' => $issuer, 'authenticated' => true];
    }

    /** @return array{client_id: string, authenticated: bool} */
    private function authenticateSamlAssertion(string $assertion, ?string $clientId): array
    {
        $issuer = $this->saml->issuer($assertion);
        $found = null;

        if ($issuer !== null) {
            foreach ($this->clients->all() as $candidate => $client) {
                $trust = $client['saml_trust'] ?? [];

                if (is_array($trust) && in_array($issuer, $trust['issuers'] ?? [], true)) {
                    $found = (string) $candidate;
                    break;
                }
            }
        }

        if ($found === null) {
            throw OAuthException::invalidClient('Client SAML assertion: issuer não confiável ou assertion inválida');
        }

        $result = $this->saml->validateAssertion(
            $assertion,
            $this->clients->samlTrust($found),
            $this->app->endpoint('token'),
            $found,
        );

        if (!$result['valid']) {
            throw OAuthException::invalidClient('Client SAML assertion inválida: ' . $result['error']);
        }

        if ($clientId !== null && !hash_equals($clientId, $found)) {
            throw OAuthException::invalidClient('client_id não corresponde ao issuer da SAML assertion');
        }

        return ['client_id' => $found, 'authenticated' => true];
    }

    /**
     * @param array<string, mixed> $parameters
     * @param array<string, mixed> $storage
     * @return array<string, mixed>
     */
    private function authorizationCode(string $clientId, array $parameters, array &$storage): array
    {
        $code = $this->stringParam($parameters, 'code')
            ?? throw OAuthException::invalidGrant('Authorization code ausente');
        $authCode = $storage['auth_codes'][$code] ?? null;

        if (!is_array($authCode)) {
            throw OAuthException::invalidGrant('Authorization code inválido');
        }

        if (time() > (int) ($authCode['expires_at'] ?? 0)) {
            unset($storage['auth_codes'][$code]);
            throw OAuthException::invalidGrant('Authorization code expirado');
        }

        if (($authCode['client_id'] ?? null) !== $clientId
            || ($authCode['redirect_uri'] ?? null) !== $this->stringParam($parameters, 'redirect_uri')) {
            throw OAuthException::invalidGrant('Mismatch de client ou redirect_uri');
        }

        $verified = verifyPkce(
            $this->stringParam($parameters, 'code_verifier'),
            $this->nullableString($authCode['code_challenge'] ?? null),
            $this->stringParam($authCode, 'code_challenge_method') ?? $this->oauth->defaultCodeChallengeMethod,
        );

        if (!$verified) {
            throw OAuthException::invalidGrant('Falha na verificação PKCE');
        }

        unset($storage['auth_codes'][$code]);

        return $this->outcome(
            (string) ($authCode['username'] ?? ''),
            (string) ($authCode['scope'] ?? ''),
            nonce: $this->nullableString($authCode['nonce'] ?? null),
        );
    }

    /**
     * @param array<string, mixed> $parameters
     * @param array<string, mixed> $storage
     * @return array<string, mixed>
     */
    private function refreshToken(string $clientId, array $parameters, array &$storage): array
    {
        $refreshToken = $this->stringParam($parameters, 'refresh_token')
            ?? throw OAuthException::invalidGrant('Refresh token ausente');
        $stored = $storage['refresh_tokens'][$refreshToken] ?? null;

        if (!is_array($stored)) {
            throw OAuthException::invalidGrant('Refresh token inválido');
        }

        if (($stored['client_id'] ?? null) !== $clientId) {
            throw OAuthException::invalidGrant('Refresh token não pertence a este cliente');
        }

        if (time() > (int) ($stored['expires_at'] ?? 0)) {
            unset($storage['refresh_tokens'][$refreshToken]);
            throw OAuthException::invalidGrant('Refresh token expirado');
        }

        unset($storage['refresh_tokens'][$refreshToken]);

        return $this->outcome((string) ($stored['username'] ?? ''), (string) ($stored['scope'] ?? ''));
    }

    /** @param array<string, mixed> $parameters @return array<string, mixed> */
    private function password(array $parameters): array
    {
        $username = $this->stringParam($parameters, 'username');
        $password = $this->stringParam($parameters, 'password');

        if ($username === null || $password === null) {
            throw OAuthException::invalidGrant('Username ou password ausente');
        }

        if (!$this->users->verifyCredentials($username, $password)) {
            throw OAuthException::invalidGrant('Credenciais inválidas', 401);
        }

        return $this->outcome($username, $this->scope($parameters));
    }

    /** @param array<string, mixed> $parameters @return array<string, mixed> */
    private function clientCredentials(string $clientId, array $parameters): array
    {
        return $this->outcome($clientId, $this->scope($parameters), withRefreshToken: false);
    }

    /** @param array<string, mixed> $parameters @return array<string, mixed> */
    private function jwtBearer(array $parameters): array
    {
        $assertion = $this->stringParam($parameters, 'assertion')
            ?? throw OAuthException::invalidRequest('assertion ausente');
        $verified = $this->jwt->verify($assertion);

        if (!$verified['valid']) {
            throw OAuthException::invalidGrant('Assertion inválida: ' . ($verified['error'] ?? 'unknown'));
        }

        $payload = $verified['payload'];
        $tokenEndpoint = $this->stringParam($parameters, 'token_endpoint') ?? $this->app->endpoint('token');
        $audience = $payload['aud'] ?? null;
        $audienceMatches = is_string($audience)
            ? hash_equals($tokenEndpoint, $audience)
            : is_array($audience) && in_array($tokenEndpoint, $audience, true);

        if (!$audienceMatches) {
            throw OAuthException::invalidGrant('Audience inválido');
        }

        $subject = $payload['sub'] ?? $payload['iss'] ?? null;

        if (!is_string($subject) || $subject === '') {
            throw OAuthException::invalidGrant('Subject ausente na assertion');
        }

        return $this->outcome($subject, $this->stringParam($payload, 'scope') ?? $this->scope($parameters));
    }

    /** @param array<string, mixed> $parameters @return array<string, mixed> */
    private function samlBearer(string $clientId, array $parameters): array
    {
        $assertion = $this->stringParam($parameters, 'assertion')
            ?? throw OAuthException::invalidRequest('assertion ausente');
        $trust = $this->clients->samlTrust($clientId);

        if ($trust === []) {
            throw OAuthException::invalidGrant('Cliente não configurado para SAML2 Bearer');
        }

        $result = $this->saml->validateAssertion($assertion, $trust, $this->app->endpoint('token'), $clientId);

        if (!$result['valid']) {
            throw OAuthException::invalidGrant('Assertion SAML inválida: ' . $result['error']);
        }

        $subject = $result['subject'] ?? null;

        if (!is_string($subject) || $subject === '') {
            throw OAuthException::invalidGrant('Subject (NameID) ausente na assertion');
        }

        if ($this->users->find($subject) === null) {
            throw OAuthException::invalidGrant('Usuário não encontrado para Subject: ' . $subject);
        }

        return $this->outcome($subject, $this->scope($parameters));
    }

    /**
     * @param array<string, mixed> $parameters
     * @param array<string, mixed> $storage
     * @return array<string, mixed>
     */
    private function deviceCode(string $clientId, array $parameters, array &$storage): array
    {
        $deviceCode = $this->stringParam($parameters, 'device_code')
            ?? throw OAuthException::invalidRequest('device_code ausente');
        $device = $storage['device_codes'][$deviceCode] ?? null;

        if (!is_array($device)) {
            throw OAuthException::invalidGrant('device_code inválido');
        }

        if (($device['client_id'] ?? null) !== $clientId) {
            throw OAuthException::invalidGrant('device_code não pertence a este cliente');
        }

        if (time() > (int) ($device['expires_at'] ?? 0)) {
            unset($storage['device_codes'][$deviceCode]);
            throw OAuthException::expiredToken('device_code expirado');
        }

        $now = time();
        $lastPoll = (int) ($device['last_poll'] ?? 0);
        $interval = max(1, (int) ($device['interval'] ?? $this->oauth->devicePollingInterval));

        if ($lastPoll > 0 && $now - $lastPoll < $interval) {
            $storage['device_codes'][$deviceCode]['last_poll'] = $now;
            throw OAuthException::slowDown('Polling muito rápido');
        }

        $storage['device_codes'][$deviceCode]['last_poll'] = $now;

        if (($device['status'] ?? 'pending') === 'denied') {
            unset($storage['device_codes'][$deviceCode]);
            throw OAuthException::accessDenied('Usuário negou a autorização');
        }

        if (($device['status'] ?? 'pending') !== 'approved') {
            throw OAuthException::authorizationPending('Autorização ainda pendente');
        }

        unset($storage['device_codes'][$deviceCode]);

        return $this->outcome(
            (string) ($device['username'] ?? ''),
            (string) ($device['scope'] ?? ''),
        );
    }

    /** @param array<string, mixed> $parameters @return array<string, mixed> */
    private function tokenExchange(string $clientId, array $parameters): array
    {
        $subjectToken = $this->stringParam($parameters, 'subject_token');
        $subjectTokenType = $this->stringParam($parameters, 'subject_token_type');

        if ($subjectToken === null || $subjectTokenType === null) {
            throw OAuthException::invalidRequest('subject_token e subject_token_type são obrigatórios');
        }

        $supportedTypes = [TokenType::URN_ACCESS_TOKEN, TokenType::URN_REFRESH_TOKEN];
        $subjectType = $this->tokenType($subjectTokenType);

        if ($subjectType === null || !in_array($subjectType, $supportedTypes, true)) {
            throw OAuthException::invalidRequest('subject_token_type não suportado');
        }

        $requestedType = $this->stringParam($parameters, 'requested_token_type');

        if ($requestedType !== null && $this->tokenType($requestedType) !== TokenType::URN_ACCESS_TOKEN) {
            throw OAuthException::invalidRequest('requested_token_type não suportado');
        }

        $subject = $this->tokens->find($subjectToken, $subjectTokenType);

        if ($subject === null) {
            throw OAuthException::invalidGrant('subject_token inválido ou expirado');
        }

        if (($subject['data']['client_id'] ?? null) !== $clientId) {
            throw OAuthException::invalidGrant('subject_token não pertence a este cliente');
        }

        $actorId = $this->resolveActor($clientId, $parameters, $supportedTypes);
        $subjectScope = (string) ($subject['data']['scope'] ?? '');
        $scope = $this->stringParam($parameters, 'scope') ?: $subjectScope;

        if (!isScopeSubset(parseScopes($scope), parseScopes($subjectScope))) {
            throw OAuthException::invalidScope('scope solicitado excede o escopo do subject_token');
        }

        $metadata = [];
        $audience = $this->stringParam($parameters, 'audience') ?? $this->stringParam($parameters, 'resource');

        if ($audience !== null) {
            $allowed = $this->clients->find($clientId)['allowed_audiences'] ?? [];

            if (!is_array($allowed) || !in_array($audience, $allowed, true)) {
                throw OAuthException::invalidTarget('audience não permitida para este cliente');
            }

            $metadata['audience'] = $audience;
        }

        if ($actorId !== null) {
            $metadata['actor_id'] = $actorId;
        }

        return $this->outcome(
            (string) ($subject['data']['username'] ?? ''),
            $scope,
            withRefreshToken: false,
            metadata: $metadata,
            issuedTokenType: TokenType::URN_ACCESS_TOKEN->value,
        );
    }

    /**
     * @param array<string, mixed> $parameters
     * @param list<TokenType> $supportedTypes
     */
    private function resolveActor(string $clientId, array $parameters, array $supportedTypes): ?string
    {
        $actorToken = $this->stringParam($parameters, 'actor_token');

        if ($actorToken === null) {
            return null;
        }

        $actorTokenType = $this->stringParam($parameters, 'actor_token_type');
        $type = $actorTokenType === null ? null : $this->tokenType($actorTokenType);

        if ($type === null || !in_array($type, $supportedTypes, true)) {
            throw OAuthException::invalidRequest('actor_token_type obrigatório e deve ser suportado');
        }

        $actor = $this->tokens->find($actorToken, $actorTokenType);

        if ($actor === null || ($actor['data']['client_id'] ?? null) !== $clientId) {
            throw OAuthException::invalidGrant('actor_token inválido ou não pertence a este cliente');
        }

        return (string) ($actor['data']['username'] ?? '');
    }

    /** @param array<string, mixed> $parameters */
    private function scope(array $parameters): string
    {
        return $this->stringParam($parameters, 'scope') ?? $this->oauth->defaultScope;
    }

    /**
     * @return array{
     *     username: string,
     *     scope: string,
     *     with_refresh_token: bool,
     *     metadata: array<string, mixed>,
     *     nonce: string|null,
     *     issued_token_type: string|null
     * }
     */
    private function outcome(
        string $username,
        string $scope,
        bool $withRefreshToken = true,
        array $metadata = [],
        ?string $nonce = null,
        ?string $issuedTokenType = null,
    ): array {
        return [
            'username' => $username,
            'scope' => $scope,
            'with_refresh_token' => $withRefreshToken,
            'metadata' => $metadata,
            'nonce' => $nonce,
            'issued_token_type' => $issuedTokenType,
        ];
    }

    /** @param array<string, mixed> $source */
    private function stringParam(array $source, string $key): ?string
    {
        $value = $source[$key] ?? null;

        if ($value === null || $value === '') {
            return null;
        }

        if (is_string($value)) {
            return $value;
        }

        if (is_int($value) || is_float($value)) {
            return (string) $value;
        }

        throw OAuthException::invalidRequest(sprintf('Parâmetro %s inválido.', $key));
    }

    private function nullableString(mixed $value): ?string
    {
        return is_string($value) && $value !== '' ? $value : null;
    }

    private function tokenType(string $value): ?TokenType
    {
        try {
            return TokenType::normalize($value);
        } catch (InvalidArgumentException) {
            return null;
        }
    }

    /**
     * @param array<string, string> $query
     * @param array<string, string> $fragment
     */
    private function redirectUrl(string $uri, array $query, array $fragment): string
    {
        $url = $uri;

        if ($query !== []) {
            $url .= (parse_url($uri, PHP_URL_QUERY) === null ? '?' : '&') . http_build_query($query);
        }

        if ($fragment !== []) {
            $url .= '#' . http_build_query($fragment);
        }

        return $url;
    }
}
