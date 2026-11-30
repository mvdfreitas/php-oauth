<?php

declare(strict_types=1);

namespace App\Client\Session;

use App\Client\ValueObjects\ClientMessage;

final class ClientSession
{
    private const FLASH_KEY = 'client_flash';

    public function __construct()
    {
        if (session_status() === PHP_SESSION_NONE) {
            session_start();
        }
    }

    public function get(string $key, mixed $default = null): mixed
    {
        return $_SESSION[$key] ?? $default;
    }

    public function set(string $key, mixed $value): void
    {
        $_SESSION[$key] = $value;
    }

    public function string(string $key): ?string
    {
        $value = $this->get($key);

        return is_string($value) && $value !== '' ? $value : null;
    }

    /** @return array<string, mixed> */
    public function array(string $key): array
    {
        $value = $this->get($key);

        return is_array($value) ? $value : [];
    }

    public function forget(string ...$keys): void
    {
        foreach ($keys as $key) {
            unset($_SESSION[$key]);
        }
    }

    public function flash(ClientMessage $message): void
    {
        $this->set(self::FLASH_KEY, ['type' => $message->type, 'message' => $message->message]);
    }

    public function pullFlash(): ?ClientMessage
    {
        $flash = $this->array(self::FLASH_KEY);
        $this->forget(self::FLASH_KEY);

        $type = $flash['type'] ?? null;
        $message = $flash['message'] ?? null;

        if (!is_string($type) || !is_string($message)) {
            return null;
        }

        return new ClientMessage($type, $message);
    }

    public function destroy(): void
    {
        $_SESSION = [];
        session_destroy();
    }
}
