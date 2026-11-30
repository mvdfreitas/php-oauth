<?php

declare(strict_types=1);

use App\Client\Config\ClientConfig;
use App\Client\Controllers\CallbackController;
use App\Client\Controllers\ClientController;
use App\Client\Http\HttpClient;
use App\Client\Services\IdTokenValidator;
use App\Client\Services\OAuthClientService;
use App\Client\Session\ClientSession;
use App\Core\Application;
use App\Core\Container;
use App\Core\Router;
use App\Core\View;
use App\Middleware\OAuthCacheControlMiddleware;
use App\Middleware\SecurityHeadersMiddleware;

require_once __DIR__ . '/autoload.php';

$config = ClientConfig::fromEnvironment();
$session = new ClientSession();
$http = new HttpClient();
$idTokens = new IdTokenValidator($config);

$container = new Container();
$container->set(ClientConfig::class, $config);
$container->set(ClientSession::class, $session);
$container->set(HttpClient::class, $http);
$container->set(IdTokenValidator::class, $idTokens);
$container->set(OAuthClientService::class, new OAuthClientService($config, $http, $session, $idTokens));
$container->set(View::class, new View(dirname(__DIR__) . '/app/Views/client'));

$router = new Router($container);
$router->middleware(SecurityHeadersMiddleware::allowingFormAction($config->serverOrigin()));
$router->middleware(new OAuthCacheControlMiddleware());

$register = require dirname(__DIR__) . '/routes/client.php';

if (!is_callable($register)) {
    throw new RuntimeException('Arquivo de rotas do cliente inválido.');
}

$register($router);

return new Application($router);
