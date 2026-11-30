<?php

declare(strict_types=1);

use App\Client\Controllers\CallbackController;
use App\Client\Controllers\ClientController;
use App\Core\Router;

return static function (Router $router): void {
    $router->registerController(ClientController::class);
    $router->registerController(CallbackController::class);
};
