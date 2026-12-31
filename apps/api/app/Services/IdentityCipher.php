<?php

declare(strict_types=1);

namespace App\Services;

use Normalizer;
use RuntimeException;

/**
 * Enkripsi identitas sensitif (NIK/KK) + HMAC blind index.
 *
 * - AES-256-GCM (authenticated encryption) dengan nonce acak 12 byte per enkripsi.
 * - Envelope ciphertext disimpan sebagai satu string ASCII:
 *   `gcm:v1:<key_version>:<base64(nonce|tag|ciphertext)>`.
 * - Kunci enkripsi dan HMAC berasal dari konfigurasi environment (`config/identity.php`),
 *   wajib berbeda satu sama lain dan berbeda materialnya dari `APP_KEY`, serta
 *   masing-masing tepat 32 byte.
 * - HMAC memakai SHA-256 biner 32 byte (cocok dengan kolom BINARY(32)) setelah
 *   normalisasi identitas (NFKC wajib via ext-intl, tanpa spasi/pemisah umum, huruf kecil).
 * - Kegagalan konfigurasi/kunci, ciphertext rusak, atau tag tidak valid selalu
 *   fail-closed dengan RuntimeException generik tanpa membocorkan data sensitif.
 * - Tidak ada plaintext, kunci, tag, atau ciphertext yang ditulis ke log.
 */
class IdentityCipher
{
    private const NONCE_LENGTH = 12;

    private const TAG_LENGTH = 16;

    private const ENVELOPE_PREFIX = 'gcm:v1:';

    private const AAD_PREFIX = 'rt-rw-digital:identity:v1:';

    private string $encryptionKey;

    private string $hmacKey;

    private int $keyVersion;

    /**
     * @param  string|null  $encryptionKey  Kunci enkripsi (64 hex, base64 32 byte, atau raw 32 byte).
     * @param  string|null  $hmacKey  Kunci HMAC (format sama, wajib berbeda dari kunci enkripsi).
     * @param  int|null  $keyVersion  Versi kunci untuk envelope ciphertext (default dari config).
     *
     * @throws RuntimeException jika konfigurasi kunci tidak tersedia/tidak valid.
     */
    public function __construct(
        #[\SensitiveParameter] ?string $encryptionKey = null,
        #[\SensitiveParameter] ?string $hmacKey = null,
        ?int $keyVersion = null,
    ) {
        $encryptionKey ??= config('identity.encryption_key');
        $hmacKey ??= config('identity.hmac_key');
        $appKey = config('app.key');
        $resolvedVersion = $keyVersion ?? (int) config('identity.key_version', 1);

        if (! is_string($encryptionKey) || $encryptionKey === '') {
            throw new RuntimeException('IDENTITY_ENCRYPTION_KEY belum dikonfigurasi.');
        }

        if (! is_string($hmacKey) || $hmacKey === '') {
            throw new RuntimeException('IDENTITY_HMAC_KEY belum dikonfigurasi.');
        }

        if ($resolvedVersion < 1) {
            throw new RuntimeException('IDENTITY_KEY_VERSION harus bilangan bulat >= 1.');
        }

        $this->encryptionKey = $this->decodeKey($encryptionKey, 'IDENTITY_ENCRYPTION_KEY');
        $this->hmacKey = $this->decodeKey($hmacKey, 'IDENTITY_HMAC_KEY');
        $this->keyVersion = $resolvedVersion;

        if (hash_equals($this->encryptionKey, $this->hmacKey)) {
            throw new RuntimeException('Kunci enkripsi dan HMAC identitas harus berbeda.');
        }

        $this->assertKeysDifferFromAppKey(is_string($appKey) ? $appKey : null);
    }

    /**
     * Enkripsi plaintext identitas menjadi envelope AES-256-GCM.
     */
    public function encrypt(#[\SensitiveParameter] string $plaintext): string
    {
        $nonce = random_bytes(self::NONCE_LENGTH);
        $tag = '';
        $aad = $this->additionalAuthenticatedData($this->keyVersion);

        $ciphertext = openssl_encrypt(
            $plaintext,
            'aes-256-gcm',
            $this->encryptionKey,
            OPENSSL_RAW_DATA,
            $nonce,
            $tag,
            $aad,
            self::TAG_LENGTH,
        );

        if ($ciphertext === false || strlen($tag) !== self::TAG_LENGTH) {
            throw new RuntimeException('Enkripsi identitas gagal.');
        }

        $payload = base64_encode($nonce.$tag.$ciphertext);

        return self::ENVELOPE_PREFIX.$this->keyVersion.':'.$payload;
    }

    /**
     * Dekripsi envelope AES-256-GCM; tag authentication diverifikasi oleh OpenSSL.
     *
     * @throws RuntimeException jika envelope rusak, versi tidak cocok, kunci salah, atau tag tidak valid.
     */
    public function decrypt(#[\SensitiveParameter] string $payload): string
    {
        if (! preg_match('/^gcm:v1:(\d+):([A-Za-z0-9+\/=]+)$/D', $payload, $matches)) {
            throw new RuntimeException('Format ciphertext identitas tidak valid.');
        }

        $version = (int) $matches[1];

        if ($version !== $this->keyVersion) {
            throw new RuntimeException('Versi ciphertext identitas tidak didukung.');
        }

        $binary = base64_decode($matches[2], true);

        if ($binary === false || strlen($binary) < self::NONCE_LENGTH + self::TAG_LENGTH) {
            throw new RuntimeException('Format ciphertext identitas tidak valid.');
        }

        $nonce = substr($binary, 0, self::NONCE_LENGTH);
        $tag = substr($binary, self::NONCE_LENGTH, self::TAG_LENGTH);
        $ciphertext = substr($binary, self::NONCE_LENGTH + self::TAG_LENGTH);

        $plaintext = openssl_decrypt(
            $ciphertext,
            'aes-256-gcm',
            $this->encryptionKey,
            OPENSSL_RAW_DATA,
            $nonce,
            $tag,
            $this->additionalAuthenticatedData($version),
        );

        if ($plaintext === false) {
            throw new RuntimeException('Dekripsi identitas gagal: ciphertext atau authentication tag tidak valid.');
        }

        return $plaintext;
    }

    /**
     * Hitung HMAC-SHA256 blind index deterministik (32 byte biner) untuk deteksi duplikasi.
     */
    public function hmac(#[\SensitiveParameter] string $identity): string
    {
        return hash_hmac('sha256', $this->normalizeIdentity($identity), $this->hmacKey, true);
    }

    /**
     * Masking identitas untuk tampilan non-rahasia.
     *
     * NIK/KK 16 karakter menampilkan 4 karakter awal + bintang + 4 karakter akhir.
     * String pendek (<= 4) disamarkan seluruhnya; panjang 5-8 menampilkan 2+2 karakter.
     */
    public function mask(#[\SensitiveParameter] string $identity): string
    {
        $length = mb_strlen($identity, 'UTF-8');

        if ($length === 0) {
            return '';
        }

        if ($length <= 4) {
            return str_repeat('*', $length);
        }

        $visible = $length <= 8 ? 2 : 4;
        $hidden = $length - ($visible * 2);

        if ($hidden < 1) {
            return str_repeat('*', $length);
        }

        return mb_substr($identity, 0, $visible, 'UTF-8')
            .str_repeat('*', $hidden)
            .mb_substr($identity, -$visible, null, 'UTF-8');
    }

    /**
     * Cegah dump/debug object membocorkan kunci.
     *
     * @return array{key_version: int}
     */
    public function __debugInfo(): array
    {
        return ['key_version' => $this->keyVersion];
    }

    /**
     * Normalisasi identitas sebelum HMAC: NFKC wajib (ext-intl), hapus spasi & pemisah umum, lowercase.
     */
    private function normalizeIdentity(#[\SensitiveParameter] string $identity): string
    {
        if (! extension_loaded('intl') || ! class_exists(Normalizer::class)) {
            throw new RuntimeException('Ekstensi PHP intl (Normalizer) wajib tersedia untuk normalisasi NFKC identitas.');
        }

        $normalized = Normalizer::normalize($identity, Normalizer::FORM_KC);

        if (! is_string($normalized)) {
            throw new RuntimeException('Normalisasi NFKC identitas gagal.');
        }

        $cleaned = preg_replace('/[\s\p{Z}\-\x{2010}-\x{2015}\.]+/u', '', $normalized);

        if (! is_string($cleaned)) {
            throw new RuntimeException('Normalisasi identitas gagal.');
        }

        return mb_strtolower($cleaned, 'UTF-8');
    }

    private function decodeKey(#[\SensitiveParameter] string $value, string $name): string
    {
        $key = null;

        if (str_starts_with($value, 'base64:')) {
            $decoded = base64_decode(substr($value, 7), true);

            if ($decoded !== false && strlen($decoded) === 32) {
                $key = $decoded;
            }
        } elseif (strlen($value) === 32) {
            $key = $value;
        } else {
            $candidate = trim($value);

            if (strlen($candidate) === 64 && ctype_xdigit($candidate)) {
                $decoded = hex2bin($candidate);

                if ($decoded !== false && strlen($decoded) === 32) {
                    $key = $decoded;
                }
            }

            if ($key === null) {
                $decoded = base64_decode($candidate, true);

                if ($decoded !== false && strlen($decoded) === 32) {
                    $key = $decoded;
                }
            }
        }

        if ($key === null || trim($key) === '') {
            throw new RuntimeException("{$name} harus berupa kunci 32 byte (64 karakter hex atau base64 32 byte).");
        }

        return $key;
    }

    private function assertKeysDifferFromAppKey(#[\SensitiveParameter] ?string $appKey): void
    {
        if (! is_string($appKey) || $appKey === '') {
            return;
        }

        $appKeyMaterial = $this->decodeAppKeyMaterial($appKey);

        if (hash_equals($appKeyMaterial, $this->encryptionKey)) {
            throw new RuntimeException('IDENTITY_ENCRYPTION_KEY tidak boleh sama dengan APP_KEY.');
        }

        if (hash_equals($appKeyMaterial, $this->hmacKey)) {
            throw new RuntimeException('IDENTITY_HMAC_KEY tidak boleh sama dengan APP_KEY.');
        }
    }

    private function decodeAppKeyMaterial(#[\SensitiveParameter] string $value): string
    {
        if (! str_starts_with($value, 'base64:')) {
            return $value;
        }

        $decoded = base64_decode(substr($value, 7), true);

        if (! is_string($decoded) || $decoded === '') {
            throw new RuntimeException('APP_KEY berformat base64 tidak valid.');
        }

        return $decoded;
    }

    private function additionalAuthenticatedData(int $keyVersion): string
    {
        return self::AAD_PREFIX.$keyVersion;
    }
}
