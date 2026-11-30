<?php

declare(strict_types=1);

namespace App\Client\Controllers;

use App\Attributes\Route;
use App\Client\Config\ClientConfig;
use App\Client\Http\HttpResponse;
use App\Client\Services\OAuthClientService;
use App\Client\Session\ClientSession;
use App\Client\ValueObjects\ClientMessage;
use App\Core\Controller;
use App\Core\Request;
use App\Core\Response;
use App\Core\View;

final readonly class ClientController extends Controller
{
    private const FLOWS = ['code', 'implicit', 'password', 'client', 'device', 'jwt', 'exchange', 'hybrid', 'saml'];

    public function __construct(
        Request $request,
        private ClientConfig $config,
        private OAuthClientService $service,
        private ClientSession $session,
        private View $views,
    ) {
        parent::__construct($request);
    }

    #[Route(method: 'GET', path: '/')]
    public function index(): Response
    {
        if ($this->request->query('error') !== null) {
            $error = $this->string('error') ?? 'access_denied';
            $this->session->flash(ClientMessage::error('Erro na autorização: ' . $error));

            return $this->redirect($this->config->selfUrl() . '?flow=' . rawurlencode($this->flow()));
        }

        if ($this->request->query('code') !== null) {
            $this->service->completeAuthorizationCode($this->request->all());

            return $this->redirect($this->config->selfUrl() . '?flow=' . rawurlencode($this->flowAfterCallback()));
        }

        if ($this->request->query('auth_code') !== null) {
            return $this->redirect($this->service->beginAuthorizationCode($this->request->all()));
        }

        if ($this->request->query('implicit_auth') !== null) {
            return $this->redirect($this->service->beginImplicit($this->request->all()));
        }

        if ($this->request->query('logout') !== null) {
            $this->service->logout();

            return $this->redirect($this->config->selfUrl());
        }

        $flow = $this->flow();

        return $this->html($this->views->render('index', [
            'title' => 'Cliente OAuth2 Completo',
            'config' => $this->config,
            'flow' => $flow,
            'flash' => $this->session->pullFlash(),
            'expectedState' => $this->session->string('oauth_state'),
            'hybrid' => $flow === 'hybrid' ? $this->service->prepareHybrid() : null,
            'tokenData' => $this->session->array('token_data'),
            'accessToken' => $this->session->string('access_token'),
            'flowUsed' => $this->session->string('flow_used'),
            'userData' => $this->session->array('user_data'),
            'idTokenClaims' => $this->session->array('id_token_claims'),
            'idTokenError' => $this->session->string('id_token_error'),
        ]));
    }

    #[Route(method: 'POST', path: '/')]
    public function handlePost(): Response
    {
        $input = $this->request->all();

        if (isset($input['implicit_callback'])) {
            $this->service->completeImplicit($input);

            return $this->redirect($this->config->selfUrl() . '?flow=implicit');
        }

        if (isset($input['password_flow'])) {
            $username = $this->string('username') ?? '';
            $password = $this->string('password') ?? '';

            if ($username === '' || $password === '') {
                $this->session->flash(ClientMessage::error('Preencha usuário e senha'));
            } else {
                $this->service->requestPassword($username, $password);
            }

            return $this->redirect($this->config->selfUrl() . '?flow=password');
        }

        if (isset($input['client_flow'])) {
            $this->service->requestClientCredentials();

            return $this->redirect($this->config->selfUrl() . '?flow=client');
        }

        if (isset($input['refresh_token'])) {
            $this->service->refreshToken();

            return $this->redirect($this->config->selfUrl() . '?flow=' . rawurlencode($this->flow()));
        }

        if (isset($input['revoke_token'])) {
            $this->service->revokeToken();

            return $this->redirect($this->config->selfUrl() . '?flow=' . rawurlencode($this->flow()));
        }

        if (isset($input['device_start'])) {
            return $this->jsonResponse($this->service->startDevice($input));
        }

        if (isset($input['device_poll'])) {
            $deviceCode = $this->string('device_code') ?? '';

            if ($deviceCode === '') {
                return Response::json(['error' => 'invalid_request', 'error_description' => 'device_code ausente'], 400);
            }

            return $this->jsonResponse($this->service->pollDevice($deviceCode));
        }

        if (isset($input['jwt_grant'])) {
            return $this->jsonResponse($this->service->requestJwtBearer($input));
        }

        if (isset($input['exchange_grant'])) {
            return $this->jsonResponse($this->service->requestTokenExchange($input));
        }

        if (isset($input['saml_grant'])) {
            return $this->jsonResponse($this->service->requestSaml($input));
        }

        return $this->redirect($this->config->selfUrl() . '?flow=' . rawurlencode($this->flow()));
    }

    #[Route(method: 'GET', path: '/store_verifier')]
    public function storeVerifier(): Response
    {
        $verifier = $this->string('store_verifier');

        if ($verifier === null) {
            return Response::json(['error' => 'invalid_request', 'error_description' => 'store_verifier ausente'], 400);
        }

        $this->service->storeVerifier($verifier);

        return Response::json(['ok' => true]);
    }

    private function jsonResponse(HttpResponse $response): Response
    {
        return Response::json(
            $response->data ?? ['error' => 'invalid_response', 'error_description' => $response->body],
            $response->status,
        );
    }

    private function flowAfterCallback(): string
    {
        $used = $this->session->string('flow_used');

        return $used !== null && in_array($used, self::FLOWS, true) ? $used : $this->flow();
    }

    private function flow(): string
    {
        $flow = $this->string('flow');

        return $flow !== null && in_array($flow, self::FLOWS, true) ? $flow : 'code';
    }

    private function string(string $key): ?string
    {
        $value = $this->request->input($key);

        return is_string($value) && $value !== '' ? $value : null;
    }
}
