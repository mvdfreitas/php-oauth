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
use App\Enums\GrantType;
use App\Services\OAuth\OAuthException;
use InvalidArgumentException;

final readonly class TokenController extends Controller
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

    #[Route(method: 'POST', path: '/token')]
    public function token(): Response
    {
        $parameters = $this->withClientCredentials($this->request->all());
        $grantType = $this->stringParam($parameters, 'grant_type')
            ?? throw OAuthException::invalidRequest('grant_type ausente');

        try {
            $outcome = $this->oauth->grant(GrantType::normalize($grantType), $parameters);
        } catch (InvalidArgumentException) {
            return $this->oauthError(OAuthException::unsupportedGrantType());
        } catch (OAuthException $exception) {
            return $this->oauthError($exception);
        }

        return $this->noStoreJson($outcome);
    }
}
