<?php

declare(strict_types=1);

namespace App\Client\Http;

final readonly class HttpResponse
{
    /** @param array<string, mixed>|null $data */
    public function __construct(
        public int $status,
        public string $body,
        public ?array $data = null,
    ) {
    }

    public function isSuccessful(): bool
    {
        return $this->status >= 200 && $this->status < 300;
    }

    public function errorDescription(): string
    {
        $data = $this->data ?? [];
        $description = $data['error_description'] ?? $data['error'] ?? null;

        return is_string($description) && $description !== '' ? $description : 'desconhecido';
    }
}
