<?php

declare(strict_types=1);

namespace App\Enums;

use InvalidArgumentException;

enum ErrorCode: string
{
    case INVALID_REQUEST = 'invalid_request';
    case INVALID_CLIENT = 'invalid_client';
    case INVALID_GRANT = 'invalid_grant';
    case INVALID_REDIRECT_URI = 'invalid_redirect_uri';
    case UNAUTHORIZED_CLIENT = 'unauthorized_client';
    case UNSUPPORTED_GRANT_TYPE = 'unsupported_grant_type';
    case UNSUPPORTED_RESPONSE_TYPE = 'unsupported_response_type';
    case INVALID_SCOPE = 'invalid_scope';
    case INVALID_TARGET = 'invalid_target';
    case ACCESS_DENIED = 'access_denied';
    case INTERACTION_REQUIRED = 'interaction_required';
    case CONSENT_REQUIRED = 'consent_required';
    case SERVER_ERROR = 'server_error';
    case TEMPORARILY_UNAVAILABLE = 'temporarily_unavailable';
    case INVALID_TOKEN = 'invalid_token';
    case INSUFFICIENT_SCOPE = 'insufficient_scope';
    case EXPIRED_TOKEN = 'expired_token';
    case TOKEN_EXPIRED = 'token_expired';
    case AUTHORIZATION_PENDING = 'authorization_pending';
    case SLOW_DOWN = 'slow_down';
    case USER_NOT_FOUND = 'user_not_found';

    public static function normalize(string $value): self
    {
        $normalized = strtolower(trim($value));

        foreach (self::cases() as $case) {
            if (strtolower($case->value) === $normalized) {
                return $case;
            }
        }

        throw new InvalidArgumentException(sprintf('Código de erro inválido: %s', $value));
    }
}
