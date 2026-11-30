<?php

declare(strict_types=1);

namespace Tests\Support;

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
use App\Core\Application;
use App\Core\Container;
use App\Core\Router;
use App\Core\View;
use App\Middleware\OAuthCacheControlMiddleware;
use App\Middleware\SecurityHeadersMiddleware;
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
use RuntimeException;

require_once dirname(__DIR__, 2) . '/bootstrap/autoload.php';

final readonly class AppFactory
{
    public static function create(
        string $storagePath,
        ?App $appConfig = null,
        ?OAuth $oauthConfig = null,
        ?Clients $clients = null,
        ?Users $users = null,
    ): Container {
        $appConfig ??= new App($storagePath);
        $storagePath = $appConfig->storagePath;
        $oauthConfig ??= new OAuth();
        $clients ??= Clients::forDevelopment();
        $users ??= new Users();

        $storage = new StorageService($storagePath);
        $clientRepository = new ClientRepository($clients);
        $userRepository = new UserRepository($users);
        $tokenRepository = new TokenRepository($storage);
        $authCodeRepository = new AuthCodeRepository($storage);
        $jwt = new JwtService($clientRepository, $oauthConfig, $appConfig);
        $saml = new SamlService();
        $totp = new TotpService($appConfig->totpIssuer);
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
        $container->set(View::class, new View(dirname(__DIR__, 2) . '/app/Views'));

        $router = new Router($container);
        $router->middleware(new SecurityHeadersMiddleware());
        $router->middleware(new OAuthCacheControlMiddleware());

        foreach (['routes/api.php', 'routes/web.php'] as $routes) {
            $register = require dirname(__DIR__, 2) . '/' . $routes;

            if (!is_callable($register)) {
                throw new RuntimeException(sprintf('Arquivo de rotas inválido: %s', $routes));
            }

            $register($router);
        }

        $container->set(Application::class, new Application($router));

        return $container;
    }
}
