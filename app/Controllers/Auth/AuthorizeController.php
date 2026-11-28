<?php

declare(strict_types=1);

namespace App\Controllers\Auth;

use App\Attributes\Route;
use App\Controllers\Concerns\HandlesOAuthErrors;
use App\Controllers\Concerns\ReadsParameters;
use App\Contracts\ClientRepositoryInterface;
use App\Contracts\OAuthServiceInterface;
use App\Contracts\StorageInterface;
use App\Contracts\TotpServiceInterface;
use App\Contracts\UserRepositoryInterface;
use App\Core\Controller;
use App\Core\Request;
use App\Core\Response;
use App\Core\View;
use App\Services\OAuth\OAuthException;

use function App\Helpers\parseScopes;

final readonly class AuthorizeController extends Controller
{
    use HandlesOAuthErrors;
    use ReadsParameters;

    private const AUTH_PARAMETERS = [
        'client_id',
        'redirect_uri',
        'response_type',
        'scope',
        'state',
        'nonce',
        'code_challenge',
        'code_challenge_method',
        'response_mode',
    ];

    public function __construct(
        Request $request,
        private OAuthServiceInterface $oauth,
        private ClientRepositoryInterface $clients,
        private UserRepositoryInterface $users,
        private StorageInterface $storage,
        private TotpServiceInterface $totp,
        private View $views,
    ) {
        parent::__construct($request);
    }

    #[Route(method: 'GET', path: '/authorize')]
    #[Route(method: 'POST', path: '/authorize')]
    public function index(): Response
    {
        try {
            $parameters = $this->request->all();
            $stage = $this->stringParam($parameters, 'stage') ?? 'login';

            return match ($stage) {
                'login' => $this->login($parameters),
                'totp' => $this->verifyTotp($parameters),
                'enroll' => $this->enrollTotp($parameters),
                'consent' => $this->consent($parameters),
                default => $this->oauthError(OAuthException::invalidRequest('stage inválido')),
            };
        } catch (OAuthException $exception) {
            return $this->oauthError($exception);
        }
    }

    /** @param array<string, mixed> $parameters */
    private function login(array $parameters): Response
    {
        if ($this->request->isMethod('GET')) {
            if ($this->wantsJson()) {
                return $this->json([
                    'authorization_endpoint' => '/authorize',
                    'required_parameters' => ['client_id', 'response_type', 'redirect_uri', 'scope'],
                    'optional_parameters' => ['state', 'nonce', 'code_challenge', 'code_challenge_method'],
                    'hint' => 'Envie username e password por POST para iniciar a autorização.',
                ]);
            }

            return $this->renderLogin($parameters);
        }

        $username = $this->stringParam($parameters, 'username')
            ?? throw OAuthException::invalidRequest('username ausente');
        $password = $this->stringParam($parameters, 'password')
            ?? throw OAuthException::invalidRequest('password ausente');

        if (!$this->users->verifyCredentials($username, $password)) {
            return $this->renderLogin($parameters, 'Credenciais inválidas');
        }

        $user = $this->users->find($username) ?? [];

        if (($user['mfa'] ?? false) === true) {
            $secret = $this->secretFor($username);

            return $secret === null
                ? $this->renderEnroll($parameters, $username, $this->totp->generateSecret())
                : $this->renderTotp($parameters, $username);
        }

        return $this->renderConsent($parameters, $username);
    }

    /** @param array<string, mixed> $parameters */
    private function verifyTotp(array $parameters): Response
    {
        $username = $this->stringParam($parameters, 'username')
            ?? throw OAuthException::invalidRequest('username ausente');
        $code = $this->stringParam($parameters, 'code')
            ?? throw OAuthException::invalidRequest('code ausente');
        $secret = $this->secretFor($username);

        if ($secret === null || !$this->totp->verify($secret, $code)) {
            return $this->renderTotp($parameters, $username, 'Código inválido');
        }

        return $this->renderConsent($parameters, $username);
    }

    /** @param array<string, mixed> $parameters */
    private function enrollTotp(array $parameters): Response
    {
        $username = $this->stringParam($parameters, 'username')
            ?? throw OAuthException::invalidRequest('username ausente');
        $secret = $this->stringParam($parameters, 'secret')
            ?? throw OAuthException::invalidRequest('secret ausente');
        $code = $this->stringParam($parameters, 'code')
            ?? throw OAuthException::invalidRequest('code ausente');

        if (!$this->totp->verify($secret, $code)) {
            return $this->renderEnroll($parameters, $username, $secret, 'Código inválido');
        }

        $this->storeSecret($username, $secret);

        return $this->renderConsent($parameters, $username);
    }

    /** @param array<string, mixed> $parameters */
    private function consent(array $parameters): Response
    {
        $this->assertRedirectUri($parameters);
        $username = $this->stringParam($parameters, 'username')
            ?? throw OAuthException::invalidRequest('username ausente');
        $redirectUri = $this->stringParam($parameters, 'redirect_uri')
            ?? throw OAuthException::invalidRequest('redirect_uri ausente');

        if (!filter_var($parameters['consent'] ?? null, FILTER_VALIDATE_BOOLEAN)) {
            $query = ['error' => 'access_denied'];
            $state = $this->stringParam($parameters, 'state');

            if ($state !== null) {
                $query['state'] = $state;
            }

            return $this->redirect(
                $redirectUri . (str_contains($redirectUri, '?') ? '&' : '?') . http_build_query($query),
            );
        }

        return $this->redirect($this->oauth->completeAuthorization($parameters, $username));
    }

    /**
     * @param array<string, mixed> $parameters
     * @param array<string, scalar|null> $extra
     * @return array<string, scalar|null>
     */
    private function hiddenFields(array $parameters, array $extra = []): array
    {
        $fields = [];

        foreach (self::AUTH_PARAMETERS as $name) {
            $value = $this->stringParam($parameters, $name);

            if ($value !== null) {
                $fields[$name] = $value;
            }
        }

        return [...$fields, ...$extra];
    }

    /** @param array<string, mixed> $parameters */
    private function renderLogin(array $parameters, ?string $error = null): Response
    {
        return $this->html($this->views->render('auth/login', [
            'title' => 'Entrar',
            'fields' => $this->hiddenFields($parameters),
            'error' => $error,
        ]));
    }

    /** @param array<string, mixed> $parameters */
    private function renderTotp(array $parameters, string $username, ?string $error = null): Response
    {
        return $this->html($this->views->render('auth/totp', [
            'title' => 'Verificação em duas etapas',
            'fields' => $this->hiddenFields($parameters, ['stage' => 'totp', 'username' => $username]),
            'error' => $error,
        ]));
    }

    /** @param array<string, mixed> $parameters */
    private function renderEnroll(
        array $parameters,
        string $username,
        string $secret,
        ?string $error = null,
    ): Response {
        return $this->html($this->views->render('auth/totp-enroll', [
            'title' => 'Configurar autenticador',
            'fields' => $this->hiddenFields($parameters, [
                'stage' => 'enroll',
                'username' => $username,
                'secret' => $secret,
            ]),
            'secret' => $secret,
            'otpauthUri' => $this->totp->otpauthUri($username, $secret),
            'error' => $error,
        ]));
    }

    /** @param array<string, mixed> $parameters */
    private function renderConsent(array $parameters, string $username): Response
    {
        $clientId = $this->stringParam($parameters, 'client_id') ?? '';
        $client = $this->clients->find($clientId);
        $clientName = is_array($client) ? (string) ($client['client_name'] ?? $clientId) : $clientId;

        return $this->html($this->views->render('auth/consent', [
            'title' => 'Confirmar autorização',
            'fields' => $this->hiddenFields($parameters, ['stage' => 'consent', 'username' => $username]),
            'clientName' => $clientName,
            'scopes' => parseScopes($this->stringParam($parameters, 'scope') ?? ''),
        ]));
    }

    private function wantsJson(): bool
    {
        return str_contains(strtolower((string) $this->request->header('Accept', '')), 'application/json');
    }

    private function secretFor(string $username): ?string
    {
        $secrets = $this->storage->load()['totp_secrets'] ?? [];
        $secret = is_array($secrets) ? ($secrets[$username] ?? null) : null;

        return is_string($secret) && $secret !== '' ? $secret : null;
    }

    private function storeSecret(string $username, string $secret): void
    {
        $storage = $this->storage->load();
        $secrets = $storage['totp_secrets'] ?? [];
        $storage['totp_secrets'] = is_array($secrets) ? $secrets : [];
        $storage['totp_secrets'][$username] = $secret;
        $this->storage->save($storage);
    }

    /** @param array<string, mixed> $parameters */
    private function assertRedirectUri(array $parameters): void
    {
        $clientId = $this->stringParam($parameters, 'client_id')
            ?? throw OAuthException::invalidRequest('client_id ausente');
        $redirectUri = $this->stringParam($parameters, 'redirect_uri')
            ?? throw OAuthException::invalidRequest('redirect_uri ausente');
        $client = $this->clients->find($clientId);

        if ($client === null || !in_array($redirectUri, $client['redirect_uris'] ?? [], true)) {
            throw OAuthException::invalidRequest('redirect_uri não permitido para este cliente');
        }
    }
}
