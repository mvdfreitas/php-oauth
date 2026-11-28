<?php

declare(strict_types=1);

use App\Controllers\Auth\DeviceController;
use App\Controllers\Auth\IntrospectController;
use App\Controllers\Auth\RevokeController;
use App\Controllers\Auth\TokenController;
use App\Controllers\Auth\UserInfoController;
use App\Controllers\Discovery\WellKnownController;
use App\Core\Router;

return static function (Router $router): void {
    foreach ([
        TokenController::class,
        UserInfoController::class,
        DeviceController::class,
        RevokeController::class,
        IntrospectController::class,
        WellKnownController::class,
    ] as $controller) {
        $router->registerController($controller);
    }
};
