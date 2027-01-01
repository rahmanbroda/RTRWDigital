<?php

declare(strict_types=1);

namespace App\Support;

use Normalizer;

/**
 * Normalisasi nomor HP Indonesia untuk lookup HMAC yang konsisten.
 *
 * Nomor disimpan sebagai ciphertext + HMAC blind index dari bentuk kanonik
 * `08xxxxxxxxxx`. Variasi `+62`, `62`, spasi, tanda hubung, dan titik
 * dinormalisasi sebelum HMAC dihitung sehingga lookup tetap deterministik.
 */
final class PhoneNumber
{
    public static function normalize(?string $value): ?string
    {
        if (! is_string($value)) {
            return null;
        }

        $trimmed = trim($value);

        if ($trimmed === '' || strlen($trimmed) > 40) {
            return null;
        }

        $normalized = Normalizer::normalize($trimmed, Normalizer::FORM_KC);

        if (! is_string($normalized)) {
            return null;
        }

        $compact = preg_replace('/[\s\-\x{2010}-\x{2015}\.\(\)]+/u', '', $normalized);

        if (! is_string($compact) || $compact === '') {
            return null;
        }

        if (str_starts_with($compact, '+62')) {
            $compact = '0'.substr($compact, 3);
        } elseif (str_starts_with($compact, '62')) {
            $compact = '0'.substr($compact, 2);
        }

        if (! preg_match('/^08[1-9][0-9]{7,10}$/D', $compact)) {
            return null;
        }

        return $compact;
    }

    /**
     * Apakah input tampak seperti nomor HP (bukan username biasa)?
     */
    public static function looksLikePhone(?string $value): bool
    {
        return self::normalize($value) !== null;
    }
}
