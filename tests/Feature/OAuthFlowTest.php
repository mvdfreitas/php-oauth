<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Config\App;
use App\Core\Application;
use App\Core\Container;
use App\Core\Request;
use App\Core\Response;
use PHPUnit\Framework\TestCase;
use Tests\Support\AppFactory;

final class OAuthFlowTest extends TestCase
{
    private string $storagePath;
    private Container $container;

    protected function setUp(): void
    {
        $this->storagePath = sys_get_temp_dir() . '/oauth_feature_' . bin2hex(random_bytes(6)) . '.json';
        $this->container = AppFactory::create($this->storagePath);
    }

    protected function tearDown(): void
    {
        if (is_file($this->storagePath)) {
            unlink($this->storagePath);
        }
    }

    public function testDiscoveryReturnsExpectedMetadataAndSecurityHeaders(): void
    {
        $response = $this->dispatch('GET', '/.well-known/openid-configuration');
        $data = $this->decode($response);

        self::assertSame(200, $response->status());
        self::assertSame((new App($this->storagePath))->baseUrl, $data['issuer'] ?? null);
        self::assertSame('nosniff', $response->headers()['X-Content-Type-Options'] ?? null);
    }

    public function testPasswordGrantIssuesTokenUsableOnUserInfo(): void
    {
        $tokenResponse = $this->dispatch('POST', '/token', [], [
            'grant_type' => 'password',
            'client_id' => 'cliente_teste',
            'client_secret' => 'senha_secreta_123',
            'username' => 'usuario2',
            'password' => 'senha456',
            'scope' => 'openid profile email',
        ]);
        $token = $this->decode($tokenResponse);

        self::assertSame(200, $tokenResponse->status());
        self::assertIsString($token['access_token'] ?? null);

        $userInfo = $this->dispatch('GET', '/userinfo', [], [], [
            'HTTP_AUTHORIZATION' => 'Bearer ' . $token['access_token'],
        ]);
        $user = $this->decode($userInfo);

        self::assertSame(200, $userInfo->status());
        self::assertSame('usuario2', $user['sub'] ?? null);
        self::assertSame('no-store', $userInfo->headers()['Cache-Control'] ?? null);
    }

    /** @return array<mixed, mixed> */
    private function decode(Response $response): array
    {
        $data = json_decode($response->body(), true);

        if (!is_array($data)) {
            self::fail('Resposta JSON inválida: ' . $response->body());
        }

        return $data;
    }

    /**
     * @param array<string, mixed> $query
     * @param array<string, mixed> $body
     * @param array<string, mixed> $server
     */
    private function dispatch(string $method, string $path, array $query = [], array $body = [], array $server = []): Response
    {
        /** @var Application $application */
        $application = $this->container->get(Application::class);

        return $application->handle(new Request($method, $path, $query, $body, [], [], $server));
    }
}
