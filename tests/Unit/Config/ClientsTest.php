<?php

declare(strict_types=1);

namespace Tests\Unit\Config;

use App\Config\Clients;
use PHPUnit\Framework\TestCase;

final class ClientsTest extends TestCase
{
    public function testDevelopmentClientsTrustTheTestSamlKey(): void
    {
        $client = Clients::forDevelopment()->find('cliente_saml');

        if (!is_array($client)) {
            self::fail('Cliente SAML não encontrado.');
        }

        $trust = $client['saml_trust'] ?? null;

        if (!is_array($trust)) {
            self::fail('saml_trust não configurado.');
        }

        $keys = $trust['keys'] ?? null;

        if (!is_array($keys)) {
            self::fail('Chaves SAML não configuradas.');
        }

        $publicKey = $keys['public_key_pem'] ?? null;

        if (!is_string($publicKey)) {
            self::fail('Chave pública SAML não configurada.');
        }

        self::assertStringContainsString('BEGIN PUBLIC KEY', $publicKey);
    }
}
