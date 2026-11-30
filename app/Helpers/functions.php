<?php

declare(strict_types=1);

namespace App\Helpers;

use App\Config\OAuth;
use InvalidArgumentException;

function base64UrlEncode(string $data): string
{
    return rtrim(strtr(base64_encode($data), '+/', '-_'), '=');
}

function base64UrlDecode(string $data): string
{
    $padding = strlen($data) % 4;
    $padded = $padding === 0 ? $data : $data . str_repeat('=', 4 - $padding);
    $decoded = base64_decode(strtr($padded, '-_', '+/'), true);

    if ($decoded === false) {
        throw new InvalidArgumentException('Base64url inválido.');
    }

    return $decoded;
}

function base32Encode(string $data): string
{
    if ($data === '') {
        return '';
    }

    $alphabet = 'ABCDEFGHIJKLMNOPQRSTUVWXYZ234567';
    $unpacked = unpack('C*', $data);

    if ($unpacked === false) {
        throw new InvalidArgumentException('Não foi possível codificar em Base32.');
    }

    $binary = '';

    foreach ($unpacked as $byte) {
        $binary .= str_pad(decbin($byte), 8, '0', STR_PAD_LEFT);
    }

    $result = '';

    foreach (str_split($binary, 5) as $chunk) {
        $result .= $alphabet[bindec(str_pad($chunk, 5, '0'))];
    }

    return $result;
}

function base32Decode(string $data): string
{
    $alphabet = 'ABCDEFGHIJKLMNOPQRSTUVWXYZ234567';
    $normalized = strtoupper(rtrim($data, '='));
    $binary = '';
    $length = strlen($normalized);

    for ($i = 0; $i < $length; $i++) {
        $position = strpos($alphabet, $normalized[$i]);

        if ($position === false) {
            throw new InvalidArgumentException('Base32 inválido.');
        }

        $binary .= str_pad(decbin($position), 5, '0', STR_PAD_LEFT);
    }

    $bytes = [];

    foreach (str_split($binary, 8) as $chunk) {
        if (strlen($chunk) === 8) {
            $bytes[] = bindec($chunk);
        }
    }

    return $bytes === [] ? '' : pack('C*', ...$bytes);
}

function escape(mixed $value): string
{
    return htmlspecialchars((string) $value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

function randomToken(int $bytes = 32): string
{
    if ($bytes < 16) {
        throw new InvalidArgumentException('Token muito curto: use pelo menos 16 bytes.');
    }

    return bin2hex(random_bytes($bytes));
}

function userCode(): string
{
    $alphabet = 'ABCDEFGHJKLMNPQRSTUVWXYZ23456789';
    $code = '';

    for ($i = 0; $i < 8; $i++) {
        $code .= $alphabet[random_int(0, strlen($alphabet) - 1)];
    }

    return substr($code, 0, 4) . '-' . substr($code, 4, 4);
}

/** @return list<string> */
function parseScopes(string $scope): array
{
    return trim($scope)
        |> (static fn(string $value): array => explode(' ', $value))
        |> (static fn(array $parts): array => array_filter(
            $parts,
            static fn(string $part): bool => $part !== '',
        ))
        |> array_values(...);
}

/** @param list<string> $requested @param list<string> $granted */
function isScopeSubset(array $requested, array $granted): bool
{
    return array_diff($requested, $granted) === [];
}

/** @param list<string> $requested @param list<string> $allowed */
function validateScopes(array $requested, array $allowed): bool
{
    return array_diff($requested, $allowed) === [];
}

/** @param list<string> $scopes @return list<string> */
function claimsForScopes(array $scopes, ?OAuth $oauth = null): array
{
    return ($oauth ?? new OAuth())->claimsForScopes($scopes);
}

/**
 * @param array<string, mixed> $user
 * @param list<string> $claims
 * @return array<string, mixed>
 */
function filterUserDataByClaims(array $user, array $claims): array
{
    $data = [];

    foreach ($claims as $claim) {
        if (array_key_exists($claim, $user)) {
            $data[$claim] = $user[$claim];
        }
    }

    return $data;
}

function verifyPkce(?string $verifier, ?string $challenge, string $method): bool
{
    if ($challenge === null || $challenge === '') {
        return true;
    }

    if ($verifier === null || $verifier === '') {
        return false;
    }

    return match ($method) {
        'plain' => hash_equals($challenge, $verifier),
        'S256' => hash_equals($challenge, base64UrlEncode(hash('sha256', $verifier, true))),
        default => false,
    };
}
