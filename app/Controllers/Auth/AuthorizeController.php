<?php

declare(strict_types=1);

namespace App\Controllers\Auth;

use App\Attributes\Route;
use App\Controllers\Concerns\HandlesOAuthErrors;
use App\Controllers\Concerns\ReadsParameters;
use App\Contracts\ClientRepositoryInterface;
use App\Contracts\OAuthServiceInterface;
use App\Core\Controller;
use App\Core\Request;
use App\Core\Response;
use App\Services\OAuth\OAuthException;

final readonly class AuthorizeController extends Controller
{
    use HandlesOAuthErrors;
    use ReadsParameters;

    public function __construct(
        Request $request,
        private OAuthServiceInterface $oauth,
        private ClientRepositoryInterface $clients,
    ) {
        parent::__construct($request);
    }

    #[Route(method: 'GET', path: '/authorize')]
    #[Route(method: 'POST', path: '/authorize')]
    public function index(): Response
    {
        $parameters = $this->request->all();
        $username = $this->stringParam($parameters, 'username');

        if ($username === null) {
            return $this->json([
                'authorization_endpoint' => '/authorize',
                'required_parameters' => ['client_id', 'response_type', 'redirect_uri', 'scope'],
                'optional_parameters' => ['state', 'nonce', 'code_challenge', 'code_challenge_method'],
                'hint' => 'Envie username por POST para concluir a autorização.',
            ]);
        }

        try {
            $this->assertRedirectUri($parameters);

            return $this->redirect($this->oauth->completeAuthorization($parameters, $username));
        } catch (OAuthException $exception) {
            return $this->oauthError($exception);
        }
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
