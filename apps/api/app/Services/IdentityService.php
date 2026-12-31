<?php

declare(strict_types=1);

namespace App\Services;

use App\Support\PhoneNumber;
use InvalidArgumentException;
use RuntimeException;

/**
 * Integrasi IdentityCipher untuk data identitas pengguna/klaim/warga.
 *
 * - Tidak pernah mengembalikan plaintext lewat accessor model.
 * - IdentityCipher di-resolve secara lazy agar endpoint yang tidak memerlukan
 *   identitas (mis. login username) tidak gagal hanya karena kunci belum diisi;
 *   setiap operasi identitas tetap fail-closed bila konfigurasi tidak valid.
 * - `maskCiphertext()` hanya dipakai untuk tampilan non-rahasia.
 */
class IdentityService
{
    private ?IdentityCipher $cipher = null;

    /**
     * @return array{normalized: string, ciphertext: string, hmac: string}
     */
    public function phone(string $phone): array
    {
        $normalized = PhoneNumber::normalize($phone);

        if ($normalized === null) {
            throw new InvalidArgumentException('Format nomor HP tidak valid.');
        }

        $cipher = $this->cipher();

        return [
            'normalized' => $normalized,
            'ciphertext' => $cipher->encrypt($normalized),
            'hmac' => $cipher->hmac($normalized),
        ];
    }

    public function phoneHmac(string $phone): ?string
    {
        $normalized = PhoneNumber::normalize($phone);

        if ($normalized === null) {
            return null;
        }

        try {
            return $this->cipher()->hmac($normalized);
        } catch (RuntimeException) {
            // Lookup login fail-closed bila kunci identitas belum dikonfigurasi.
            return null;
        }
    }

    /**
     * @return array{ciphertext: string, hmac: string}
     */
    public function identity(string $value): array
    {
        $trimmed = trim($value);

        if ($trimmed === '') {
            throw new InvalidArgumentException('Identitas tidak boleh kosong.');
        }

        $cipher = $this->cipher();

        return [
            'ciphertext' => $cipher->encrypt($trimmed),
            'hmac' => $cipher->hmac($trimmed),
        ];
    }

    public function hmac(string $value): string
    {
        return $this->cipher()->hmac($value);
    }

    public function maskCiphertext(?string $ciphertext): ?string
    {
        if ($ciphertext === null || $ciphertext === '') {
            return null;
        }

        try {
            $cipher = $this->cipher();

            return $cipher->mask($cipher->decrypt($ciphertext));
        } catch (RuntimeException) {
            return null;
        }
    }

    /**
     * Dekripsi internal untuk kebutuhan pencocokan ulang data klaim.
     * Tidak boleh dipakai accessor model atau dikembalikan ke klien.
     */
    public function decryptCiphertext(string $ciphertext): string
    {
        return $this->cipher()->decrypt($ciphertext);
    }

    private function cipher(): IdentityCipher
    {
        return $this->cipher ??= app(IdentityCipher::class);
    }
}
