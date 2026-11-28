<?php

declare(strict_types=1);

use App\Core\Application;
use App\Core\Request;

/** @var Application $app */
$app = require dirname(__DIR__) . '/bootstrap/app.php';

$app->run(Request::fromGlobals());
