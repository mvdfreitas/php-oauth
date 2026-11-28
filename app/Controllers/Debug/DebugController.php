<?php

declare(strict_types=1);

namespace App\Controllers\Debug;

use App\Attributes\Route;
use App\Config\App;
use App\Config\OAuth;
use App\Contracts\ClientRepositoryInterface;
use App\Contracts\StorageInterface;
use App\Contracts\UserRepositoryInterface;
use App\Core\Controller;
use App\Core\Request;
use App\Core\Response;
use App\Core\View;

final readonly class DebugController extends Controller
{
    public function __construct(
        Request $request,
        private App $app,
        private OAuth $oauth,
        private StorageInterface $storage,
        private ClientRepositoryInterface $clients,
        private UserRepositoryInterface $users,
        private View $views,
    ) {
        parent::__construct($request);
    }

    #[Route(method: 'GET', path: '/debug')]
    public function index(): Response
    {
        $base = rtrim($this->app->baseUrl, '/');

        $data = [
            'php' => PHP_VERSION,
            'base_url' => $this->app->baseUrl,
            'endpoints' => [
                'authorize' => $base . '/authorize',
                'token' => $base . '/token',
                'userinfo' => $base . '/userinfo',
                'device' => $base . '/device',
                'device_verify' => $base . '/device/verify',
                'revoke' => $base . '/revoke',
                'introspect' => $base . '/introspect',
                'discovery' => $base . '/.well-known/openid-configuration',
            ],
            'clients' => array_keys($this->clients->all()),
            'users' => array_keys($this->users->all()),
            'storage_counts' => $this->storageCounts(),
            'ttl' => [
                'access_token' => $this->oauth->accessTokenTtl,
                'refresh_token' => $this->oauth->refreshTokenTtl,
                'authorization_code' => $this->oauth->authorizationCodeTtl,
                'device_code' => $this->oauth->deviceCodeTtl,
            ],
            'scopes' => array_keys($this->oauth->scopes),
        ];

        if (str_contains(strtolower((string) $this->request->header('Accept', '')), 'application/json')) {
            return $this->json($data);
        }

        return $this->html($this->views->render('debug/index', [
            'title' => 'Debug OAuth2',
            'data' => $data,
        ]));
    }

    /** @return array<string, int> */
    private function storageCounts(): array
    {
        $storage = $this->storage->load();
        $counts = [];

        foreach (['access_tokens', 'refresh_tokens', 'auth_codes', 'device_codes'] as $bucket) {
            $data = $storage[$bucket] ?? [];
            $counts[$bucket] = is_array($data) ? count($data) : 0;
        }

        return $counts;
    }
}
