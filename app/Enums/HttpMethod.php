<?php

declare(strict_types=1);

namespace App\Enums;

use InvalidArgumentException;

enum HttpMethod: string
{
    case GET = 'GET';
    case POST = 'POST';
    case PUT = 'PUT';
    case PATCH = 'PATCH';
    case DELETE = 'DELETE';
    case HEAD = 'HEAD';
    case OPTIONS = 'OPTIONS';

    public static function normalize(string $method): self
    {
        return self::tryFrom(strtoupper(trim($method)))
            ?? throw new InvalidArgumentException(sprintf('Método HTTP inválido: %s', $method));
    }
}
