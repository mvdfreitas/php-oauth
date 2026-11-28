<?php

declare(strict_types=1);

namespace App\Services\Jwt;

use App\Config\App;
use App\Config\OAuth;
use App\Contracts\ClientRepositoryInterface;
use App\Contracts\JwtServiceInterface;
use App\Enums\ErrorCode;
use InvalidArgumentException;
use RuntimeException;

use function App\Helpers\base64UrlDecode;
use function App\Helpers\base64UrlEncode;

final readonly class JwtService implements JwtServiceInterface
{
    public function __construct(
        private ClientRepositoryInterface $clients,
        private OAuth $oauth,
        private App $app,
    ) {
    }

    public function sign(array $payload, string $clientId, string $algorithm = 'HS256'): string
    {
        $client = $this->clients->find($clientId);

        if ($client === null) {
            throw new InvalidArgumentException(sprintf('Cliente JWT desconhecido: %s', $clientId));
        }

        return $this->encode($payload, $algorithm, $this->keyFor($client), $client);
    }

    public function verify(string $jwt, ?string $clientId = null): array
    {
        $parts = explode('.', $jwt);

        if (count($parts) !== 3) {
            return $this->invalid(ErrorCode::INVALID_TOKEN);
        }

        [$headerEncoded, $payloadEncoded, $signatureEncoded] = $parts;
        $header = $this->decodeSegment($headerEncoded);

        if ($header === null || !isset($header['alg']) || !is_string($header['alg'])) {
            return $this->invalid(ErrorCode::INVALID_TOKEN);
        }

        $algorithm = $header['alg'];

        if ($algorithm === 'none') {
            return $this->invalid(ErrorCode::INVALID_REQUEST);
        }

        $payload = $this->decodeSegment($payloadEncoded);

        if ($payload === null) {
            return $this->invalid(ErrorCode::INVALID_TOKEN);
        }

        $clientId ??= $this->clientIdFromPayload($payload);

        if ($clientId === null || $this->clients->find($clientId) === null) {
            return $this->invalid(ErrorCode::INVALID_CLIENT);
        }

        try {
            $signature = base64UrlDecode($signatureEncoded);
        } catch (InvalidArgumentException) {
            return $this->invalid(ErrorCode::INVALID_TOKEN);
        }

        if (!$this->verifySignature($headerEncoded . '.' . $payloadEncoded, $signature, $clientId, $algorithm, $payload)) {
            return $this->invalid(ErrorCode::INVALID_TOKEN);
        }

        $now = time();

        if (isset($payload['exp']) && is_numeric($payload['exp']) && (int) $payload['exp'] < $now) {
            return $this->invalid(ErrorCode::TOKEN_EXPIRED);
        }

        if (isset($payload['nbf']) && is_numeric($payload['nbf']) && (int) $payload['nbf'] > $now) {
            return $this->invalid(ErrorCode::INVALID_TOKEN);
        }

        if (isset($payload['iat']) && is_numeric($payload['iat']) && (int) $payload['iat'] > $now + 60) {
            return $this->invalid(ErrorCode::INVALID_TOKEN);
        }

        return ['valid' => true, 'payload' => $payload, 'client_id' => $clientId];
    }

    public function idToken(string $username, string $clientId, ?string $nonce = null): string
    {
        $now = time();
        $payload = [
            'iss' => $this->app->baseUrl,
            'sub' => $username,
            'aud' => $clientId,
            'exp' => $now + $this->oauth->accessTokenTtl,
            'iat' => $now,
            'auth_time' => $now,
        ];

        if ($nonce !== null && $nonce !== '') {
            $payload['nonce'] = $nonce;
        }

        return $this->encode($payload, 'HS256', $this->oauth->jwtSecret);
    }

    /** @param array<string, mixed> $payload @return array<string, mixed>|null */
    private function decodeSegment(string $segment): ?array
    {
        try {
            $decoded = base64UrlDecode($segment);
        } catch (InvalidArgumentException) {
            return null;
        }

        $value = json_decode($decoded, true);

        return is_array($value) ? $value : null;
    }

    /** @param array<string, mixed> $payload */
    private function clientIdFromPayload(array $payload): ?string
    {
        foreach (['iss', 'aud'] as $claim) {
            $value = $payload[$claim] ?? null;

            if (is_string($value) && $this->clients->find($value) !== null) {
                return $value;
            }

            if (is_array($value)) {
                foreach ($value as $candidate) {
                    if (is_string($candidate) && $this->clients->find($candidate) !== null) {
                        return $candidate;
                    }
                }
            }
        }

        return null;
    }

    /** @param array<string, mixed> $client */
    private function keyFor(array $client): string
    {
        $secret = $client['client_secret'] ?? null;

        return is_string($secret) && $secret !== '' ? $secret : $this->oauth->jwtSecret;
    }

    /**
     * @param array<string, mixed> $payload
     * @param array<string, mixed>|null $client
     */
    private function encode(array $payload, string $algorithm, string $key, ?array $client = null): string
    {
        $segments = [
            base64UrlEncode(json_encode(['typ' => 'JWT', 'alg' => $algorithm], JSON_THROW_ON_ERROR)),
            base64UrlEncode(json_encode($payload, JSON_THROW_ON_ERROR)),
        ];
        $signingInput = implode('.', $segments);

        $signature = match ($algorithm) {
            'HS256' => hash_hmac('sha256', $signingInput, $key, true),
            'RS256' => $this->rsaSignature($signingInput, $client),
            default => throw new InvalidArgumentException(sprintf('Algoritmo JWT não suportado: %s', $algorithm)),
        };

        return $signingInput . '.' . base64UrlEncode($signature);
    }

    /** @param array<string, mixed>|null $client */
    private function rsaSignature(string $data, ?array $client): string
    {
        $privateKeyPem = $client['jwt_private_key'] ?? null;
        $privateKey = is_string($privateKeyPem) ? openssl_pkey_get_private($privateKeyPem) : false;

        if ($privateKey === false) {
            throw new InvalidArgumentException('Chave privada RS256 não configurada.');
        }

        if (!openssl_sign($data, $signature, $privateKey, OPENSSL_ALGO_SHA256)) {
            throw new RuntimeException('Não foi possível assinar o JWT com RS256.');
        }

        return $signature;
    }

    /** @param array<string, mixed> $payload */
    private function verifySignature(
        string $data,
        string $signature,
        string $clientId,
        string $algorithm,
        array $payload,
    ): bool {
        $client = $this->clients->find($clientId);

        if ($client === null) {
            return false;
        }

        return match ($algorithm) {
            'HS256' => $this->verifyHmac($data, $signature, $client, $payload),
            'RS256' => $this->verifyRsa($data, $signature, $client),
            default => false,
        };
    }

    /**
     * @param array<string, mixed> $client
     * @param array<string, mixed> $payload
     */
    private function verifyHmac(string $data, string $signature, array $client, array $payload): bool
    {
        $keys = [];
        $secret = $client['client_secret'] ?? null;

        if (is_string($secret) && $secret !== '') {
            $keys[] = $secret;
        }

        if (($payload['iss'] ?? null) === $this->app->baseUrl) {
            $keys[] = $this->oauth->jwtSecret;
        }

        foreach ($keys as $key) {
            if (hash_equals(hash_hmac('sha256', $data, $key, true), $signature)) {
                return true;
            }
        }

        return false;
    }

    /** @param array<string, mixed> $client */
    private function verifyRsa(string $data, string $signature, array $client): bool
    {
        $publicKeyPem = $client['jwt_public_key'] ?? null;
        $publicKey = is_string($publicKeyPem) ? openssl_pkey_get_public($publicKeyPem) : false;

        if ($publicKey === false) {
            return false;
        }

        return openssl_verify($data, $signature, $publicKey, OPENSSL_ALGO_SHA256) === 1;
    }

    /** @return array{valid: false, error: string} */
    private function invalid(ErrorCode $error): array
    {
        return ['valid' => false, 'error' => $error->value];
    }
}
