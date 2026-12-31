<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\KkClaim;
use App\Models\Role;
use App\Services\IdentityService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use RuntimeException;
use Tests\Support\Phase1CFixtures;
use Tests\TestCase;

/**
 * Phase 1C — integrasi IdentityCipher/IdentityService dengan akun, klaim KK,
 * serialisasi model, dan kegagalan fail-closed tanpa membocorkan identitas.
 */
class IdentityIntegrationTest extends TestCase
{
    use Phase1CFixtures;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->configureIdentityForTests();
        $this->seedMvpRoles();
    }

    public function test_phone_is_stored_encrypted_with_hmac_and_models_never_serialize_secrets(): void
    {
        $phone = '0812-3456-7890';
        $identity = app(IdentityService::class);
        $payload = $identity->phone($phone);

        $this->assertSame('081234567890', $payload['normalized']);
        $this->assertSame(32, strlen($payload['hmac']));
        $this->assertStringStartsWith('gcm:v1:1:', $payload['ciphertext']);
        $this->assertStringNotContainsString('081234567890', $payload['ciphertext']);

        $user = $this->makeUser([
            'username' => 'warga.identitas',
            'phone_ciphertext' => $payload['ciphertext'],
            'phone_hmac' => $payload['hmac'],
            'password' => 'RahasiaIdentitas123!',
        ]);
        $this->assignRole($user, Role::CODE_WARGA);

        $json = $user->toArray();
        foreach (['password', 'remember_token', 'phone_ciphertext', 'phone_hmac'] as $key) {
            $this->assertArrayNotHasKey($key, $json);
        }
        foreach (['phone', 'phone_number', 'nik', 'kk'] as $accessor) {
            $this->assertNull($user->getAttribute($accessor));
        }
        $this->assertTrue(Hash::check('RahasiaIdentitas123!', (string) $user->getAttribute('password')));
        $serialized = json_encode($json, JSON_THROW_ON_ERROR);
        foreach (['081234567890', $payload['ciphertext'], bin2hex($payload['hmac']), 'RahasiaIdentitas123!'] as $needle) {
            $this->assertStringNotContainsString($needle, $serialized);
        }

        $rw = $this->makeRw('RWA');
        $rt = $this->makeRt($rw, '01');

        $claim = KkClaim::create([
            'user_id' => $user->getKey(),
            'claim_type' => KkClaim::TYPE_NEW_HOUSEHOLD,
            'requested_rt_id' => $rt->getKey(),
            'requested_kk_ciphertext' => $identity->identity('3201010101010001')['ciphertext'],
            'requested_kk_hmac' => $identity->hmac('3201010101010001'),
            'claimant_name' => 'Warga Identitas',
            'claimant_nik_ciphertext' => $identity->identity('3201010101010002')['ciphertext'],
            'claimant_nik_hmac' => $identity->hmac('3201010101010002'),
            'status' => KkClaim::STATUS_PENDING,
        ]);

        $claimJson = $claim->toArray();
        foreach ([
            'requested_kk_ciphertext',
            'requested_kk_hmac',
            'claimant_nik_ciphertext',
            'claimant_nik_hmac',
            'active_claim_hmac',
        ] as $key) {
            $this->assertArrayNotHasKey($key, $claimJson);
        }
        foreach (['kk_number', 'claimant_nik', 'nik', 'kk_number_plaintext'] as $accessor) {
            $this->assertNull($claim->getAttribute($accessor));
        }
        $claimSerialized = json_encode($claimJson, JSON_THROW_ON_ERROR);
        foreach (['3201010101010001', '3201010101010002', 'gcm:v1:1:'] as $needle) {
            $this->assertStringNotContainsString($needle, $claimSerialized);
        }

        $this->assertSame('3201********0001', $identity->maskCiphertext($claim->requested_kk_ciphertext));
        $this->assertSame('3201********0002', $identity->maskCiphertext($claim->claimant_nik_ciphertext));
        $this->assertSame('0812****7890', $identity->maskCiphertext($user->phone_ciphertext));
        $this->assertNull($identity->maskCiphertext(null));
        $this->assertNull($identity->maskCiphertext('bukan-ciphertext'));
    }

    public function test_phone_login_works_for_encrypted_account_and_username_login_stays_lazy(): void
    {
        $identity = app(IdentityService::class);
        $payload = $identity->phone('+62 812-3456-7890');

        $user = $this->makeUser([
            'username' => 'warga.telepon',
            'phone_ciphertext' => $payload['ciphertext'],
            'phone_hmac' => $payload['hmac'],
            'password' => 'LoginTelepon123!',
        ]);

        foreach (['081234567890', '6281234567890', '+62 812 3456 7890', '0812-3456-7890'] as $variant) {
            Auth::forgetGuards();
            $response = $this->postJson('/api/v1/auth/login', [
                'identifier' => $variant,
                'password' => 'LoginTelepon123!',
            ])->assertOk()
                ->assertJsonPath('data.user.id', (int) $user->getKey());

            $body = (string) $response->getContent();
            $this->assertStringNotContainsString('081234567890', $body);
            $this->assertStringNotContainsString($variant, $body);
            $this->assertStringNotContainsString($payload['ciphertext'], $body);
            $this->assertStringNotContainsString(bin2hex($payload['hmac']), $body);
        }

        $this->assertNotNull($user->fresh()?->last_login_at);
    }

    public function test_missing_identity_keys_fail_closed_without_breaking_username_login_or_leaking(): void
    {
        $identity = app(IdentityService::class);
        $phone = $identity->phone('081298765432');
        $user = $this->makeUser([
            'username' => 'warga.kunci',
            'phone_ciphertext' => $phone['ciphertext'],
            'phone_hmac' => $phone['hmac'],
            'password' => 'KunciIdentitas123!',
        ]);

        config([
            'identity.encryption_key' => null,
            'identity.hmac_key' => null,
        ]);

        // Resolusi baru (seperti request baru) harus fail-closed tanpa kunci.
        $identityWithoutKeys = app(IdentityService::class);

        try {
            $identityWithoutKeys->phone('081298765432');
            $this->fail('Operasi identitas tanpa kunci harus gagal fail-closed.');
        } catch (RuntimeException $e) {
            $this->assertStringNotContainsString('081298765432', $e->getMessage());
        }

        try {
            $identityWithoutKeys->identity('3201010101010001');
            $this->fail('Enkripsi identitas tanpa kunci harus gagal fail-closed.');
        } catch (RuntimeException $e) {
            $this->assertStringNotContainsString('3201010101010001', $e->getMessage());
        }

        $this->assertNull($identityWithoutKeys->phoneHmac('081298765432'));
        $this->assertNull($identityWithoutKeys->maskCiphertext($phone['ciphertext']));

        // Login nomor HP gagal generik (bukan 500 dan bukan bocor konfigurasi).
        $phoneLogin = $this->postJson('/api/v1/auth/login', [
            'identifier' => '081298765432',
            'password' => 'KunciIdentitas123!',
        ]);
        $phoneLogin->assertUnauthorized()
            ->assertJsonPath('code', 'AUTH_FAILED')
            ->assertJsonPath('message', 'Kredensial tidak valid.');
        $this->assertStringNotContainsString('IDENTITY_', (string) $phoneLogin->getContent());
        $this->assertFalse(Auth::guard('web')->check());

        // Login username tetap berjalan tanpa memerlukan kunci identitas.
        $this->postJson('/api/v1/auth/login', [
            'identifier' => 'warga.kunci',
            'password' => 'KunciIdentitas123!',
        ])->assertOk()
            ->assertJsonPath('data.user.id', (int) $user->getKey());

        // Identitas tetap tersimpan sebagai ciphertext/HMAC, bukan plaintext.
        $fresh = $user->fresh();
        $this->assertNotSame('081298765432', $fresh?->phone_ciphertext);
        $this->assertSame(32, strlen((string) $fresh?->phone_hmac));
        $this->assertTrue(Hash::check('KunciIdentitas123!', (string) $fresh?->getAttribute('password')));
    }
}
