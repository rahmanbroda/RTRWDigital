<?php

declare(strict_types=1);

namespace App\Support;

use InvalidArgumentException;

/**
 * Generator kata sandi sementara acak (CSPRNG via random_int).
 *
 * Alphabet menghindari karakter ambigu (0/O, 1/I/l) agar mudah dibacakan
 * pengurus kepada warga satu kali. Tidak ada kata sandi yang dicatat.
 */
final class PasswordGenerator
{
    private const ALPHABET = 'ABCDEFGHJKLMNPQRSTUVWXYZabcdefghijkmnopqrstuvwxyz23456789';

    public static function generate(int $length = 16): string
    {
        if ($length < 8 || $length > 128) {
            throw new InvalidArgumentException('Panjang kata sandi sementara harus 8-128 karakter.');
        }

        $maxIndex = strlen(self::ALPHABET) - 1;
        $password = '';

        for ($i = 0; $i < $length; $i++) {
            $password .= self::ALPHABET[random_int(0, $maxIndex)];
        }

        return $password;
    }
}
