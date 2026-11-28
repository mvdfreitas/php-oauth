<?php

declare(strict_types=1);

namespace App\Services\OAuth;

use App\Enums\ErrorCode;
use RuntimeException;

final class OAuthException extends RuntimeException
{
    public function __construct(
        public readonly ErrorCode $errorCode,
        public readonly string $description = '',
        public readonly int $status = 400,
    ) {
        parent::__construct($description !== '' ? $description : $errorCode->value);
    }

    public static function invalidRequest(string $description = ''): self
    {
        return new self(ErrorCode::INVALID_REQUEST, $description);
    }

    public static function invalidClient(string $description = '', int $status = 401): self
    {
        return new self(ErrorCode::INVALID_CLIENT, $description, $status);
    }

    public static function invalidGrant(string $description = '', int $status = 400): self
    {
        return new self(ErrorCode::INVALID_GRANT, $description, $status);
    }

    public static function invalidScope(string $description = ''): self
    {
        return new self(ErrorCode::INVALID_SCOPE, $description);
    }

    public static function invalidTarget(string $description = ''): self
    {
        return new self(ErrorCode::INVALID_TARGET, $description);
    }

    public static function unsupportedGrantType(string $description = ''): self
    {
        return new self(ErrorCode::UNSUPPORTED_GRANT_TYPE, $description);
    }

    public static function invalidToken(string $description = '', int $status = 401): self
    {
        return new self(ErrorCode::INVALID_TOKEN, $description, $status);
    }

    public static function expiredToken(string $description = ''): self
    {
        return new self(ErrorCode::EXPIRED_TOKEN, $description);
    }

    public static function accessDenied(string $description = ''): self
    {
        return new self(ErrorCode::ACCESS_DENIED, $description);
    }

    public static function authorizationPending(string $description = ''): self
    {
        return new self(ErrorCode::AUTHORIZATION_PENDING, $description);
    }

    public static function slowDown(string $description = ''): self
    {
        return new self(ErrorCode::SLOW_DOWN, $description);
    }

    public static function userNotFound(string $description = ''): self
    {
        return new self(ErrorCode::USER_NOT_FOUND, $description, 401);
    }
}
