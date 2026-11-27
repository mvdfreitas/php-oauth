<?php

declare(strict_types=1);

namespace App\Config;

final readonly class App
{
    public const BASE_URL = 'http://localhost:8000';
    public const ENDPOINT_SCRIPT = 'oauth2_complete.php';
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
        return new self(
            storagePath: sys_get_temp_dir() . '/oauth2_storage_' . (string) getenv('USER') . '.json',
        );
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
