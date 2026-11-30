<?php

declare(strict_types=1);

use App\Core\Application;
use App\Core\Request;
use App\Core\Response;

/** @var Application $app */
$app = require dirname(__DIR__) . '/bootstrap/app.php';

$request = Request::fromGlobals();
$input = $request->input('action');
$action = strtolower(is_string($input) && $input !== '' ? $input : 'debug');

if ($action === 'clear_storage') {
    Response::json([
        'error' => 'forbidden',
        'error_description' => 'clear_storage desabilitado no novo endpoint.',
    ], 403)->send();

    return;
}

$paths = [
    'authorize' => '/authorize',
    'token' => '/token',
    'userinfo' => '/userinfo',
    'revoke' => '/revoke',
    'introspect' => '/introspect',
    'well-known' => '/.well-known/openid-configuration',
    'device_code' => '/device',
    'device' => '/device/verify',
    'debug' => '/debug',
];

$app->run($request->withUri($paths[$action] ?? '/debug'));
