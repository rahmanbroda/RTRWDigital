<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Services\IdentityCipher;
use Illuminate\Support\Facades\Log;
use RuntimeException;
use Tests\TestCase;

/**
 * Phase 1B — IdentityCipher: AES-256-GCM, HMAC blind index, normalisasi,
 * masking, penanganan error fail-closed, dan tidak ada kebocoran data sensitif.
 */
class IdentityCipherTest extends TestCase
{
    private string $encryptionKey;

    private string $hmacKey;

    private IdentityCipher $cipher;

    protected function setUp(): void
    {
        parent::setUp();

        $this->encryptionKey = bin2hex(random_bytes(32));
        $this->hmacKey = bin2hex(random_bytes(32));

        config([
            'app.key' => 'base64:'.base64_encode(random_bytes(32)),
            'identity.encryption_key' => $this->encryptionKey,
            'identity.hmac_key' => $this->hmacKey,
            'identity.key_version' => 1,
        ]);

        $this->cipher = new IdentityCipher;
    }

    public function test_encrypt_decrypt_roundtrip_for_nik_and_kk(): void
    {
        foreach (['3201010101010001', '0032010101010001', '3201 0101 0101 0001'] as $plaintext) {
            $payload = $this->cipher->encrypt($plaintext);

            $this->assertStringStartsWith('gcm:v1:1:', $payload);
            $this->assertStringNotContainsString($plaintext, $payload);
            $this->assertSame($plaintext, $this->cipher->decrypt($payload));
        }
    }

    public function test_encrypt_empty_string_roundtrip(): void
    {
        $payload = $this->cipher->encrypt('');

        $this->assertSame('', $this->cipher->decrypt($payload));
    }

    public function test_same_plaintext_encrypts_to_different_ciphertext_with_distinct_nonces(): void
    {
        $plaintext = '3201010101010001';

        $first = $this->cipher->encrypt($plaintext);
        $second = $this->cipher->encrypt($plaintext);

        $this->assertNotSame($first, $second);
        $this->assertSame($plaintext, $this->cipher->decrypt($first));
        $this->assertSame($plaintext, $this->cipher->decrypt($second));

        $firstPayload = base64_decode(explode(':', $first, 4)[3], true);
        $secondPayload = base64_decode(explode(':', $second, 4)[3], true);

        $this->assertNotSame(substr($firstPayload, 0, 12), substr($secondPayload, 0, 12), 'Nonce harus acak berbeda.');
    }

    public function test_wrong_encryption_key_fails_closed(): void
    {
        $plaintext = '3201010101010001';
        $payload = $this->cipher->encrypt($plaintext);

        $otherCipher = new IdentityCipher(bin2hex(random_bytes(32)), $this->hmacKey);

        try {
            $otherCipher->decrypt($payload);
            $this->fail('Dekripsi dengan kunci salah harus gagal.');
        } catch (RuntimeException $e) {
            $this->assertStringNotContainsString($plaintext, $e->getMessage());
            $this->assertStringNotContainsString($this->encryptionKey, $e->getMessage());
            $this->assertStringNotContainsString($plaintext, $payload);
        }
    }

    public function test_tampered_ciphertext_tag_nonce_and_version_are_rejected(): void
    {
        $plaintext = '3201010101010001';
        $payload = $this->cipher->encrypt($plaintext);
        $parts = explode(':', $payload, 4);
        $binary = base64_decode($parts[3], true);
        $this->assertIsString($binary);

        $tamperedPayloads = [];

        foreach (['nonce' => 0, 'tag' => 12, 'ciphertext' => 28] as $label => $offset) {
            $modified = $binary;
            $modified[$offset] = chr(ord($modified[$offset]) ^ 0x01);
            $tamperedPayloads["tampered {$label}"] = $parts[0].':'.$parts[1].':'.$parts[2].':'.base64_encode($modified);
        }

        $tamperedPayloads['wrong version header'] = 'gcm:v1:2:'.$parts[3];
        $tamperedPayloads['wrong envelope version'] = 'gcm:v2:1:'.$parts[3];
        $tamperedPayloads['truncated payload'] = 'gcm:v1:1:'.base64_encode(substr($binary, 0, 27));

        foreach ($tamperedPayloads as $label => $tampered) {
            try {
                $this->cipher->decrypt($tampered);
                $this->fail("Dekripsi harus gagal untuk {$label}.");
            } catch (RuntimeException $e) {
                $this->assertStringNotContainsString($plaintext, $e->getMessage(), "Pesan error tidak boleh memuat plaintext ({$label}).");
            }
        }
    }

    public function test_malformed_or_corrupt_ciphertext_is_rejected(): void
    {
        foreach ([
            '',
            'bukan-envelope',
            'gcm:v1:1:bukan-base64!!',
            'gcm:v1:1:',
            'gcm:v1:1:'.base64_encode('terlalu-pendek'),
        ] as $payload) {
            try {
                $this->cipher->decrypt($payload);
                $this->fail('Payload rusak harus ditolak.');
            } catch (RuntimeException $e) {
                if ($payload !== '') {
                    $this->assertStringNotContainsString($payload, $e->getMessage());
                }
            }
        }
    }

    public function test_missing_or_invalid_key_configuration_fails_closed(): void
    {
        $cases = [
            'missing encryption key' => [null, $this->hmacKey],
            'missing hmac key' => [$this->encryptionKey, null],
            'empty encryption key' => ['', $this->hmacKey],
            'encryption key too short' => ['short-key', $this->hmacKey],
            'hmac key too short' => [$this->encryptionKey, 'short-key'],
            'identical keys' => [$this->encryptionKey, $this->encryptionKey],
            'identical keys in different encodings' => [$this->encryptionKey, base64_encode((string) hex2bin($this->encryptionKey))],
        ];

        foreach ($cases as $label => [$encryptionKey, $hmacKey]) {
            try {
                new IdentityCipher($encryptionKey, $hmacKey);
                $this->fail("Konfigurasi kunci harus ditolak: {$label}.");
            } catch (RuntimeException $e) {
                $this->assertStringNotContainsString($this->encryptionKey, $e->getMessage());
                $this->assertStringNotContainsString($this->hmacKey, $e->getMessage());
            }
        }
    }

    public function test_identity_keys_equal_to_app_key_are_rejected_across_encodings(): void
    {
        Log::spy();

        $appKeyMaterial = random_bytes(32);
        $otherMaterial = random_bytes(32);
        $otherKey = bin2hex($otherMaterial);

        $cases = [
            'APP_KEY base64: vs encryption key hex' => [
                'base64:'.base64_encode($appKeyMaterial),
                bin2hex($appKeyMaterial),
                $otherKey,
                'IDENTITY_ENCRYPTION_KEY',
            ],
            'APP_KEY base64: vs HMAC key base64' => [
                'base64:'.base64_encode($appKeyMaterial),
                $otherKey,
                base64_encode($appKeyMaterial),
                'IDENTITY_HMAC_KEY',
            ],
            'APP_KEY raw vs encryption key base64:' => [
                $appKeyMaterial,
                'base64:'.base64_encode($appKeyMaterial),
                $otherKey,
                'IDENTITY_ENCRYPTION_KEY',
            ],
            'APP_KEY raw vs HMAC key hex' => [
                $appKeyMaterial,
                $otherKey,
                bin2hex($appKeyMaterial),
                'IDENTITY_HMAC_KEY',
            ],
            'APP_KEY raw vs encryption key raw' => [
                $appKeyMaterial,
                $appKeyMaterial,
                $otherKey,
                'IDENTITY_ENCRYPTION_KEY',
            ],
            'APP_KEY raw vs HMAC key raw' => [
                $appKeyMaterial,
                $otherKey,
                $appKeyMaterial,
                'IDENTITY_HMAC_KEY',
            ],
        ];

        foreach ($cases as $label => [$appKey, $encryptionKey, $hmacKey, $expectedKeyName]) {
            config(['app.key' => $appKey]);

            try {
                new IdentityCipher($encryptionKey, $hmacKey);
                $this->fail("Kunci identitas harus ditolak bila sama dengan APP_KEY: {$label}.");
            } catch (RuntimeException $e) {
                $this->assertStringContainsString($expectedKeyName, $e->getMessage(), $label);
                $this->assertStringNotContainsString(bin2hex($appKeyMaterial), $e->getMessage(), $label);
                $this->assertStringNotContainsString(base64_encode($appKeyMaterial), $e->getMessage(), $label);
                $this->assertStringNotContainsString($appKey, $e->getMessage(), $label);
            }
        }

        config(['app.key' => 'base64:'.base64_encode($otherMaterial)]);
        $validCipher = new IdentityCipher($this->encryptionKey, $this->hmacKey);
        $this->assertSame(32, strlen($validCipher->hmac('3201010101010001')));

        Log::shouldNotHaveReceived('warning');
        Log::shouldNotHaveReceived('error');
        Log::shouldNotHaveReceived('info');
        Log::shouldNotHaveReceived('debug');
    }

    public function test_missing_config_from_environment_throws_without_leaking_values(): void
    {
        config(['identity.encryption_key' => null, 'identity.hmac_key' => null]);
        putenv('IDENTITY_ENCRYPTION_KEY');
        putenv('IDENTITY_HMAC_KEY');
        unset($_ENV['IDENTITY_ENCRYPTION_KEY'], $_ENV['IDENTITY_HMAC_KEY'], $_SERVER['IDENTITY_ENCRYPTION_KEY'], $_SERVER['IDENTITY_HMAC_KEY']);

        try {
            new IdentityCipher;
            $this->fail('IdentityCipher harus gagal bila kunci environment tidak tersedia.');
        } catch (RuntimeException $e) {
            $this->assertStringContainsString('IDENTITY_', $e->getMessage());
        }
    }

    public function test_supported_key_formats_are_accepted(): void
    {
        $rawEncryptionKey = random_bytes(32);
        $rawHmacKey = random_bytes(32);

        $formats = [
            'raw 32 bytes' => [$rawEncryptionKey, $rawHmacKey],
            'base64 32 bytes' => [base64_encode($rawEncryptionKey), base64_encode($rawHmacKey)],
            'hex 64 chars' => [bin2hex($rawEncryptionKey), bin2hex($rawHmacKey)],
        ];

        $plaintext = '3201010101010001';

        foreach ($formats as $label => [$encryptionKey, $hmacKey]) {
            $cipher = new IdentityCipher($encryptionKey, $hmacKey);
            $payload = $cipher->encrypt($plaintext);

            $this->assertSame($plaintext, $cipher->decrypt($payload), "Format kunci gagal: {$label}.");
            $this->assertSame(32, strlen($cipher->hmac($plaintext)), "HMAC harus 32 byte: {$label}.");
        }
    }

    public function test_hmac_is_deterministic_binary_32_bytes_and_normalized(): void
    {
        $canonical = $this->cipher->hmac('3201010101010001');
        $variants = [
            ' 3201010101010001 ',
            "3201-0101.0101\n0001",
            '3201 0101 0101 0001',
        ];

        $this->assertSame(32, strlen($canonical));
        $this->assertSame($canonical, $this->cipher->hmac('3201010101010001'));

        foreach ($variants as $variant) {
            $this->assertSame($canonical, $this->cipher->hmac($variant), 'Normalisasi identitas sebelum HMAC harus konsisten.');
        }

        $this->assertSame($this->cipher->hmac('AbCdEf'), $this->cipher->hmac('  abcdef '), 'HMAC harus case-insensitive setelah normalisasi.');
        $this->assertNotSame($canonical, $this->cipher->hmac('3201010101010002'));
        $this->assertNotSame($canonical, hash('sha256', '3201010101010001', true), 'Blind index tidak boleh berupa hash tanpa kunci.');
    }

    public function test_hmac_applies_nfkc_to_unicode_fullwidth_digits(): void
    {
        $ascii = '3201010101010001';
        $fullwidthDigits = '３２０１０１０１０１０１０００１';
        $fullwidthMixed = '　３２０１－０１０１．０１０１　０００１　';

        $this->assertNotSame($ascii, $fullwidthDigits);
        $this->assertSame(
            $this->cipher->hmac($ascii),
            $this->cipher->hmac($fullwidthDigits),
            'Angka full-width setelah NFKC harus menghasilkan HMAC yang sama dengan ASCII.',
        );
        $this->assertSame(
            $this->cipher->hmac($ascii),
            $this->cipher->hmac($fullwidthMixed),
            'Spasi/pemisah full-width harus dinormalisasi konsisten dengan ASCII.',
        );
    }

    public function test_hmac_fails_closed_when_nfkc_normalization_fails(): void
    {
        Log::spy();

        $invalidUtf8 = "3201\xFF010101010001";

        try {
            $this->cipher->hmac($invalidUtf8);
            $this->fail('Normalisasi NFKC yang gagal harus ditolak fail-closed.');
        } catch (RuntimeException $e) {
            $this->assertStringContainsString('Normalisasi', $e->getMessage());
            $this->assertStringNotContainsString($invalidUtf8, $e->getMessage());
            $this->assertStringNotContainsString('3201', $e->getMessage());
        }

        Log::shouldNotHaveReceived('warning');
        Log::shouldNotHaveReceived('error');
        Log::shouldNotHaveReceived('info');
        Log::shouldNotHaveReceived('debug');
    }

    public function test_hmac_blind_index_detects_duplicates_while_ciphertext_stays_randomized(): void
    {
        $firstInput = '3201-0101-0101-0001';
        $secondInput = ' 3201010101010001 ';

        $ciphertextA = $this->cipher->encrypt($firstInput);
        $ciphertextB = $this->cipher->encrypt($secondInput);

        $this->assertNotSame($ciphertextA, $ciphertextB, 'Ciphertext duplikat harus tetap acak.');
        $this->assertTrue(hash_equals($this->cipher->hmac($firstInput), $this->cipher->hmac($secondInput)), 'HMAC harus mendeteksi duplikasi.');
    }

    public function test_hmac_uses_separate_key_from_encryption_key(): void
    {
        $identity = '3201010101010001';
        $baseline = $this->cipher->hmac($identity);

        $otherHmacCipher = new IdentityCipher($this->encryptionKey, bin2hex(random_bytes(32)));

        $this->assertNotSame($baseline, $otherHmacCipher->hmac($identity));
        $this->assertSame($baseline, $this->cipher->hmac($identity));

        $payload = $this->cipher->encrypt($identity);
        $this->assertSame($identity, $otherHmacCipher->decrypt($payload), 'Kunci HMAC berbeda tidak boleh memengaruhi dekripsi AES-GCM.');
    }

    public function test_mask_hides_middle_characters_and_handles_short_values(): void
    {
        $this->assertSame('3201********0001', $this->cipher->mask('3201010101010001'));
        $this->assertSame('12****78', $this->cipher->mask('12345678'));
        $this->assertSame('12*45', $this->cipher->mask('12345'));
        $this->assertSame('****', $this->cipher->mask('1234'));
        $this->assertSame('**', $this->cipher->mask('12'));
        $this->assertSame('', $this->cipher->mask(''));

        $masked = $this->cipher->mask('3201010101010001');
        $this->assertStringNotContainsString('3201010101010001', $masked);
        $this->assertSame(strlen('3201010101010001'), strlen($masked));
    }

    public function test_failures_do_not_write_sensitive_data_to_logs_or_exception_messages(): void
    {
        Log::spy();

        $plaintext = '3201010101010001';
        $payload = $this->cipher->encrypt($plaintext);
        $parts = explode(':', $payload, 4);
        $binary = base64_decode($parts[3], true);
        $binary[28] = chr(ord($binary[28]) ^ 0xFF);
        $tampered = $parts[0].':'.$parts[1].':'.$parts[2].':'.base64_encode($binary);

        try {
            $this->cipher->decrypt($tampered);
            $this->fail('Tampered payload harus gagal.');
        } catch (RuntimeException $e) {
            $this->assertStringNotContainsString($plaintext, $e->getMessage());
            $this->assertStringNotContainsString($this->encryptionKey, $e->getMessage());
            $this->assertStringNotContainsString($this->hmacKey, $e->getMessage());
        }

        Log::shouldNotHaveReceived('warning');
        Log::shouldNotHaveReceived('error');
        Log::shouldNotHaveReceived('info');
        Log::shouldNotHaveReceived('debug');
    }

    public function test_debug_info_does_not_expose_keys(): void
    {
        $debug = $this->cipher->__debugInfo();

        $this->assertSame(['key_version' => 1], $debug);
        $this->assertStringNotContainsString($this->encryptionKey, (string) json_encode($debug));
        $this->assertStringNotContainsString($this->hmacKey, (string) json_encode($debug));
    }
}
