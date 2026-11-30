<?php

declare(strict_types=1);

use App\Core\Application;
use App\Core\Request;

/** @var Application $app */
$app = require dirname(__DIR__) . '/bootstrap/client.php';

$request = Request::fromGlobals();
$path = (string) (parse_url($request->uri(), PHP_URL_PATH) ?? '/');

$route = match (true) {
    $path === '/' || str_ends_with($path, '/index.php') || str_ends_with($path, '/oauth2_client.php') => '/',
    str_ends_with($path, '/callback.php') => '/callback',
    default => $path,
};

$app->run($request->withUri($route));
