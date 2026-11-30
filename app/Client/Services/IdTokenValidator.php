<?php

declare(strict_types=1);

namespace App\Client\Services;

use App\Client\Config\ClientConfig;
use App\Client\ValueObjects\IdTokenValidation;

use function App\Helpers\base64UrlDecode;
use function App\Helpers\base64UrlEncode;

final readonly class IdTokenValidator
{
    public function __construct(private ClientConfig $config)
    {
    }

    public function validate(string $jwt, ?string $expectedNonce = null): IdTokenValidation
    {
        $parts = explode('.', $jwt);

        if (count($parts) !== 3) {
            return new IdTokenValidation(false, 'Formato JWT inválido');
        }

        [$headerEncoded, $payloadEncoded, $signature] = $parts;

        try {
            $header = json_decode(base64UrlDecode($headerEncoded), true);
            $payload = json_decode(base64UrlDecode($payloadEncoded), true);
        } catch (\InvalidArgumentException) {
            return new IdTokenValidation(false, 'JWT inválido');
        }

        if (!is_array($header) || ($header['alg'] ?? null) !== 'HS256') {
            return new IdTokenValidation(false, 'Algoritmo não suportado (esperado HS256)');
        }

        if (!is_array($payload)) {
            return new IdTokenValidation(false, 'Payload inválido');
        }

        $expectedSignature = base64UrlEncode(
            hash_hmac('sha256', $headerEncoded . '.' . $payloadEncoded, $this->config->jwtSecret, true),
        );

        if (!hash_equals($expectedSignature, $signature)) {
            return new IdTokenValidation(false, 'Assinatura inválida');
        }

        $expiration = $payload['exp'] ?? null;

        if (!is_numeric($expiration) || (int) $expiration < time()) {
            return new IdTokenValidation(false, 'id_token expirado', $payload);
        }

        if (($payload['iss'] ?? null) !== rtrim($this->config->serverUrl, '/')) {
            return new IdTokenValidation(false, 'Issuer (iss) inválido', $payload);
        }

        $audience = $payload['aud'] ?? null;
        $audiences = is_array($audience) ? $audience : [$audience];

        if (!in_array($this->config->clientId, $audiences, true)) {
            return new IdTokenValidation(false, 'Audience (aud) inválida', $payload);
        }

        if ($expectedNonce !== null && ($payload['nonce'] ?? null) !== $expectedNonce) {
            return new IdTokenValidation(false, 'Nonce não confere', $payload);
        }

        return new IdTokenValidation(true, null, $payload);
    }
}
