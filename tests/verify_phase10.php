<?php

declare(strict_types=1);

use App\Config\App;
use App\Config\Clients;
use App\Config\OAuth;
use App\Contracts\JwtServiceInterface;
use App\Contracts\StorageInterface;
use App\Core\Application;
use App\Core\Container;
use App\Core\Request;
use App\Enums\GrantType;
use App\Services\Saml\SamlService;
use App\Services\Storage\StorageService;
use App\Services\Totp\TotpService;
use Tests\Support\AppFactory;
use Tests\Support\Reporter;

use function App\Helpers\base64UrlEncode;

require_once __DIR__ . '/Support/AppFactory.php';
require_once __DIR__ . '/Support/Reporter.php';

set_error_handler(static function (int $severity, string $message, string $file, int $line): bool {
    if (in_array($severity, [E_DEPRECATED, E_USER_DEPRECATED, E_WARNING, E_USER_WARNING], true)) {
        throw new ErrorException($message, 0, $severity, $file, $line);
    }

    return false;
});

/** @param array<string, mixed> $query @param array<string, mixed> $body @param array<string, mixed> $server @return array{status: int, headers: array<string, string>, data: array<string, mixed>|null, body: string} */
function dispatch(Container $container, string $method, string $path, array $query = [], array $body = [], array $server = []): array
{
    $request = new Request($method, $path, $query, $body, [], [], $server);
    $response = $container->get(Application::class)->handle($request);
    $decoded = json_decode($response->body(), true);

    return [
        'status' => $response->status(),
        'headers' => $response->headers(),
        'data' => is_array($decoded) ? $decoded : null,
        'body' => $response->body(),
    ];
}

/** @param array{headers: array<string, string>} $response @return array{query: array<string, mixed>, fragment: array<string, mixed>} */
function redirectParts(array $response): array
{
    $location = $response['headers']['Location'] ?? '';
    $query = [];
    $fragment = [];
    parse_str((string) (parse_url($location, PHP_URL_QUERY) ?? ''), $query);
    parse_str((string) (parse_url($location, PHP_URL_FRAGMENT) ?? ''), $fragment);

    return ['query' => $query, 'fragment' => $fragment];
}

/** @param array<string, mixed> $parameters @return array<string, mixed> */
function tokenRequest(Container $container, array $parameters): array
{
    return dispatch($container, 'POST', '/token', [], $parameters);
}

/** @param array<string, mixed> $extra @return array<string, mixed> */
function grantToken(
    Container $container,
    string $grantType,
    array $extra = [],
    string $clientId = 'cliente_teste',
    ?string $secret = 'senha_secreta_123',
): array {
    $parameters = [
        'grant_type' => $grantType,
        'client_id' => $clientId,
    ];

    if ($secret !== null) {
        $parameters['client_secret'] = $secret;
    }

    return tokenRequest($container, [...$parameters, ...$extra]);
}

/** @param array<string, mixed> $auth @return array<string, mixed> */
function authorizeCode(Container $container, array $auth, string $username = 'usuario2', string $password = 'senha456'): array
{
    $login = dispatch($container, 'POST', '/authorize', [], [...$auth, 'stage' => 'login', 'username' => $username, 'password' => $password]);
    Reporter::ok($login['status'] === 200 && str_contains($login['body'], 'Confirmar autorização'), 'login interativo gera tela de consentimento');

    $consent = dispatch($container, 'POST', '/authorize', [], [...$auth, 'stage' => 'consent', 'username' => $username, 'consent' => '1']);
    Reporter::ok($consent['status'] === 302, 'consentimento redireciona com authorization code');

    $redirect = redirectParts($consent);
    Reporter::ok(isset($redirect['query']['code']), 'authorization code presente no redirect');

    return $redirect;
}

function signedSamlAssertion(string $privateKeyPem, string $appConfig, string $clientId, string $username): string
{
    $namespace = 'urn:oasis:names:tc:SAML:2.0:assertion';
    $dsNamespace = 'http://www.w3.org/2000/09/xmldsig#';
    $document = new DOMDocument('1.0', 'UTF-8');
    $document->formatOutput = false;

    $assertion = $document->createElementNS($namespace, 'saml:Assertion');
    $assertion->setAttribute('ID', '_' . bin2hex(random_bytes(8)));
    $assertion->setAttribute('Version', '2.0');
    $assertion->setAttribute('IssueInstant', gmdate('Y-m-d\TH:i:s\Z'));
    $document->appendChild($assertion);

    $issuer = $document->createElementNS($namespace, 'saml:Issuer', 'test-saml-issuer');
    $assertion->appendChild($issuer);

    $subject = $document->createElementNS($namespace, 'saml:Subject');
    $assertion->appendChild($subject);

    $nameId = $document->createElementNS($namespace, 'saml:NameID', $username);
    $subject->appendChild($nameId);

    $confirmation = $document->createElementNS($namespace, 'saml:SubjectConfirmation');
    $confirmation->setAttribute('Method', 'urn:oasis:names:tc:SAML:2.0:cm:bearer');
    $subject->appendChild($confirmation);

    $confirmationData = $document->createElementNS($namespace, 'saml:SubjectConfirmationData');
    $confirmationData->setAttribute('Recipient', $appConfig);
    $confirmationData->setAttribute('NotOnOrAfter', gmdate('Y-m-d\TH:i:s\Z', time() + 300));
    $confirmation->appendChild($confirmationData);

    $conditions = $document->createElementNS($namespace, 'saml:Conditions');
    $conditions->setAttribute('NotBefore', gmdate('Y-m-d\TH:i:s\Z', time() - 60));
    $conditions->setAttribute('NotOnOrAfter', gmdate('Y-m-d\TH:i:s\Z', time() + 300));
    $assertion->appendChild($conditions);

    $audienceRestriction = $document->createElementNS($namespace, 'saml:AudienceRestriction');
    $conditions->appendChild($audienceRestriction);

    foreach (['http://localhost:8000/oauth2_complete.php', $clientId] as $audienceValue) {
        $audience = $document->createElementNS($namespace, 'saml:Audience', $audienceValue);
        $audienceRestriction->appendChild($audience);
    }

    $digest = base64_encode(hash('sha256', $document->C14N(), true));
    $signature = $document->createElementNS($dsNamespace, 'ds:Signature');
    $signedInfo = $document->createElementNS($dsNamespace, 'ds:SignedInfo');
    $canonicalization = $document->createElementNS($dsNamespace, 'ds:CanonicalizationMethod');
    $canonicalization->setAttribute('Algorithm', 'http://www.w3.org/TR/2001/REC-xml-c14n-20010315');
    $signatureMethod = $document->createElementNS($dsNamespace, 'ds:SignatureMethod');
    $signatureMethod->setAttribute('Algorithm', 'http://www.w3.org/2001/04/xmldsig-more#rsa-sha256');
    $reference = $document->createElementNS($dsNamespace, 'ds:Reference');
    $reference->setAttribute('URI', '');
    $transforms = $document->createElementNS($dsNamespace, 'ds:Transforms');
    $transform = $document->createElementNS($dsNamespace, 'ds:Transform');
    $transform->setAttribute('Algorithm', 'http://www.w3.org/2000/09/xmldsig#enveloped-signature');
    $digestMethod = $document->createElementNS($dsNamespace, 'ds:DigestMethod');
    $digestMethod->setAttribute('Algorithm', 'http://www.w3.org/2001/04/xmlenc#sha256');
    $digestValue = $document->createElementNS($dsNamespace, 'ds:DigestValue', $digest);
    $signatureValue = $document->createElementNS($dsNamespace, 'ds:SignatureValue');

    $transforms->appendChild($transform);
    $reference->appendChild($transforms);
    $reference->appendChild($digestMethod);
    $reference->appendChild($digestValue);
    $signedInfo->appendChild($canonicalization);
    $signedInfo->appendChild($signatureMethod);
    $signedInfo->appendChild($reference);
    $signature->appendChild($signedInfo);
    $signature->appendChild($signatureValue);
    $assertion->appendChild($signature);

    $privateKey = openssl_pkey_get_private($privateKeyPem);

    if ($privateKey === false || !openssl_sign($signedInfo->C14N(), $signatureBytes, $privateKey, OPENSSL_ALGO_SHA256)) {
        throw new RuntimeException('Não foi possível assinar a assertion SAML de teste.');
    }

    $signatureValue->textContent = base64_encode($signatureBytes);

    return (string) $document->saveXML();
}

$storagePath = sys_get_temp_dir() . '/oauth_phase10_' . bin2hex(random_bytes(6)) . '.json';
$appConfig = new App($storagePath);
$oauthConfig = new OAuth();
$container = AppFactory::create($storagePath, $appConfig, $oauthConfig);

echo 'Fase 10 - Testes e Ajustes' . PHP_EOL;

try {
    echo PHP_EOL . 'Endpoints de descoberta e debug' . PHP_EOL;

    $wellKnown = dispatch($container, 'GET', '/.well-known/openid-configuration');
    Reporter::ok($wellKnown['status'] === 200, 'discovery responde 200');
    Reporter::ok($wellKnown['data']['issuer'] === $appConfig->baseUrl, 'issuer do discovery correto');
    Reporter::ok(
        in_array(GrantType::SAML2_BEARER->value, $wellKnown['data']['grant_types_supported'] ?? [], true),
        'discovery publica SAML2 Bearer',
    );

    $debug = dispatch($container, 'GET', '/debug');
    Reporter::ok($debug['status'] === 200, 'debug responde 200');

    echo PHP_EOL . 'Authorization Code + PKCE + OIDC' . PHP_EOL;

    $verifier = base64UrlEncode(random_bytes(32));
    $challenge = base64UrlEncode(hash('sha256', $verifier, true));
    $state = bin2hex(random_bytes(8));
    $nonce = bin2hex(random_bytes(8));
    $auth = [
        'client_id' => 'cliente_teste',
        'redirect_uri' => 'http://localhost:8001/oauth2_client.php',
        'response_type' => 'code',
        'scope' => 'openid profile email',
        'state' => $state,
        'nonce' => $nonce,
        'code_challenge' => $challenge,
        'code_challenge_method' => 'S256',
    ];

    $codeFlow = authorizeCode($container, $auth);
    Reporter::ok(($codeFlow['query']['state'] ?? null) === $state, 'state preservado no callback');

    $codeToken = grantToken($container, GrantType::AUTHORIZATION_CODE->value, [
        'code' => $codeFlow['query']['code'],
        'redirect_uri' => $auth['redirect_uri'],
        'code_verifier' => $verifier,
    ]);
    Reporter::ok($codeToken['status'] === 200 && isset($codeToken['data']['access_token']), 'troca de code por token com PKCE');
    Reporter::ok(isset($codeToken['data']['id_token']), 'id_token emitido quando nonce é informado');

    $accessToken = (string) $codeToken['data']['access_token'];
    $userInfo = dispatch($container, 'GET', '/userinfo', [], [], ['HTTP_AUTHORIZATION' => 'Bearer ' . $accessToken]);
    Reporter::ok($userInfo['status'] === 200 && ($userInfo['data']['sub'] ?? null) === 'usuario2', 'userinfo retorna o usuário autenticado');

    $introspection = dispatch($container, 'POST', '/introspect', [], [
        'client_id' => 'cliente_teste',
        'client_secret' => 'senha_secreta_123',
        'token' => $accessToken,
    ]);
    Reporter::ok(($introspection['data']['active'] ?? false) === true, 'introspection identifica token ativo');

    $refreshToken = (string) ($codeToken['data']['refresh_token'] ?? '');
    $refreshed = grantToken($container, GrantType::REFRESH_TOKEN->value, ['refresh_token' => $refreshToken]);
    Reporter::ok($refreshed['status'] === 200 && isset($refreshed['data']['access_token']), 'refresh token renova acesso');
    Reporter::ok(($refreshed['data']['access_token'] ?? '') !== $accessToken, 'refresh gera novo access token');

    $oldRefreshIntrospection = dispatch($container, 'POST', '/introspect', [], [
        'client_id' => 'cliente_teste',
        'client_secret' => 'senha_secreta_123',
        'token' => $refreshToken,
        'token_type_hint' => 'refresh_token',
    ]);
    Reporter::ok(($oldRefreshIntrospection['data']['active'] ?? true) === false, 'refresh token antigo é invalidado');

    $newAccessToken = (string) $refreshed['data']['access_token'];
    $revoked = dispatch($container, 'POST', '/revoke', [], [
        'client_id' => 'cliente_teste',
        'client_secret' => 'senha_secreta_123',
        'token' => $newAccessToken,
        'token_type_hint' => 'access_token',
    ]);
    Reporter::ok($revoked['status'] === 204, 'revogação responde 204');

    $revokedIntrospection = dispatch($container, 'POST', '/introspect', [], [
        'client_id' => 'cliente_teste',
        'client_secret' => 'senha_secreta_123',
        'token' => $newAccessToken,
    ]);
    Reporter::ok(($revokedIntrospection['data']['active'] ?? true) === false, 'token revogado fica inativo');

    echo PHP_EOL . 'Implicit e Hybrid' . PHP_EOL;

    $implicitAuth = [
        'client_id' => 'cliente_teste',
        'redirect_uri' => 'http://localhost:8001/oauth2_client.php',
        'response_type' => 'id_token token',
        'scope' => 'openid profile email',
        'state' => bin2hex(random_bytes(8)),
        'nonce' => bin2hex(random_bytes(8)),
    ];
    $implicit = dispatch($container, 'POST', '/authorize', [], [...$implicitAuth, 'stage' => 'consent', 'username' => 'usuario2', 'consent' => '1']);
    $implicitParts = redirectParts($implicit);
    Reporter::ok($implicit['status'] === 302 && isset($implicitParts['fragment']['access_token'], $implicitParts['fragment']['id_token']), 'implicit retorna token e id_token no fragment');

    $hybridVerifier = base64UrlEncode(random_bytes(32));
    $hybridAuth = [
        'client_id' => 'cliente_teste',
        'redirect_uri' => 'http://localhost:8001/oauth2_client.php',
        'response_type' => 'code id_token token',
        'scope' => 'openid profile',
        'state' => bin2hex(random_bytes(8)),
        'nonce' => bin2hex(random_bytes(8)),
        'code_challenge' => base64UrlEncode(hash('sha256', $hybridVerifier, true)),
        'code_challenge_method' => 'S256',
    ];
    $hybrid = dispatch($container, 'POST', '/authorize', [], [...$hybridAuth, 'stage' => 'consent', 'username' => 'usuario2', 'consent' => '1']);
    $hybridParts = redirectParts($hybrid);
    Reporter::ok(isset($hybridParts['query']['code']), 'hybrid retorna code na query');
    Reporter::ok(isset($hybridParts['fragment']['access_token'], $hybridParts['fragment']['id_token']), 'hybrid retorna tokens no fragment');

    $hybridToken = grantToken($container, GrantType::AUTHORIZATION_CODE->value, [
        'code' => $hybridParts['query']['code'],
        'redirect_uri' => $hybridAuth['redirect_uri'],
        'code_verifier' => $hybridVerifier,
    ]);
    Reporter::ok($hybridToken['status'] === 200, 'code híbrido é trocado por token');

    echo PHP_EOL . 'MFA / TOTP' . PHP_EOL;

    $totp = new TotpService();
    $totpSecret = $totp->generateSecret();
    $storage = $container->get(StorageInterface::class);
    $storageData = $storage->load();
    $storageData['totp_secrets']['usuario1'] = $totpSecret;
    $storage->save($storageData);

    $mfaAuth = [
        'client_id' => 'cliente_teste',
        'redirect_uri' => 'http://localhost:8001/oauth2_client.php',
        'response_type' => 'code',
        'scope' => 'openid profile',
        'state' => bin2hex(random_bytes(8)),
    ];
    $mfaLogin = dispatch($container, 'POST', '/authorize', [], [...$mfaAuth, 'stage' => 'login', 'username' => 'usuario1', 'password' => 'senha123']);
    Reporter::ok($mfaLogin['status'] === 200 && str_contains($mfaLogin['body'], 'Verificação em duas etapas'), 'login com MFA exige segundo fator');

    $mfaTotp = dispatch($container, 'POST', '/authorize', [], [
        ...$mfaAuth,
        'stage' => 'totp',
        'username' => 'usuario1',
        'code' => $totp->generate($totpSecret),
    ]);
    Reporter::ok($mfaTotp['status'] === 200 && str_contains($mfaTotp['body'], 'Confirmar autorização'), 'código TOTP válido libera consentimento');

    $mfaConsent = dispatch($container, 'POST', '/authorize', [], [...$mfaAuth, 'stage' => 'consent', 'username' => 'usuario1', 'consent' => '1']);
    $mfaParts = redirectParts($mfaConsent);
    Reporter::ok(isset($mfaParts['query']['code']), 'fluxo MFA emite authorization code');

    $mfaToken = grantToken($container, GrantType::AUTHORIZATION_CODE->value, [
        'code' => $mfaParts['query']['code'],
        'redirect_uri' => $mfaAuth['redirect_uri'],
    ]);
    Reporter::ok($mfaToken['status'] === 200, 'code pós-MFA é trocado por token');

    echo PHP_EOL . 'Grants restantes' . PHP_EOL;

    $passwordToken = grantToken($container, GrantType::PASSWORD->value, [
        'username' => 'usuario2',
        'password' => 'senha456',
        'scope' => 'openid profile email',
    ]);
    Reporter::ok($passwordToken['status'] === 200, 'password grant autentica usuário de teste');

    $clientToken = grantToken($container, GrantType::CLIENT_CREDENTIALS->value, [], 'cliente_teste');
    Reporter::ok($clientToken['status'] === 200 && !isset($clientToken['data']['refresh_token']), 'client credentials não emite refresh token');

    /** @var JwtServiceInterface $jwt */
    $jwt = $container->get(JwtServiceInterface::class);
    $assertion = $jwt->sign([
        'iss' => 'cliente_teste',
        'sub' => 'usuario2',
        'aud' => $appConfig->endpoint('token'),
        'exp' => time() + 300,
        'iat' => time(),
        'jti' => 'jwt_' . bin2hex(random_bytes(8)),
        'scope' => 'openid email',
    ], 'cliente_teste');
    $jwtToken = grantToken($container, GrantType::JWT_BEARER->value, ['assertion' => $assertion]);
    Reporter::ok($jwtToken['status'] === 200, 'JWT Bearer assertion é aceita');

    $device = dispatch($container, 'GET', '/device', ['client_id' => 'cliente_teste', 'scope' => 'openid profile']);
    Reporter::ok($device['status'] === 200 && isset($device['data']['device_code'], $device['data']['user_code']), 'device authorization emite códigos');

    $deviceApproval = dispatch($container, 'POST', '/device', [], [
        'user_code' => $device['data']['user_code'],
        'username' => 'usuario2',
        'password' => 'senha456',
        'consent' => '1',
    ]);
    Reporter::ok(($deviceApproval['data']['status'] ?? null) === 'approved', 'device code é aprovado pelo usuário');

    $deviceToken = grantToken($container, GrantType::DEVICE_CODE->value, [
        'device_code' => $device['data']['device_code'],
    ]);
    Reporter::ok($deviceToken['status'] === 200, 'device polling retorna token após aprovação');

    $exchange = grantToken($container, GrantType::TOKEN_EXCHANGE->value, [
        'subject_token' => $passwordToken['data']['access_token'],
        'subject_token_type' => 'urn:ietf:params:oauth:token-type:access_token',
        'scope' => 'openid profile',
        'audience' => 'api://gateway',
    ]);
    Reporter::ok($exchange['status'] === 200 && isset($exchange['data']['access_token']), 'token exchange gera novo token');
    Reporter::ok(isset($exchange['data']['issued_token_type']), 'token exchange informa issued_token_type');

    echo PHP_EOL . 'SAML 2.0 Bearer' . PHP_EOL;

    $publicKeyPem = file_get_contents(__DIR__ . '/Fixtures/saml_test_public.pem');
    $privateKeyPem = file_get_contents(__DIR__ . '/Fixtures/saml_test_private.pem');
    Reporter::ok(is_string($publicKeyPem) && $publicKeyPem !== '', 'chave pública de teste SAML carregada');
    Reporter::ok(is_string($privateKeyPem) && $privateKeyPem !== '', 'chave privada de teste SAML carregada');
    $samlAssertion = signedSamlAssertion($privateKeyPem, $appConfig->endpoint('token'), 'cliente_saml', 'usuario2');
    $samlTrust = [
        'issuers' => ['test-saml-issuer'],
        'audience' => ['cliente_saml', 'http://localhost:8000/oauth2_complete.php'],
        'keys' => ['public_key_pem' => $publicKeyPem],
        'clock_skew' => 60,
    ];

    $samlValidation = (new SamlService())->validateAssertion(
        $samlAssertion,
        $samlTrust,
        $appConfig->endpoint('token'),
        'cliente_saml',
    );
    Reporter::ok($samlValidation['valid'] === true, 'assertion SAML assinada é validada');

    $clientItems = Clients::DEFAULTS;
    $clientItems['cliente_saml']['saml_trust'] = $samlTrust;
    $samlContainer = AppFactory::create(
        sys_get_temp_dir() . '/oauth_phase10_saml_' . bin2hex(random_bytes(6)) . '.json',
        $appConfig,
        $oauthConfig,
        new Clients($clientItems),
    );
    $samlToken = tokenRequest($samlContainer, [
        'grant_type' => GrantType::SAML2_BEARER->value,
        'client_id' => 'cliente_saml',
        'assertion' => $samlAssertion,
        'scope' => 'openid profile',
    ]);
    Reporter::ok($samlToken['status'] === 200 && isset($samlToken['data']['access_token']), 'SAML2 Bearer emite token');

    echo PHP_EOL . 'Storage' . PHP_EOL;

    Reporter::ok(str_ends_with(App::storagePath(), '/storage/oauth2_storage.json'), 'storage padrão fica em storage/');
    Reporter::ok((new StorageService($storagePath))->load() !== [], 'storage persiste os dados gerados nos testes');

    echo PHP_EOL . 'Total: ' . Reporter::$checks . ' verificações concluídas.' . PHP_EOL;
} catch (Throwable $exception) {
    fwrite(STDERR, PHP_EOL . 'Fase 10 FALHOU: ' . $exception->getMessage() . PHP_EOL);
    fwrite(STDERR, $exception->getFile() . ':' . $exception->getLine() . PHP_EOL);
    exit(1);
} finally {
    restore_error_handler();

    foreach (glob(sys_get_temp_dir() . '/oauth_phase10_*.json') ?: [] as $temporary) {
        unlink($temporary);
    }
}
