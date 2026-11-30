<?php

declare(strict_types=1);

use Tests\Support\Reporter;

require_once __DIR__ . '/Support/Reporter.php';

set_error_handler(static function (int $severity, string $message, string $file, int $line): bool {
    if (in_array($severity, [E_DEPRECATED, E_USER_DEPRECATED, E_WARNING, E_USER_WARNING], true)) {
        throw new ErrorException($message, 0, $severity, $file, $line);
    }

    return false;
});

/** @return array<string, string> */
function environment(): array
{
    $variables = [];

    foreach (getenv() ?: [] as $name => $value) {
        $variables[$name] = $value;
    }

    return $variables;
}

/** @param list<string> $command @param array<string, string> $environment @return resource */
function startServer(array $command, array $environment, string $logPath)
{
    $descriptors = [
        0 => ['pipe', 'r'],
        1 => ['file', $logPath, 'a'],
        2 => ['file', $logPath, 'a'],
    ];
    $process = proc_open($command, $descriptors, $pipes, dirname(__DIR__), $environment);

    if (!is_resource($process)) {
        throw new RuntimeException('Não foi possível iniciar o servidor de testes.');
    }

    fclose($pipes[0]);

    return $process;
}

/** @param resource $process */
function stopServer($process): void
{
    if (proc_get_status($process)['running'] ?? false) {
        proc_terminate($process, 9);
    }

    proc_close($process);
}

/** @return array{status: int, body: string, headers: string} */
function request(string $method, string $url, ?array $fields = null, ?string $cookieJar = null): array
{
    $handle = curl_init();

    if ($handle === false) {
        throw new RuntimeException('Não foi possível inicializar cURL.');
    }

    $options = [
        CURLOPT_URL => $url,
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_TIMEOUT => 15,
        CURLOPT_CONNECTTIMEOUT_MS => 1000,
        CURLOPT_HEADER => true,
        CURLOPT_FOLLOWLOCATION => false,
    ];

    if ($method === 'POST') {
        $options[CURLOPT_POST] = true;
        $options[CURLOPT_POSTFIELDS] = http_build_query($fields ?? []);
    } elseif ($fields !== []) {
        $options[CURLOPT_URL] = $url . (str_contains($url, '?') ? '&' : '?') . http_build_query($fields ?? []);
    }

    if ($cookieJar !== null) {
        $options[CURLOPT_COOKIEJAR] = $cookieJar;
        $options[CURLOPT_COOKIEFILE] = $cookieJar;
    }

    curl_setopt_array($handle, $options);
    $raw = curl_exec($handle);
    $status = (int) curl_getinfo($handle, CURLINFO_HTTP_CODE);

    if ($raw === false) {
        throw new RuntimeException('Falha na requisição: ' . curl_error($handle));
    }

    $headerSize = (int) curl_getinfo($handle, CURLINFO_HEADER_SIZE);

    return [
        'status' => $status,
        'headers' => substr((string) $raw, 0, $headerSize),
        'body' => substr((string) $raw, $headerSize),
    ];
}

function waitForServer(string $url): void
{
    for ($attempt = 0; $attempt < 50; $attempt++) {
        $handle = curl_init($url);

        if ($handle !== false) {
            curl_setopt_array($handle, [
                CURLOPT_RETURNTRANSFER => true,
                CURLOPT_TIMEOUT_MS => 500,
                CURLOPT_CONNECTTIMEOUT_MS => 500,
            ]);
            curl_exec($handle);
            $code = (int) curl_getinfo($handle, CURLINFO_HTTP_CODE);

            if ($code > 0) {
                return;
            }
        }

        usleep(100000);
    }

    throw new RuntimeException('Servidor de testes não respondeu: ' . $url);
}

/** @param resource $server @param resource $client */
function assertCleanLogs($server, $client, string $serverLog, string $clientLog): void
{
    $output = (string) file_get_contents($serverLog) . (string) file_get_contents($clientLog);

    foreach (['Deprecated:', 'Warning:', 'Fatal error:', 'Uncaught'] as $needle) {
        Reporter::ok(!str_contains($output, $needle), 'logs sem ' . $needle);
    }

    stopServer($server);
    stopServer($client);
}

$public = dirname(__DIR__) . '/public';
$storagePath = sys_get_temp_dir() . '/oauth_legacy_' . bin2hex(random_bytes(6)) . '.json';
$cookieJar = sys_get_temp_dir() . '/oauth_legacy_' . bin2hex(random_bytes(6)) . '.cookies';
$serverLog = sys_get_temp_dir() . '/oauth_legacy_' . bin2hex(random_bytes(6)) . '_server.log';
$clientLog = sys_get_temp_dir() . '/oauth_legacy_' . bin2hex(random_bytes(6)) . '_client.log';
$environment = environment();
$environment['OAUTH_STORAGE_PATH'] = $storagePath;
$environment['OAUTH_SERVER_URL'] = 'http://127.0.0.1:8100';
$environment['OAUTH_CLIENT_URL'] = 'http://127.0.0.1:8101';

$server = null;
$client = null;

try {
    echo 'Fase 10 - Compatibilidade legada' . PHP_EOL;

    $server = startServer([PHP_BINARY, '-S', '127.0.0.1:8100', '-t', $public], $environment, $serverLog);
    $client = startServer([PHP_BINARY, '-S', '127.0.0.1:8101', '-t', $public, $public . '/client.php'], $environment, $clientLog);
    waitForServer('http://127.0.0.1:8100/oauth2_complete.php?action=well-known');
    waitForServer('http://127.0.0.1:8101/oauth2_client.php');

    echo PHP_EOL . 'Entry points legados do servidor' . PHP_EOL;

    $wellKnown = request('GET', 'http://127.0.0.1:8100/oauth2_complete.php?action=well-known');
    $wellKnownData = json_decode($wellKnown['body'], true);
    Reporter::ok($wellKnown['status'] === 200, 'oauth2_complete.php responde discovery');
    Reporter::ok(is_array($wellKnownData) && isset($wellKnownData['issuer']), 'discovery legado retorna JSON');

    $simpleWellKnown = request('GET', 'http://127.0.0.1:8100/oauth2_server.php?action=well-known');
    Reporter::ok($simpleWellKnown['status'] === 200, 'oauth2_server.php responde discovery');

    $debug = request('GET', 'http://127.0.0.1:8100/oauth2_complete.php?action=debug');
    Reporter::ok($debug['status'] === 200 && str_contains($debug['body'], 'Debug'), 'página de debug legada responde');

    $forbidden = request('GET', 'http://127.0.0.1:8100/oauth2_complete.php?action=clear_storage');
    Reporter::ok($forbidden['status'] === 403, 'action clear_storage permanece bloqueada');

    echo PHP_EOL . 'Entry points legados do cliente' . PHP_EOL;

    $clientHome = request('GET', 'http://127.0.0.1:8101/oauth2_client.php', null, $cookieJar);
    Reporter::ok($clientHome['status'] === 200 && str_contains($clientHome['body'], 'Cliente OAuth2 Completo'), 'cliente completo renderiza via shim');
    Reporter::ok(str_contains($clientHome['body'], 'Authorization Code Flow'), 'cliente completo lista o fluxo de authorization code');
    Reporter::ok(
        str_contains($clientHome['headers'], "form-action 'self' http://127.0.0.1:8100"),
        'CSP do cliente permite form-action no servidor OAuth2',
    );

    $simpleClient = request('GET', 'http://127.0.0.1:8101/callback.php');
    Reporter::ok($simpleClient['status'] === 200 && str_contains($simpleClient['body'], 'Cliente OAuth2 simples'), 'cliente simples renderiza via shim');

    $verifier = request('GET', 'http://127.0.0.1:8101/store_verifier', ['store_verifier' => 'verificador_de_teste']);
    $verifierData = json_decode($verifier['body'], true);
    Reporter::ok($verifier['status'] === 200 && ($verifierData['ok'] ?? false) === true, 'store_verifier responde JSON via cliente MVC');

    echo PHP_EOL . 'Fluxo password ponta a ponta' . PHP_EOL;

    $password = request('POST', 'http://127.0.0.1:8101/', [
        'password_flow' => '1',
        'username' => 'usuario2',
        'password' => 'senha456',
    ], $cookieJar);
    Reporter::ok($password['status'] === 302, 'password flow redireciona após autenticar');

    $tokenPage = request('GET', 'http://127.0.0.1:8101/?flow=password', null, $cookieJar);
    Reporter::ok(str_contains($tokenPage['body'], 'Bem-vindo, Usuário Dois'), 'cliente exibe dados do usuário autenticado');
    Reporter::ok(str_contains($tokenPage['body'], 'Token de Acesso'), 'cliente exibe token obtido via shim do servidor');

    echo PHP_EOL . 'Deprecações' . PHP_EOL;

    assertCleanLogs($server, $client, $serverLog, $clientLog);
    $server = null;
    $client = null;

    echo PHP_EOL . 'Total: ' . Reporter::$checks . ' verificações concluídas.' . PHP_EOL;
} catch (Throwable $exception) {
    fwrite(STDERR, PHP_EOL . 'Compatibilidade legada FALHOU: ' . $exception->getMessage() . PHP_EOL);
    fwrite(STDERR, $exception->getFile() . ':' . $exception->getLine() . PHP_EOL);
    exit(1);
} finally {
    restore_error_handler();

    if (is_resource($server)) {
        stopServer($server);
    }

    if (is_resource($client)) {
        stopServer($client);
    }

    foreach ([$storagePath, $cookieJar, $serverLog, $clientLog] as $temporary) {
        if (is_file($temporary)) {
            unlink($temporary);
        }
    }
}
