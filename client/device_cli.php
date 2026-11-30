<?php

declare(strict_types=1);

use App\Client\Commands\DeviceFlowCommand;
use App\Client\Config\ClientConfig;
use App\Client\Http\HttpClient;

require dirname(__DIR__) . '/bootstrap/autoload.php';

exit((new DeviceFlowCommand(ClientConfig::fromEnvironment(), new HttpClient()))->run());
