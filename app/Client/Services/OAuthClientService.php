<?php

declare(strict_types=1);

namespace App\Client\Services;

use App\Client\Config\ClientConfig;
use App\Client\Http\HttpClient;
use App\Client\Http\HttpResponse;
use App\Client\Session\ClientSession;
use App\Client\ValueObjects\ClientMessage;
use App\Client\ValueObjects\IdTokenValidation;

use function App\Helpers\base64UrlEncode;
use function App\Helpers\randomToken;

final readonly class OAuthClientService
{
    private const DEVICE_GRANT = 'urn:ietf:params:oauth:grant-type:device_code';
    private const JWT_GRANT = 'urn:ietf:params:oauth:grant-type:jwt-bearer';
    private const SAML_GRANT = 'urn:ietf:params:oauth:grant-type:saml2-bearer';

    public function __construct(
        private ClientConfig $config,
        private HttpClient $http,
        private ClientSession $session,
        private IdTokenValidator $idTokens,
    ) {
    }

    /** @param array<string, mixed> $parameters */
    public function beginAuthorizationCode(array $parameters): string
    {
        $state = randomToken(16);
        $nonce = randomToken(16);
        $verifier = base64UrlEncode(random_bytes(32));

        $this->session->set('oauth_state', $state);
        $this->session->set('oauth_nonce', $nonce);
        $this->session->set('oauth_code_verifier', $verifier);
        $this->session->set('oauth_flow', 'code');

        $query = [
            'client_id' => $this->config->clientId,
            'redirect_uri' => $this->config->redirectUri(),
            'response_type' => 'code',
            'scope' => 'openid profile email phone address',
            'state' => $state,
            'code_challenge' => base64UrlEncode(hash('sha256', $verifier, true)),
            'code_challenge_method' => 'S256',
        ];

        if ($this->enabled($parameters, 'use_nonce')) {
            $query['nonce'] = $nonce;
        }

        $query['prompt'] = match (true) {
            $this->enabled($parameters, 'prompt_none') => 'none',
            $this->enabled($parameters, 'ask_consent') => 'consent',
            default => null,
        };

        if ($query['prompt'] === null) {
            unset($query['prompt']);
        }

        return $this->config->authorizeUrl($query);
    }

    /** @param array<string, mixed> $parameters */
    public function beginImplicit(array $parameters): string
    {
        $state = randomToken(16);
        $useNonce = $this->enabled($parameters, 'use_nonce');

        $this->session->forget('oauth_code_verifier');
        $this->session->set('oauth_state', $state);
        $this->session->set('oauth_nonce', $useNonce ? randomToken(16) : null);
        $this->session->set('oauth_flow', 'implicit');

        $query = [
            'client_id' => $this->config->clientId,
            'redirect_uri' => $this->config->redirectUri(),
            'response_type' => $useNonce ? 'id_token token' : 'token',
            'scope' => 'openid profile email',
            'state' => $state,
        ];

        if ($useNonce) {
            $query['nonce'] = $this->session->string('oauth_nonce');
        }

        return $this->config->authorizeUrl($query);
    }

    /** @return array{state: string, nonce: string, verifier: string, challenge: string} */
    public function prepareHybrid(): array
    {
        $state = randomToken(16);
        $nonce = randomToken(16);
        $verifier = base64UrlEncode(random_bytes(32));

        $this->session->set('oauth_state', $state);
        $this->session->set('oauth_nonce', $nonce);
        $this->session->set('oauth_code_verifier', $verifier);
        $this->session->set('oauth_flow', 'hybrid');

        return [
            'state' => $state,
            'nonce' => $nonce,
            'verifier' => $verifier,
            'challenge' => base64UrlEncode(hash('sha256', $verifier, true)),
        ];
    }

    public function storeVerifier(string $verifier): void
    {
        $this->session->set('oauth_code_verifier', $verifier);
    }

    /** @param array<string, mixed> $query */
    public function completeAuthorizationCode(array $query): bool
    {
        $state = $this->text($query, 'state');
        $expectedState = $this->session->string('oauth_state');
        $code = $this->text($query, 'code');

        if ($code === null || $state === null || $expectedState === null || !hash_equals($expectedState, $state)) {
            $this->session->flash(ClientMessage::error('State mismatch - possível ataque CSRF! Fluxo abortado.'));
            $this->clearAuthorization();

            return false;
        }

        $parameters = [
            'client_id' => $this->config->clientId,
            'client_secret' => $this->config->clientSecret,
            'grant_type' => 'authorization_code',
            'code' => $code,
            'redirect_uri' => $this->config->redirectUri(),
        ];

        $verifier = $this->session->string('oauth_code_verifier');

        if ($verifier !== null) {
            $parameters['code_verifier'] = $verifier;
        }

        $response = $this->http->post($this->config->endpoint('token'), $parameters);

        if (!$this->hasAccessToken($response)) {
            $this->session->flash(ClientMessage::error('Erro ao obter token: ' . $response->errorDescription()));
            $this->clearAuthorization();

            return false;
        }

        $flow = $this->session->string('oauth_flow') ?? 'code';
        $this->storeTokenResponse($response->data ?? [], $flow, $this->session->string('oauth_nonce'));
        $this->clearAuthorization();

        return true;
    }

    /** @param array<string, mixed> $post */
    public function completeImplicit(array $post): bool
    {
        $state = $this->text($post, 'state');
        $expectedState = $this->session->string('oauth_state');
        $accessToken = $this->text($post, 'access_token');
        $idToken = $this->text($post, 'id_token');

        if ($accessToken === null && $idToken === null) {
            $this->session->flash(ClientMessage::error('Nenhum token recebido no callback implícito.'));

            return false;
        }

        if ($state === null || $expectedState === null || !hash_equals($expectedState, $state)) {
            $this->session->flash(ClientMessage::error('State mismatch - possível ataque CSRF! Fluxo implicit abortado.'));
            $this->clearAuthorization();

            return false;
        }

        $data = [
            'access_token' => $accessToken ?? '',
            'token_type' => $this->text($post, 'token_type') ?? 'Bearer',
            'expires_in' => (int) ($post['expires_in'] ?? 3600),
            'scope' => $this->text($post, 'scope') ?? '',
        ];

        if ($idToken !== null) {
            $data['id_token'] = $idToken;
        }

        $this->storeTokenResponse($data, 'implicit', $this->session->string('oauth_nonce'));
        $this->clearAuthorization();

        return true;
    }

    public function beginSimpleAuthorization(): string
    {
        $state = randomToken(16);
        $this->session->set('simple_state', $state);

        return $this->config->authorizeUrl([
            'client_id' => $this->config->clientId,
            'redirect_uri' => $this->config->simpleRedirectUri(),
            'response_type' => 'code',
            'scope' => 'openid profile email',
            'state' => $state,
        ]);
    }

    /** @param array<string, mixed> $query */
    public function completeSimpleAuthorization(array $query): bool
    {
        $state = $this->text($query, 'state');
        $expectedState = $this->session->string('simple_state');
        $code = $this->text($query, 'code');

        if ($code === null || $state === null || $expectedState === null || !hash_equals($expectedState, $state)) {
            $this->session->flash(ClientMessage::error('State mismatch - possível ataque CSRF! Fluxo abortado.'));
            $this->session->forget('simple_state');

            return false;
        }

        $response = $this->http->post($this->config->endpoint('token'), [
            'client_id' => $this->config->clientId,
            'client_secret' => $this->config->clientSecret,
            'grant_type' => 'authorization_code',
            'code' => $code,
            'redirect_uri' => $this->config->simpleRedirectUri(),
        ]);

        if (!$this->hasAccessToken($response)) {
            $this->session->flash(ClientMessage::error('Erro ao obter token: ' . $response->errorDescription()));
            $this->session->forget('simple_state');

            return false;
        }

        $this->storeTokenResponse($response->data ?? [], 'code', null);
        $this->session->forget('simple_state');

        return true;
    }

    public function requestPassword(string $username, string $password): void
    {
        $response = $this->http->post($this->config->endpoint('token'), [
            'grant_type' => 'password',
            'username' => $username,
            'password' => $password,
            'scope' => 'openid profile email',
            'client_id' => $this->config->clientId,
            'client_secret' => $this->config->clientSecret,
        ]);

        if (!$this->hasAccessToken($response)) {
            $this->session->flash(ClientMessage::error(
                'Erro: ' . ($response->errorDescription() === 'desconhecido' ? 'Falha na autenticação' : $response->errorDescription()),
            ));

            return;
        }

        $this->storeTokenResponse($response->data ?? [], 'password', null);
    }

    public function requestClientCredentials(): void
    {
        $response = $this->http->post($this->config->endpoint('token'), [
            'grant_type' => 'client_credentials',
            'scope' => 'openid',
            'client_id' => $this->config->clientId,
            'client_secret' => $this->config->clientSecret,
        ]);

        if (!$this->hasAccessToken($response)) {
            $this->session->flash(ClientMessage::error('Erro: ' . $response->errorDescription()));

            return;
        }

        $this->storeTokenResponse($response->data ?? [], 'client_credentials', null);
    }

    public function refreshToken(): void
    {
        $refreshToken = $this->text($this->session->array('token_data'), 'refresh_token');

        if ($refreshToken === null) {
            $this->session->flash(ClientMessage::error('Nenhum refresh token disponível'));

            return;
        }

        $response = $this->http->post($this->config->endpoint('token'), [
            'grant_type' => 'refresh_token',
            'refresh_token' => $refreshToken,
            'client_id' => $this->config->clientId,
            'client_secret' => $this->config->clientSecret,
        ]);

        if (!$this->hasAccessToken($response)) {
            $this->session->flash(ClientMessage::error('Erro ao renovar: ' . $response->errorDescription()));

            return;
        }

        $this->session->set('token_data', $response->data);
        $this->session->set('access_token', $this->text($response->data ?? [], 'access_token'));
        $this->session->flash(ClientMessage::success('Token renovado com sucesso!'));
    }

    public function revokeToken(): void
    {
        $tokenData = $this->session->array('token_data');
        $refreshToken = $this->text($tokenData, 'refresh_token');
        $token = $refreshToken ?? $this->session->string('access_token');

        if ($token === null) {
            $this->session->flash(ClientMessage::error('Nenhum token para revogar'));

            return;
        }

        $response = $this->http->post($this->config->endpoint('revoke'), [
            'client_id' => $this->config->clientId,
            'client_secret' => $this->config->clientSecret,
            'token' => $token,
            'token_type_hint' => $refreshToken !== null ? 'refresh_token' : 'access_token',
        ]);

        if (!$response->isSuccessful()) {
            $this->session->flash(ClientMessage::error('Erro ao revogar: ' . $response->errorDescription()));

            return;
        }

        $this->forgetTokens();
        $this->session->flash(ClientMessage::success('Token revogado com sucesso!'));
    }

    /** @param array<string, mixed> $parameters */
    public function requestJwtBearer(array $parameters): HttpResponse
    {
        $now = time();
        $lifetime = (int) ($parameters['jwt_exp_seconds'] ?? 300);
        $lifetime = max(60, min(3600, $lifetime));
        $header = base64UrlEncode((string) json_encode(
            ['alg' => 'HS256', 'typ' => 'JWT'],
            JSON_THROW_ON_ERROR,
        ));
        $payload = base64UrlEncode((string) json_encode([
            'iss' => $this->text($parameters, 'jwt_iss') ?? $this->config->clientId,
            'sub' => $this->text($parameters, 'jwt_sub') ?? '',
            'aud' => $this->text($parameters, 'jwt_aud') ?? $this->config->endpoint('token'),
            'exp' => $now + $lifetime,
            'iat' => $now,
            'jti' => 'jwt_' . bin2hex(random_bytes(8)),
            'scope' => $this->text($parameters, 'jwt_scope') ?? '',
        ], JSON_THROW_ON_ERROR));
        $signature = base64UrlEncode(hash_hmac('sha256', $header . '.' . $payload, $this->config->clientSecret, true));

        return $this->http->post($this->config->endpoint('token'), [
            'grant_type' => self::JWT_GRANT,
            'assertion' => $header . '.' . $payload . '.' . $signature,
            'client_id' => $this->config->clientId,
        ]);
    }

    /** @param array<string, mixed> $parameters */
    public function requestTokenExchange(array $parameters): HttpResponse
    {
        $data = [
            'grant_type' => 'urn:ietf:params:oauth:grant-type:token-exchange',
            'client_id' => $this->config->clientId,
            'client_secret' => $this->config->clientSecret,
            'subject_token' => $this->text($parameters, 'subject_token') ?? '',
            'subject_token_type' => $this->text($parameters, 'subject_token_type')
                ?? 'urn:ietf:params:oauth:token-type:access_token',
        ];

        foreach (['scope', 'audience', 'actor_token', 'actor_token_type'] as $field) {
            $value = $this->text($parameters, $field);

            if ($value !== null) {
                $data[$field] = $value;
            }
        }

        return $this->http->post($this->config->endpoint('token'), $data);
    }

    /** @param array<string, mixed> $parameters */
    public function requestSaml(array $parameters): HttpResponse
    {
        $clientId = $this->text($parameters, 'client_id') ?? 'cliente_saml';
        $assertion = $this->text($parameters, 'assertion') ?? '';
        $data = ['client_id' => $clientId];

        if (($parameters['saml_mode'] ?? 'grant') === 'client_auth') {
            $data['client_assertion_type'] = 'urn:ietf:params:oauth:client-assertion-type:saml2-bearer';
            $data['client_assertion'] = $assertion;
            $data['grant_type'] = $this->text($parameters, 'grant_type') ?? 'client_credentials';
        } else {
            $data['grant_type'] = self::SAML_GRANT;
            $data['assertion'] = $assertion;
            $data['scope'] = $this->text($parameters, 'scope') ?? 'openid profile';
        }

        $response = $this->http->post($this->config->endpoint('token'), $data);

        if ($this->hasAccessToken($response)) {
            $this->storeTokenResponse($response->data ?? [], 'saml', null);
        }

        return $response;
    }

    /** @param array<string, mixed> $parameters */
    public function startDevice(array $parameters): HttpResponse
    {
        return $this->http->get($this->config->endpoint('device_code'), [
            'client_id' => $this->config->clientId,
            'scope' => $this->text($parameters, 'scope') ?? 'openid profile email',
        ]);
    }

    public function pollDevice(string $deviceCode): HttpResponse
    {
        $response = $this->http->post($this->config->endpoint('token'), [
            'client_id' => $this->config->clientId,
            'client_secret' => $this->config->clientSecret,
            'grant_type' => self::DEVICE_GRANT,
            'device_code' => $deviceCode,
        ]);

        if ($this->hasAccessToken($response)) {
            $this->storeTokenResponse($response->data ?? [], 'device', null);
        }

        return $response;
    }

    public function logout(): void
    {
        $this->session->destroy();
    }

    /** @param array<string, mixed> $data */
    private function storeTokenResponse(array $data, string $flow, ?string $nonce): void
    {
        $accessToken = $this->text($data, 'access_token');

        if ($accessToken === null) {
            return;
        }

        $this->session->set('access_token', $accessToken);
        $this->session->set('token_data', $data);
        $this->session->set('flow_used', $flow);
        $this->session->forget('id_token_claims', 'id_token_error');

        $idToken = $this->text($data, 'id_token');

        if ($idToken !== null) {
            $validation = $this->idTokens->validate($idToken, $nonce);
            $this->applyIdTokenValidation($validation);
        }

        $userInfo = $this->http->get($this->config->endpoint('userinfo'), null, [
            'Authorization: Bearer ' . $accessToken,
        ]);

        if ($userInfo->isSuccessful() && is_array($userInfo->data)) {
            $this->session->set('user_data', $userInfo->data);
        }
    }

    private function applyIdTokenValidation(IdTokenValidation $validation): void
    {
        if ($validation->valid) {
            $this->session->set('id_token_claims', $validation->claims);

            return;
        }

        $this->session->set('id_token_error', $validation->error);
    }

    private function hasAccessToken(HttpResponse $response): bool
    {
        return $response->isSuccessful()
            && is_array($response->data)
            && $this->text($response->data, 'access_token') !== null;
    }

    private function clearAuthorization(): void
    {
        $this->session->forget('oauth_state', 'oauth_nonce', 'oauth_code_verifier', 'oauth_flow');
    }

    private function forgetTokens(): void
    {
        $this->session->forget(
            'access_token',
            'token_data',
            'flow_used',
            'user_data',
            'id_token_claims',
            'id_token_error',
        );
    }

    /** @param array<string, mixed> $parameters */
    private function enabled(array $parameters, string $key): bool
    {
        return filter_var($parameters[$key] ?? false, FILTER_VALIDATE_BOOLEAN);
    }

    /** @param array<string, mixed> $data */
    private function text(array $data, string $key): ?string
    {
        $value = $data[$key] ?? null;

        return is_string($value) && $value !== '' ? $value : null;
    }
}
