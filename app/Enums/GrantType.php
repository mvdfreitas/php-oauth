<?php

declare(strict_types=1);

namespace App\Enums;

use InvalidArgumentException;

enum GrantType: string
{
    case AUTHORIZATION_CODE = 'authorization_code';
    case REFRESH_TOKEN = 'refresh_token';
    case IMPLICIT = 'implicit';
    case PASSWORD = 'password';
    case CLIENT_CREDENTIALS = 'client_credentials';
    case JWT_BEARER = 'urn:ietf:params:oauth:grant-type:jwt-bearer';
    case SAML2_BEARER = 'urn:ietf:params:oauth:grant-type:saml2-bearer';
    case DEVICE_CODE = 'urn:ietf:params:oauth:grant-type:device_code';
    case DEVICE_CODE_ALIAS = 'device_code';
    case TOKEN_EXCHANGE = 'urn:ietf:params:oauth:grant-type:token-exchange';

    /** Uso interno do token exchange; nunca recebido na requisição. */
    case TOKEN_EXCHANGE_OPAQUE = 'token_exchange_opaque';

    public static function normalize(string $value): self
    {
        $normalized = strtolower(trim($value));

        foreach (self::cases() as $case) {
            if (strtolower($case->value) === $normalized) {
                return $case;
            }
        }

        throw new InvalidArgumentException(sprintf('Grant type inválido: %s', $value));
    }
}
