<?php

declare(strict_types=1);

namespace App\Client\ValueObjects;

final readonly class ClientMessage
{
    public const SUCCESS = 'sucesso';
    public const ERROR = 'erro';

    public function __construct(
        public string $type,
        public string $message,
    ) {
    }

    public static function success(string $message): self
    {
        return new self(self::SUCCESS, $message);
    }

    public static function error(string $message): self
    {
        return new self(self::ERROR, $message);
    }
}
