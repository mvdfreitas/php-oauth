<?php

declare(strict_types=1);

namespace App\Controllers\Auth;

use App\Attributes\Route;
use App\Controllers\Concerns\AuthenticatesClients;
use App\Controllers\Concerns\HandlesOAuthErrors;
use App\Controllers\Concerns\ReadsParameters;
use App\Contracts\OAuthServiceInterface;
use App\Core\Controller;
use App\Core\Request;
use App\Core\Response;
use App\Services\OAuth\OAuthException;

final readonly class IntrospectController extends Controller
{
    use AuthenticatesClients;
    use HandlesOAuthErrors;
    use ReadsParameters;

    public function __construct(
        Request $request,
        private OAuthServiceInterface $oauth,
    ) {
        parent::__construct($request);
    }

    #[Route(method: 'POST', path: '/introspect')]
    public function introspect(): Response
    {
        $parameters = $this->withClientCredentials($this->request->all());

        try {
            $clientId = $this->stringParam($parameters, 'client_id');

            if ($clientId !== null && !$this->oauth->authenticateClient(
                $clientId,
                $this->stringParam($parameters, 'client_secret'),
                $this->stringParam($parameters, 'client_assertion'),
            )) {
                throw OAuthException::invalidClient();
            }

            $token = $this->stringParam($parameters, 'token')
                ?? throw OAuthException::invalidRequest('token ausente');

            return $this->noStoreJson($this->oauth->introspect(
                $token,
                $this->stringParam($parameters, 'token_type_hint'),
            ));
        } catch (OAuthException $exception) {
            return $this->oauthError($exception);
        }
    }
}
