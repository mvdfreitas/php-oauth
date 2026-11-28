<?php

declare(strict_types=1);

namespace App\Controllers\Auth;

use App\Attributes\Route;
use App\Controllers\Concerns\HandlesOAuthErrors;
use App\Controllers\Concerns\ReadsParameters;
use App\Core\Controller;
use App\Core\Request;
use App\Core\Response;
use App\Core\View;
use App\Services\OAuth\OAuthException;

final readonly class DeviceVerifyController extends Controller
{
    use HandlesOAuthErrors;
    use ReadsParameters;

    public function __construct(
        Request $request,
        private View $views,
    ) {
        parent::__construct($request);
    }

    #[Route(method: 'GET', path: '/device/verify')]
    public function index(): Response
    {
        try {
            $userCode = $this->stringParam($this->request->all(), 'user_code') ?? '';

            return $this->html($this->views->render('auth/device', [
                'title' => 'Verificar dispositivo',
                'userCode' => $userCode,
                'error' => null,
            ]));
        } catch (OAuthException $exception) {
            return $this->oauthError($exception);
        }
    }
}
