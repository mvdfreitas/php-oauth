<?php

declare(strict_types=1);

namespace App\Client\Controllers;

use App\Attributes\Route;
use App\Client\Config\ClientConfig;
use App\Client\Services\OAuthClientService;
use App\Client\Session\ClientSession;
use App\Client\ValueObjects\ClientMessage;
use App\Core\Controller;
use App\Core\Request;
use App\Core\Response;
use App\Core\View;

final readonly class CallbackController extends Controller
{
    public function __construct(
        Request $request,
        private ClientConfig $config,
        private OAuthClientService $service,
        private ClientSession $session,
        private View $views,
    ) {
        parent::__construct($request);
    }

    #[Route(method: 'GET', path: '/callback')]
    public function index(): Response
    {
        if ($this->request->query('error') !== null) {
            $error = $this->string('error') ?? 'access_denied';
            $this->session->flash(ClientMessage::error('Erro na autorização: ' . $error));

            return $this->redirect($this->config->simpleRedirectUri());
        }

        if ($this->request->query('code') !== null) {
            $this->service->completeSimpleAuthorization($this->request->all());

            return $this->redirect($this->config->simpleRedirectUri());
        }

        if ($this->request->query('logout') !== null) {
            $this->service->logout();

            return $this->redirect($this->config->simpleRedirectUri());
        }

        return $this->html($this->views->render('callback', [
            'title' => 'Cliente OAuth2 simples',
            'authorizeUrl' => $this->service->beginSimpleAuthorization(),
            'flash' => $this->session->pullFlash(),
            'tokenData' => $this->session->array('token_data'),
            'userData' => $this->session->array('user_data'),
        ]));
    }

    private function string(string $key): ?string
    {
        $value = $this->request->query($key);

        return is_string($value) && $value !== '' ? $value : null;
    }
}
