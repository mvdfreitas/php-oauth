<?php

declare(strict_types=1);

namespace App\Core;

use InvalidArgumentException;

final readonly class Response
{
    public function __construct(
        private string $body = '',
        private int $status = 200,
        private array $headers = [],
    ) {
        if ($status < 100 || $status > 599) {
            throw new InvalidArgumentException(sprintf('Status HTTP inválido: %d', $status));
        }
    }

    public static function json(mixed $data, int $status = 200, array $headers = []): self
    {
        return new self(
            body: json_encode($data, JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE),
            status: $status,
            headers: array_merge(['Content-Type' => 'application/json; charset=utf-8'], $headers),
        );
    }

    public static function html(string $html, int $status = 200, array $headers = []): self
    {
        return new self($html, $status, array_merge(['Content-Type' => 'text/html; charset=utf-8'], $headers));
    }

    public static function text(string $text, int $status = 200, array $headers = []): self
    {
        return new self($text, $status, array_merge(['Content-Type' => 'text/plain; charset=utf-8'], $headers));
    }

    public static function redirect(string $location, int $status = 302): self
    {
        return new self('', $status, ['Location' => $location]);
    }

    public static function noContent(): self
    {
        return new self('', 204);
    }

    public function withHeader(string $name, string $value): self
    {
        $headers = $this->headers;
        $headers[$name] = $value;

        return new self($this->body, $this->status, $headers);
    }

    public function body(): string
    {
        return $this->body;
    }

    public function status(): int
    {
        return $this->status;
    }

    public function headers(): array
    {
        return $this->headers;
    }

    public function send(): void
    {
        if (headers_sent()) {
            throw new InvalidArgumentException('Não é possível enviar headers após output.');
        }

        http_response_code($this->status);

        foreach ($this->headers as $name => $value) {
            if (preg_match('/[\r\n]/', (string) $name . (string) $value) === 1) {
                throw new InvalidArgumentException('Header HTTP inválido.');
            }

            header(sprintf('%s: %s', $name, $value));
        }

        echo $this->body;
    }
}
