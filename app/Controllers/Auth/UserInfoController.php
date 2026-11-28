<?php

declare(strict_types=1);

namespace App\Controllers\Auth;

use App\Attributes\Route;
use App\Controllers\Concerns\HandlesOAuthErrors;
use App\Contracts\OAuthServiceInterface;
use App\Core\Controller;
use App\Core\Request;
use App\Core\Response;
use App\Services\OAuth\OAuthException;

final readonly class UserInfoController extends Controller
{
    use HandlesOAuthErrors;

    public function __construct(
        Request $request,
        private OAuthServiceInterface $oauth,
    ) {
        parent::__construct($request);
    }

    #[Route(method: 'GET', path: '/userinfo')]
    #[Route(method: 'POST', path: '/userinfo')]
    public function index(): Response
    {
        $token = $this->request->bearerToken() ?? $this->request->input('access_token');

        if (!is_string($token) || $token === '') {
            return $this->oauthError(OAuthException::invalidToken())
                ->withHeader('WWW-Authenticate', 'Bearer');
        }

        try {
            return $this->noStoreJson($this->oauth->userInfo($token));
        } catch (OAuthException $exception) {
            return $this->oauthError($exception)
                ->withHeader('WWW-Authenticate', 'Bearer error="invalid_token"');
        }
    }
}
