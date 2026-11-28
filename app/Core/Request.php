<?php

declare(strict_types=1);

namespace App\Core;

final readonly class Request
{
    public function __construct(
        private string $method = 'GET',
        private string $uri = '/',
        private array $query = [],
        private array $body = [],
        private array $cookies = [],
        private array $files = [],
        private array $server = [],
    ) {
    }

    public static function fromGlobals(): self
    {
        $server = $_SERVER;
        $body = $_POST;
        $rawBody = file_get_contents('php://input');

        if (is_string($rawBody) && $rawBody !== '' && self::isJsonContentType($server)) {
            $decoded = json_decode($rawBody, true);
            if (is_array($decoded)) {
                $body = $decoded;
            }
        }

        return new self(
            method: strtoupper((string) ($server['REQUEST_METHOD'] ?? 'GET')),
            uri: (string) ($server['REQUEST_URI'] ?? '/'),
            query: $_GET,
            body: $body,
            cookies: $_COOKIE,
            files: $_FILES,
            server: $server,
        );
    }

    public function withUri(string $uri): self
    {
        return new self(
            $this->method,
            $uri,
            $this->query,
            $this->body,
            $this->cookies,
            $this->files,
            $this->server,
        );
    }

    public function method(): string
    {
        return $this->method;
    }

    public function uri(): string
    {
        return $this->uri;
    }

    public function path(): string
    {
        $path = parse_url($this->uri, PHP_URL_PATH);
        $path = is_string($path) && $path !== '' ? $path : '/';

        return $path === '/' ? '/' : rtrim($path, '/');
    }

    public function query(string $key, mixed $default = null): mixed
    {
        return $this->query[$key] ?? $default;
    }

    public function input(string $key, mixed $default = null): mixed
    {
        return $this->body[$key] ?? $this->query[$key] ?? $default;
    }

    public function all(): array
    {
        return array_replace($this->query, $this->body);
    }

    public function header(string $name, ?string $default = null): ?string
    {
        $normalized = str_replace('-', '_', strtolower($name));
        $key = match ($normalized) {
            'content_type' => 'CONTENT_TYPE',
            'content_length' => 'CONTENT_LENGTH',
            default => 'HTTP_' . strtoupper($normalized),
        };
        $value = $this->server[$key] ?? null;

        return is_string($value) ? $value : $default;
    }

    public function bearerToken(): ?string
    {
        $header = $this->header('Authorization');

        if ($header === null || preg_match('/^Bearer\s+(.+)$/i', $header, $matches) !== 1) {
            return null;
        }

        return trim($matches[1]);
    }

    public function isMethod(string $method): bool
    {
        return $this->method === strtoupper($method);
    }

    private static function isJsonContentType(array $server): bool
    {
        $contentType = (string) ($server['CONTENT_TYPE'] ?? $server['HTTP_CONTENT_TYPE'] ?? '');

        return str_contains(strtolower($contentType), 'application/json');
    }
}
