<?php

declare(strict_types=1);

namespace App\Enums;

use InvalidArgumentException;

enum ResponseType: string
{
    case CODE = 'code';
    case TOKEN = 'token';
    case ID_TOKEN = 'id_token';
    case ID_TOKEN_TOKEN = 'id_token token';
    case CODE_TOKEN = 'code token';
    case CODE_ID_TOKEN = 'code id_token';
    case CODE_ID_TOKEN_TOKEN = 'code id_token token';

    public static function normalize(string $value): self
    {
        $normalized = strtolower(trim($value));

        foreach (self::cases() as $case) {
            if (strtolower($case->value) === $normalized) {
                return $case;
            }
        }

        throw new InvalidArgumentException(sprintf('Response type inválido: %s', $value));
    }

    public function includesCode(): bool
    {
        return str_contains($this->value, 'code');
    }

    public function includesIdToken(): bool
    {
        return str_contains($this->value, 'id_token');
    }

    public function includesAccessToken(): bool
    {
        return match ($this) {
            self::TOKEN, self::CODE_TOKEN, self::ID_TOKEN_TOKEN, self::CODE_ID_TOKEN_TOKEN => true,
            default => false,
        };
    }
}
