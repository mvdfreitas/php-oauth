<?php

declare(strict_types=1);

namespace App\Controllers\Auth;

use App\Attributes\Route;
use App\Controllers\Concerns\HandlesOAuthErrors;
use App\Controllers\Concerns\ReadsParameters;
use App\Config\OAuth;
use App\Contracts\OAuthServiceInterface;
use App\Contracts\StorageInterface;
use App\Contracts\UserRepositoryInterface;
use App\Core\Controller;
use App\Core\Request;
use App\Core\Response;
use App\Core\View;
use App\Services\OAuth\OAuthException;

final readonly class DeviceController extends Controller
{
    use HandlesOAuthErrors;
    use ReadsParameters;

    public function __construct(
        Request $request,
        private OAuthServiceInterface $oauth,
        private StorageInterface $storage,
        private UserRepositoryInterface $users,
        private OAuth $config,
        private View $views,
    ) {
        parent::__construct($request);
    }

    #[Route(method: 'GET', path: '/device')]
    public function authorize(): Response
    {
        $parameters = $this->request->all();
        $clientId = $this->stringParam($parameters, 'client_id')
            ?? throw OAuthException::invalidRequest('client_id ausente');
        $scope = $this->stringParam($parameters, 'scope') ?? $this->config->defaultScope;

        try {
            return $this->noStoreJson($this->oauth->authorizeDevice($clientId, $scope));
        } catch (OAuthException $exception) {
            return $this->oauthError($exception);
        }
    }

    #[Route(method: 'GET', path: '/device/verify')]
    public function verifyForm(): Response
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

    #[Route(method: 'POST', path: '/device')]
    public function verify(): Response
    {
        $parameters = $this->request->all();

        try {
            $userCode = $this->stringParam($parameters, 'user_code')
                ?? throw OAuthException::invalidRequest('user_code ausente');
            $storage = $this->storage->load();
            $deviceCodes = $storage['device_codes'] ?? [];
            $deviceCodes = is_array($deviceCodes) ? $deviceCodes : [];
            $deviceCode = null;
            $device = null;

            foreach ($deviceCodes as $code => $data) {
                if (is_array($data) && ($data['user_code'] ?? null) === $userCode) {
                    $deviceCode = (string) $code;
                    $device = $data;
                    break;
                }
            }

            if ($deviceCode === null || $device === null) {
                throw OAuthException::invalidGrant('user_code inválido');
            }

            if (time() > (int) ($device['expires_at'] ?? 0)) {
                unset($storage['device_codes'][$deviceCode]);
                $this->storage->save($storage);
                throw OAuthException::expiredToken('device_code expirado');
            }

            if (($device['status'] ?? 'pending') !== 'pending') {
                throw OAuthException::invalidGrant('device_code já processado');
            }

            $status = $this->resolveStatus($parameters, $device, $storage, $deviceCode);
            $this->storage->save($storage);

            return $this->noStoreJson([
                'status' => $status,
                'scope' => (string) ($device['scope'] ?? ''),
            ]);
        } catch (OAuthException $exception) {
            return $this->oauthError($exception);
        }
    }

    /**
     * @param array<string, mixed> $parameters
     * @param array<string, mixed> $device
     * @param array<string, mixed> $storage
     */
    private function resolveStatus(array $parameters, array $device, array &$storage, string $deviceCode): string
    {
        if (!filter_var($parameters['consent'] ?? null, FILTER_VALIDATE_BOOLEAN)) {
            $storage['device_codes'][$deviceCode]['status'] = 'denied';

            return 'denied';
        }

        $username = $this->stringParam($parameters, 'username')
            ?? throw OAuthException::invalidRequest('username ausente');
        $password = $this->stringParam($parameters, 'password')
            ?? throw OAuthException::invalidRequest('password ausente');

        if (!$this->users->verifyCredentials($username, $password)) {
            throw OAuthException::invalidGrant('Credenciais inválidas', 401);
        }

        $storage['device_codes'][$deviceCode]['status'] = 'approved';
        $storage['device_codes'][$deviceCode]['username'] = $username;

        return 'approved';
    }
}
