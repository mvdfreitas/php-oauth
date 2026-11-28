<?php

declare(strict_types=1);

use App\Controllers\Auth\AuthorizeController;
use App\Controllers\Auth\DeviceVerifyController;
use App\Controllers\Debug\DebugController;
use App\Core\Router;

return static function (Router $router): void {
    foreach ([
        AuthorizeController::class,
        DeviceVerifyController::class,
        DebugController::class,
    ] as $controller) {
        $router->registerController($controller);
    }
};
