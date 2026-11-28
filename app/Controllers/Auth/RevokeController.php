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

final readonly class RevokeController extends Controller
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

    #[Route(method: 'POST', path: '/revoke')]
    public function revoke(): Response
    {
        $parameters = $this->withClientCredentials($this->request->all());

        try {
            $token = $this->stringParam($parameters, 'token')
                ?? throw OAuthException::invalidRequest('token ausente');
            $this->oauth->revoke(
                $token,
                $this->stringParam($parameters, 'client_id'),
                $this->stringParam($parameters, 'token_type_hint'),
            );
        } catch (OAuthException $exception) {
            return $this->oauthError($exception);
        }

        return Response::noContent();
    }
}
