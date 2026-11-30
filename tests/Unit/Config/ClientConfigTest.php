<?php

declare(strict_types=1);

namespace Tests\Unit\Config;

use App\Client\Config\ClientConfig;
use PHPUnit\Framework\TestCase;

final class ClientConfigTest extends TestCase
{
    public function testServerOriginKeepsSchemeHostAndPort(): void
    {
        $config = new ClientConfig(serverUrl: 'http://127.0.0.1:8100/base');

        self::assertSame('http://127.0.0.1:8100', $config->serverOrigin());
    }

    public function testServerOriginFallsBackToDefaultWhenUrlIsInvalid(): void
    {
        $config = new ClientConfig(serverUrl: 'not-a-url');

        self::assertSame('http://localhost', $config->serverOrigin());
    }
}
