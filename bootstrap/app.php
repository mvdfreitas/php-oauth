<?php

declare(strict_types=1);

use App\Config\App;
use App\Config\Clients;
use App\Config\OAuth;
use App\Config\Users;
use App\Contracts\AuthorizationCodeRepositoryInterface;
use App\Contracts\ClientRepositoryInterface;
use App\Contracts\JwtServiceInterface;
use App\Contracts\OAuthServiceInterface;
use App\Contracts\SamlServiceInterface;
use App\Contracts\StorageInterface;
use App\Contracts\TokenRepositoryInterface;
use App\Contracts\TokenServiceInterface;
use App\Contracts\TotpServiceInterface;
use App\Contracts\UserRepositoryInterface;
use App\Controllers\Auth\AuthorizeController;
use App\Controllers\Auth\DeviceController;
use App\Controllers\Auth\IntrospectController;
use App\Controllers\Auth\RevokeController;
use App\Controllers\Auth\TokenController;
use App\Controllers\Auth\UserInfoController;
use App\Controllers\Debug\DebugController;
use App\Controllers\Discovery\WellKnownController;
use App\Core\Application;
use App\Core\Container;
use App\Core\Router;
use App\Core\View;
use App\Repositories\AuthCodeRepository;
use App\Repositories\ClientRepository;
use App\Repositories\TokenRepository;
use App\Repositories\UserRepository;
use App\Services\Jwt\JwtService;
use App\Services\OAuth\OAuthService;
use App\Services\Saml\SamlService;
use App\Services\Storage\StorageService;
use App\Services\Token\TokenService;
use App\Services\Totp\TotpService;

$autoload = dirname(__DIR__) . '/vendor/autoload.php';

if (is_file($autoload)) {
    require_once $autoload;
} else {
    spl_autoload_register(static function (string $class): void {
        $prefix = 'App\\';

        if (!str_starts_with($class, $prefix)) {
            return;
        }

        $file = dirname(__DIR__) . '/app/' . str_replace('\\', '/', substr($class, strlen($prefix))) . '.php';

        if (is_file($file)) {
            require_once $file;
        }
    });
}

$appConfig = App::default();
$oauthConfig = new OAuth();
$storage = new StorageService($appConfig->storagePath);

$clientRepository = new ClientRepository(new Clients());
$userRepository = new UserRepository(new Users());
$tokenRepository = new TokenRepository($storage);
$authCodeRepository = new AuthCodeRepository($storage);

$jwt = new JwtService($clientRepository, $oauthConfig, $appConfig);
$saml = new SamlService();
$totp = new TotpService();
$tokens = new TokenService($tokenRepository, $oauthConfig, $jwt);
$oauth = new OAuthService(
    $clientRepository,
    $userRepository,
    $authCodeRepository,
    $oauthConfig,
    $appConfig,
    $storage,
    $tokens,
    $jwt,
    $saml,
);

$container = new Container();
$container->set(App::class, $appConfig);
$container->set(OAuth::class, $oauthConfig);
$container->set(StorageInterface::class, $storage);
$container->set(ClientRepositoryInterface::class, $clientRepository);
$container->set(UserRepositoryInterface::class, $userRepository);
$container->set(TokenRepositoryInterface::class, $tokenRepository);
$container->set(AuthorizationCodeRepositoryInterface::class, $authCodeRepository);
$container->set(JwtServiceInterface::class, $jwt);
$container->set(SamlServiceInterface::class, $saml);
$container->set(TotpServiceInterface::class, $totp);
$container->set(TokenServiceInterface::class, $tokens);
$container->set(OAuthServiceInterface::class, $oauth);
$container->set(View::class, new View(dirname(__DIR__) . '/app/Views'));

$router = new Router($container);

foreach ([
    AuthorizeController::class,
    TokenController::class,
    UserInfoController::class,
    DeviceController::class,
    RevokeController::class,
    IntrospectController::class,
    WellKnownController::class,
    DebugController::class,
] as $controllerClass) {
    $router->registerController($controllerClass);
}

return new Application($router);
