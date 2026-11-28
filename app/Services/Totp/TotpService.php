<?php

declare(strict_types=1);

namespace App\Services\Totp;

use App\Config\App;
use App\Contracts\TotpServiceInterface;

use function App\Helpers\base32Decode;
use function App\Helpers\base32Encode;

final readonly class TotpService implements TotpServiceInterface
{
    private const PERIOD = 30;
    private const DIGITS = 6;
    private const SECRET_BYTES = 20;

    public function __construct(private string $issuer = App::TOTP_ISSUER)
    {
    }

    public function generateSecret(): string
    {
        return base32Encode(random_bytes(self::SECRET_BYTES));
    }

    public function generate(string $secret, ?int $time = null): string
    {
        $counter = intdiv($time ?? time(), self::PERIOD);
        $key = base32Decode($secret);
        $packedCounter = pack('N2', intdiv($counter, 0x100000000), $counter % 0x100000000);
        $hmac = hash_hmac('sha1', $packedCounter, $key, true);
        $offset = ord($hmac[19]) & 0x0F;

        $code = ((ord($hmac[$offset]) & 0x7F) << 24)
            | ((ord($hmac[$offset + 1]) & 0xFF) << 16)
            | ((ord($hmac[$offset + 2]) & 0xFF) << 8)
            | (ord($hmac[$offset + 3]) & 0xFF);

        return str_pad((string) ($code % 1000000), self::DIGITS, '0', STR_PAD_LEFT);
    }

    public function verify(string $secret, string $code, int $window = 1): bool
    {
        if ($window < 0 || preg_match('/^\d{' . self::DIGITS . '}$/', $code) !== 1) {
            return false;
        }

        $counter = intdiv(time(), self::PERIOD);

        for ($offset = -$window; $offset <= $window; $offset++) {
            $expected = $this->generate($secret, ($counter + $offset) * self::PERIOD);

            if (hash_equals($expected, $code)) {
                return true;
            }
        }

        return false;
    }

    public function otpauthUri(string $username, string $secret): string
    {
        $label = $this->issuer . ':' . $username;

        return 'otpauth://totp/' . rawurlencode($label) . '?' . http_build_query([
            'secret' => $secret,
            'issuer' => $this->issuer,
            'algorithm' => 'SHA1',
            'digits' => (string) self::DIGITS,
            'period' => (string) self::PERIOD,
        ]);
    }
}
