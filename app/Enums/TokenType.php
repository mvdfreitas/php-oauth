<?php

declare(strict_types=1);

namespace App\Enums;

use InvalidArgumentException;

enum TokenType: string
{
    case BEARER = 'Bearer';
    case ACCESS_TOKEN = 'access_token';
    case REFRESH_TOKEN = 'refresh_token';
    case ID_TOKEN = 'id_token';
    case DEVICE_CODE = 'device_code';
    case USER_CODE = 'user_code';
    case URN_ACCESS_TOKEN = 'urn:ietf:params:oauth:token-type:access_token';
    case URN_REFRESH_TOKEN = 'urn:ietf:params:oauth:token-type:refresh_token';
    case CLIENT_ASSERTION_JWT = 'urn:ietf:params:oauth:client-assertion-type:jwt-bearer';
    case CLIENT_ASSERTION_SAML2 = 'urn:ietf:params:oauth:client-assertion-type:saml2-bearer';

    public static function normalize(string $value): self
    {
        $normalized = strtolower(trim($value));

        foreach (self::cases() as $case) {
            if (strtolower($case->value) === $normalized) {
                return $case;
            }
        }

        throw new InvalidArgumentException(sprintf('Token type inválido: %s', $value));
    }
}
