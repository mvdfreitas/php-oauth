<?php

declare(strict_types=1);

namespace App\Client\Config;

final readonly class ClientConfig
{
    public const DEFAULT_SERVER_URL = 'http://localhost:8000';
    public const DEFAULT_CLIENT_URL = 'http://localhost:8001';
    public const DEFAULT_CLIENT_ID = 'cliente_teste';
    public const DEFAULT_CLIENT_SECRET = 'senha_secreta_123';
    public const DEFAULT_JWT_SECRET = 'segredo_jwt_local_dev_1234567890';
    public const DEFAULT_ENDPOINT_SCRIPT = 'oauth2_complete.php';

    public function __construct(
        public string $serverUrl = self::DEFAULT_SERVER_URL,
        public string $clientUrl = self::DEFAULT_CLIENT_URL,
        public string $clientId = self::DEFAULT_CLIENT_ID,
        public string $clientSecret = self::DEFAULT_CLIENT_SECRET,
        public string $jwtSecret = self::DEFAULT_JWT_SECRET,
        public string $endpointScript = self::DEFAULT_ENDPOINT_SCRIPT,
    ) {
    }

    public static function fromEnvironment(): self
    {
        return new self(
            serverUrl: self::environment('OAUTH_SERVER_URL', self::DEFAULT_SERVER_URL),
            clientUrl: self::environment('OAUTH_CLIENT_URL', self::DEFAULT_CLIENT_URL),
            clientId: self::environment('OAUTH_CLIENT_ID', self::DEFAULT_CLIENT_ID),
            clientSecret: self::environment('OAUTH_CLIENT_SECRET', self::DEFAULT_CLIENT_SECRET),
            jwtSecret: self::environment('OAUTH_JWT_SECRET', self::DEFAULT_JWT_SECRET),
        );
    }

    public function endpoint(string $action): string
    {
        return sprintf(
            '%s/%s?action=%s',
            rtrim($this->serverUrl, '/'),
            $this->endpointScript,
            rawurlencode($action),
        );
    }

    /** @param array<string, string|int> $parameters */
    public function authorizeUrl(array $parameters): string
    {
        return $this->endpoint('authorize') . '&' . http_build_query($parameters);
    }

    public function serverOrigin(): string
    {
        $parts = parse_url($this->serverUrl);
        $scheme = is_array($parts) ? ($parts['scheme'] ?? null) : null;
        $host = is_array($parts) ? ($parts['host'] ?? null) : null;
        $port = is_array($parts) ? ($parts['port'] ?? null) : null;

        return sprintf(
            '%s://%s%s',
            is_string($scheme) && $scheme !== '' ? $scheme : 'http',
            is_string($host) && $host !== '' ? $host : 'localhost',
            is_int($port) ? ':' . $port : '',
        );
    }

    public function redirectUri(): string
    {
        return rtrim($this->clientUrl, '/') . '/oauth2_client.php';
    }

    public function simpleRedirectUri(): string
    {
        return rtrim($this->clientUrl, '/') . '/callback.php';
    }

    public function selfUrl(string $path = '/oauth2_client.php'): string
    {
        return rtrim($this->clientUrl, '/') . '/' . ltrim($path, '/');
    }

    private static function environment(string $name, string $default): string
    {
        $value = getenv($name);

        return is_string($value) && $value !== '' ? $value : $default;
    }
}
