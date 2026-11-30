<?php

declare(strict_types=1);

namespace App\Client\Commands;

use App\Client\Config\ClientConfig;
use App\Client\Http\HttpClient;
use App\Client\Http\HttpResponse;

final readonly class DeviceFlowCommand
{
    public function __construct(
        private ClientConfig $config,
        private HttpClient $http,
    ) {
    }

    public function run(): int
    {
        $this->line('╔══════════════════════════════════════════════════════════════════╗');
        $this->line('║                Device Authorization Grant CLI                    ║');
        $this->line('║                    RFC 8628 - Device Flow                        ║');
        $this->line('╚══════════════════════════════════════════════════════════════════╝');
        $this->line('');
        $this->line('Solicitando código do dispositivo...');
        $this->line('');

        $response = $this->http->get($this->config->endpoint('device_code'), [
            'client_id' => $this->config->clientId,
            'scope' => 'openid profile email',
        ]);
        $data = $response->data ?? [];

        if (!$response->isSuccessful() || !is_string($data['device_code'] ?? null)) {
            $this->line('Erro ao obter device_code: ' . $response->errorDescription());

            return 1;
        }

        $deviceCode = (string) $data['device_code'];
        $interval = max(1, (int) ($data['interval'] ?? 5));
        $expiresIn = max(1, (int) ($data['expires_in'] ?? 600));

        $this->line('✓ Código obtido com sucesso!');
        $this->line('');
        $this->line('━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━');
        $this->line('  Código do Usuário:  ' . (string) ($data['user_code'] ?? ''));
        $this->line('━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━');
        $this->line('');
        $this->line('Acesse no seu navegador:');
        $this->line('  ' . (string) ($data['verification_uri'] ?? ''));
        $this->line('');
        $this->line('Ou acesse diretamente com o código preenchido:');
        $this->line('  ' . (string) ($data['verification_uri_complete'] ?? ''));
        $this->line('');
        $this->line('O código expira em ' . $expiresIn . ' segundos.');
        $this->line('Fazendo polling a cada ' . $interval . ' segundos...');
        $this->line('');

        $started = time();

        while ((time() - $started) <= $expiresIn) {
            sleep($interval);
            $response = $this->poll($deviceCode);
            $token = $response->data ?? [];

            if (is_string($token['access_token'] ?? null)) {
                $this->line('');
                $this->line('✓ Autorização concedida com sucesso!');
                $this->line('');
                $this->line('━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━');
                $this->line('  Access Token: ' . substr((string) $token['access_token'], 0, 40) . '...');
                $this->line('  Token Type:   ' . (string) ($token['token_type'] ?? 'Bearer'));
                $this->line('  Expires In:   ' . (string) ($token['expires_in'] ?? 3600) . 's');
                $this->line('  Scope:        ' . (string) ($token['scope'] ?? ''));
                $this->line('━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━');
                $this->line('');
                $this->line('Dispositivo autenticado e pronto para uso!');

                return 0;
            }

            $error = $token['error'] ?? null;

            if ($error === 'authorization_pending') {
                $this->line('⏳ Aguardando autorização... (status: pending)');
                continue;
            }

            if ($error === 'slow_down') {
                $interval += 5;
                $this->line('⚠️  Polling muito rápido. Aumentando intervalo para ' . $interval . 's...');
                continue;
            }

            if ($error === 'expired_token') {
                $this->line('');
                $this->line('✗ Código expirado!');

                return 1;
            }

            if ($error === 'access_denied') {
                $this->line('');
                $this->line('✗ Acesso negado pelo usuário!');

                return 1;
            }

            if (is_string($error)) {
                $this->line('');
                $this->line('✗ Erro: ' . $response->errorDescription());

                return 1;
            }

            $this->line('⏳ Aguardando...');
        }

        $this->line('');
        $this->line('✗ Código expirado!');

        return 1;
    }

    private function poll(string $deviceCode): HttpResponse
    {
        return $this->http->post($this->config->endpoint('token'), [
            'client_id' => $this->config->clientId,
            'client_secret' => $this->config->clientSecret,
            'grant_type' => 'urn:ietf:params:oauth:grant-type:device_code',
            'device_code' => $deviceCode,
        ]);
    }

    private function line(string $text): void
    {
        fwrite(STDOUT, $text . PHP_EOL);
    }
}
