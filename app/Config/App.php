<?php

declare(strict_types=1);

namespace App\Config;

final readonly class App
{
    public const BASE_URL = 'http://localhost:8000';
    public const ENDPOINT_SCRIPT = 'oauth2_complete.php';
    public const STORAGE_FILE = 'oauth2_storage.json';
    public const TOTP_ISSUER = 'php-oauth';

    public function __construct(
        public string $storagePath,
        public string $baseUrl = self::BASE_URL,
        public string $endpointScript = self::ENDPOINT_SCRIPT,
        public string $totpIssuer = self::TOTP_ISSUER,
    ) {
    }

    public static function default(): self
    {
        return new self(storagePath: self::storagePath());
    }

    public static function storagePath(): string
    {
        $configured = getenv('OAUTH_STORAGE_PATH');

        if (is_string($configured) && $configured !== '') {
            return $configured;
        }

        return dirname(__DIR__, 2) . '/storage/' . self::STORAGE_FILE;
    }

    public function endpoint(string $action): string
    {
        return sprintf(
            '%s/%s?action=%s',
            rtrim($this->baseUrl, '/'),
            $this->endpointScript,
            rawurlencode($action),
        );
    }
}
