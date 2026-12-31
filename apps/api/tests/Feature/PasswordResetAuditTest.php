<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\AuditLog;
use App\Models\Role;
use App\Models\User;
use App\Services\AuditService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Log\Events\MessageLogged;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Log;
use Tests\Support\Phase1CFixtures;
use Tests\TestCase;

/**
 * Phase 1C — AUT-06: reset kata sandi oleh pengurus dalam scope, password
 * sementara sekali tampil, invalidasi sesi/token, dan audit tanpa rahasia.
 */
class PasswordResetAuditTest extends TestCase
{
    use Phase1CFixtures;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->configureIdentityForTests();
        $this->seedMvpRoles();
    }

    public function test_scoped_officer_resets_password_with_one_time_temp_and_invalidates_sessions(): void
    {
        $rwA = $this->makeRw('RWA');
        $rtA1 = $this->makeRt($rwA, '01');
        $ketuaRtA1 = $this->makeUser();
        $this->assignRole($ketuaRtA1, Role::CODE_KETUA_RT, $rwA, $rtA1);

        $target = $this->makeHouseholdUser($rwA, $rtA1, null, [
            'username' => 'warga.reset',
            'password' => 'SandiLama123!',
            'remember_token' => 'remember-lama-token',
            'failed_login_count' => 5,
            'locked_until' => now()->addMinutes(10),
        ]);

        $oldPasswordHash = (string) $target->getRawOriginal('password');

        $token = $target->createToken('sesi-lama')->plainTextToken;
        $secondToken = $target->createToken('sesi-lama-2')->plainTextToken;
        $this->assertDatabaseHas('personal_access_tokens', [
            'tokenable_id' => $target->getKey(),
            'tokenable_type' => User::class,
        ]);

        DB::table('sessions')->insert([
            [
                'id' => 'sess-target-lama',
                'user_id' => $target->getKey(),
                'ip_address' => '127.0.0.1',
                'user_agent' => 'test-agent',
                'payload' => 'payload',
                'last_activity' => now()->getTimestamp(),
            ],
            [
                'id' => 'sess-target-lama-2',
                'user_id' => $target->getKey(),
                'ip_address' => '127.0.0.1',
                'user_agent' => 'test-agent-2',
                'payload' => 'payload',
                'last_activity' => now()->getTimestamp(),
            ],
        ]);

        $response = $this->actingAsUser($ketuaRtA1)
            ->withHeaders(['X-Request-ID' => 'req-reset-0001'])
            ->postJson("/api/v1/users/{$target->getKey()}/reset-password")
            ->assertOk()
            ->assertJsonPath('data.account.id', (int) $target->getKey())
            ->assertJsonPath('data.account.username', 'warga.reset')
            ->assertJsonPath('data.account.accountStatus', User::STATUS_ACTIVE)
            ->assertJsonPath('data.account.mustChangePassword', true);

        $temporaryPassword = (string) $response->json('data.temporaryPassword');
        $this->assertSame(16, strlen($temporaryPassword));
        $this->assertNotSame('SandiLama123!', $temporaryPassword);

        $body = (string) $response->getContent();
        $this->assertStringNotContainsString('SandiLama123!', $body);
        $this->assertStringNotContainsString($oldPasswordHash, $body);

        $fresh = $target->fresh();
        $this->assertNotNull($fresh);
        $this->assertTrue($fresh->must_change_password);
        $this->assertSame(0, (int) $fresh->failed_login_count);
        $this->assertNull($fresh->locked_until);
        $this->assertTrue(Hash::check($temporaryPassword, (string) $fresh->getAttribute('password')));
        $this->assertFalse(Hash::check('SandiLama123!', (string) $fresh->getAttribute('password')));
        $this->assertNotSame($oldPasswordHash, (string) $fresh->getRawOriginal('password'));
        $this->assertStringNotContainsString($temporaryPassword, (string) $fresh->getRawOriginal('password'));
        $this->assertNotSame('remember-lama-token', $fresh->remember_token);
        $this->assertNotEmpty($fresh->remember_token);

        $this->assertSame(0, $target->tokens()->count());
        $this->assertDatabaseMissing('personal_access_tokens', [
            'tokenable_id' => $target->getKey(),
            'tokenable_type' => User::class,
        ]);
        $this->assertDatabaseMissing('sessions', ['id' => 'sess-target-lama']);
        $this->assertDatabaseMissing('sessions', ['id' => 'sess-target-lama-2']);
        $this->assertNotNull($token);
        $this->assertNotNull($secondToken);

        $audit = AuditLog::query()->where('action', 'account.password_reset')->sole();
        $this->assertSame((int) $ketuaRtA1->getKey(), (int) $audit->user_id);
        $this->assertSame('users', $audit->entity_type);
        $this->assertSame((int) $target->getKey(), (int) $audit->entity_id);
        $this->assertSame((int) $rwA->getKey(), (int) $audit->rw_id);
        $this->assertSame((int) $rtA1->getKey(), (int) $audit->rt_id);
        $this->assertSame('req-reset-0001', $audit->request_id);
        $this->assertNotNull($audit->ip_address);
        $this->assertFalse((bool) $audit->before_data['must_change_password']);
        $this->assertTrue((bool) $audit->after_data['must_change_password']);
        $this->assertTrue((bool) $audit->after_data['sessions_invalidated']);

        $auditSerialized = json_encode($audit->toArray(), JSON_THROW_ON_ERROR);
        foreach ([
            $temporaryPassword,
            'SandiLama123!',
            $oldPasswordHash,
            (string) $fresh->getRawOriginal('password'),
            'remember-lama-token',
            (string) $fresh->remember_token,
            $token,
            $secondToken,
        ] as $needle) {
            $this->assertStringNotContainsString($needle, $auditSerialized);
        }

        // Login dengan sandi sementara berhasil tetapi wajib ganti sandi.
        Auth::forgetGuards();
        $this->postJson('/api/v1/auth/login', [
            'identifier' => 'warga.reset',
            'password' => $temporaryPassword,
        ])->assertOk()
            ->assertJsonPath('data.user.mustChangePassword', true);

        // Reset kedua setelah sandi diganti menghasilkan sandi acak baru dan audit baru.
        $fresh->forceFill(['must_change_password' => false])->save();
        $second = $this->actingAsUser($ketuaRtA1)
            ->postJson("/api/v1/users/{$target->getKey()}/reset-password")
            ->assertOk();
        $secondPassword = (string) $second->json('data.temporaryPassword');
        $this->assertSame(16, strlen($secondPassword));
        $this->assertNotSame($temporaryPassword, $secondPassword);
        $this->assertTrue(Hash::check($secondPassword, (string) $target->fresh()?->getAttribute('password')));
        $this->assertSame(2, AuditLog::query()->where('action', 'account.password_reset')->count());
    }

    public function test_reset_password_authorization_scope_and_self_inactive_rules(): void
    {
        $rwA = $this->makeRw('RWA');
        $rtA1 = $this->makeRt($rwA, '01');
        $rtA2 = $this->makeRt($rwA, '02');
        $rwB = $this->makeRw('RWB');
        $rtB1 = $this->makeRt($rwB, '01');

        $ketuaRtA1 = $this->makeUser();
        $this->assignRole($ketuaRtA1, Role::CODE_KETUA_RT, $rwA, $rtA1);
        $sekretarisRtA1 = $this->makeUser();
        $this->assignRole($sekretarisRtA1, Role::CODE_SEKRETARIS_RT, $rwA, $rtA1);
        $ketuaRwA = $this->makeUser();
        $this->assignRole($ketuaRwA, Role::CODE_KETUA_RW, $rwA);
        $sekretarisRwA = $this->makeUser();
        $this->assignRole($sekretarisRwA, Role::CODE_SEKRETARIS_RW, $rwA);

        foreach ([$ketuaRtA1, $sekretarisRtA1, $ketuaRwA, $sekretarisRwA] as $actor) {
            $target = $this->makeHouseholdUser($rwA, $rtA1);
            $this->actingAsUser($actor)
                ->postJson("/api/v1/users/{$target->getKey()}/reset-password")
                ->assertOk()
                ->assertJsonPath('data.account.id', (int) $target->getKey());
            $this->assertTrue((bool) $target->fresh()?->must_change_password);
            Auth::forgetGuards();
        }

        $bendaharaRwA = $this->makeUser();
        $this->assignRole($bendaharaRwA, Role::CODE_BENDAHARA_RW, $rwA);
        $bendaharaRtA1 = $this->makeUser();
        $this->assignRole($bendaharaRtA1, Role::CODE_BENDAHARA_RT, $rwA, $rtA1);
        $ketuaRtA2 = $this->makeUser();
        $this->assignRole($ketuaRtA2, Role::CODE_KETUA_RT, $rwA, $rtA2);
        $ketuaRwB = $this->makeUser();
        $this->assignRole($ketuaRwB, Role::CODE_KETUA_RW, $rwB);
        $warga = $this->makeHouseholdUser($rwA, $rtA1);

        $target = $this->makeHouseholdUser($rwA, $rtA1);
        $originalHash = (string) $target->getRawOriginal('password');

        foreach ([$bendaharaRwA, $bendaharaRtA1, $ketuaRtA2, $ketuaRwB, $warga] as $denied) {
            $this->actingAsUser($denied)
                ->postJson("/api/v1/users/{$target->getKey()}/reset-password")
                ->assertForbidden()
                ->assertJsonPath('code', 'FORBIDDEN');
        }

        $this->assertSame($originalHash, (string) $target->fresh()?->getRawOriginal('password'));
        $this->assertFalse((bool) $target->fresh()?->must_change_password);
        $this->assertSame(0, AuditLog::query()->where('action', 'account.password_reset')->where('entity_id', $target->getKey())->count());

        // Reset diri sendiri ditolak walau aktor berwenang.
        $this->actingAsUser($ketuaRtA1)
            ->postJson("/api/v1/users/{$ketuaRtA1->getKey()}/reset-password")
            ->assertForbidden();

        // Target tidak aktif (pending/suspended/disabled) ditolak.
        $pendingTarget = $this->makeHouseholdUser($rwA, $rtA1, null, [
            'account_status' => User::STATUS_PENDING,
        ]);
        foreach ([User::STATUS_PENDING, User::STATUS_SUSPENDED, User::STATUS_DISABLED] as $status) {
            $target->forceFill(['account_status' => $status])->save();
            $this->actingAsUser($ketuaRtA1)
                ->postJson("/api/v1/users/{$target->getKey()}/reset-password")
                ->assertForbidden();
        }
        $this->assertSame($originalHash, (string) $target->fresh()?->getRawOriginal('password'));
        $this->assertNotNull($pendingTarget);

        // Akun pengurus tanpa KK hanya dapat direset Ketua RW pada RW scope-nya.
        $officer = $this->makeUser();
        $this->assignRole($officer, Role::CODE_KETUA_RT, $rwA, $rtA1);

        $this->actingAsUser($ketuaRtA1)
            ->postJson("/api/v1/users/{$officer->getKey()}/reset-password")
            ->assertForbidden();
        $this->actingAsUser($sekretarisRtA1)
            ->postJson("/api/v1/users/{$officer->getKey()}/reset-password")
            ->assertForbidden();
        $this->actingAsUser($ketuaRwB)
            ->postJson("/api/v1/users/{$officer->getKey()}/reset-password")
            ->assertForbidden();

        $resetOfficer = $this->actingAsUser($ketuaRwA)
            ->postJson("/api/v1/users/{$officer->getKey()}/reset-password")
            ->assertOk();
        $this->assertTrue((bool) $officer->fresh()?->must_change_password);

        $officerAudit = AuditLog::query()
            ->where('action', 'account.password_reset')
            ->where('entity_id', $officer->getKey())
            ->sole();
        $this->assertSame((int) $rwA->getKey(), (int) $officerAudit->rw_id);
        $this->assertSame((int) $rtA1->getKey(), (int) $officerAudit->rt_id);
        $this->assertStringNotContainsString(
            (string) $resetOfficer->json('data.temporaryPassword'),
            json_encode($officerAudit->toArray(), JSON_THROW_ON_ERROR),
        );
    }

    public function test_reset_password_fails_and_keeps_old_password_when_session_deletion_fails(): void
    {
        $this->assertResetPasswordFailsWhenDeletionFails('sessions');
    }

    public function test_reset_password_fails_and_keeps_old_password_when_token_deletion_fails(): void
    {
        $this->assertResetPasswordFailsWhenDeletionFails('personal_access_tokens');
    }

    public function test_audit_sanitizer_drops_secrets_recursively_and_keeps_non_secret_flags(): void
    {
        $audit = app(AuditService::class);

        $sanitized = $audit->sanitize([
            'username' => 'warga.uji',
            'must_change_password' => true,
            'password' => 'Rahasia123!',
            'password_confirmation' => 'Rahasia123!',
            'current_password' => 'Lama123!',
            'new_password' => 'Baru123!',
            'token' => 'token-rahasia',
            'remember_token' => 'remember-rahasia',
            'nik' => '3201010101010001',
            'kk_number' => '3201010101010002',
            'phone' => '081234567890',
            'nested' => [
                'safe' => 'nilai',
                'requested_kk_ciphertext' => 'gcm:v1:1:abc',
                'claimant_nik_hmac' => 'binary-hmac',
                'access_token' => 'secret-token',
                'phone_number' => '081234567890',
                'ciphertext' => 'gcm:v1:1:def',
                'hmac' => 'abc',
                'raw' => ['password_value' => 'x', 'ok' => 1],
            ],
        ]);

        $encoded = json_encode($sanitized, JSON_THROW_ON_ERROR);
        foreach ([
            'Rahasia123!',
            'Lama123!',
            'Baru123!',
            'token-rahasia',
            'remember-rahasia',
            '3201010101010001',
            '3201010101010002',
            '081234567890',
            'gcm:v1:1:abc',
            'gcm:v1:1:def',
            'binary-hmac',
            'secret-token',
        ] as $needle) {
            $this->assertStringNotContainsString($needle, $encoded);
        }

        $this->assertSame('warga.uji', $sanitized['username']);
        $this->assertTrue($sanitized['must_change_password']);
        $this->assertSame('nilai', $sanitized['nested']['safe']);
        $this->assertSame(1, $sanitized['nested']['raw']['ok']);
        $this->assertArrayNotHasKey('password', $sanitized);
        $this->assertArrayNotHasKey('requested_kk_ciphertext', $sanitized['nested']);

        $written = $audit->write(
            'test.audit_sanitize',
            'users',
            1,
            null,
            null,
            null,
            ['token' => 'before-token'],
            ['password' => 'after-password', 'must_change_password' => true, 'safe_value' => 'ok'],
        );
        $raw = json_encode($written->toArray(), JSON_THROW_ON_ERROR);
        $this->assertStringNotContainsString('before-token', $raw);
        $this->assertStringNotContainsString('after-password', $raw);
        $this->assertSame('ok', $written->after_data['safe_value']);
    }

    private function assertResetPasswordFailsWhenDeletionFails(string $failingTable): void
    {
        $rw = $this->makeRw('RWA');
        $rt = $this->makeRt($rw, '01');
        $actor = $this->makeUser();
        $this->assignRole($actor, Role::CODE_KETUA_RT, $rw, $rt);

        $target = $this->makeHouseholdUser($rw, $rt, null, [
            'username' => 'warga.gagal.reset',
            'password' => 'SandiLama123!',
            'must_change_password' => false,
            'remember_token' => 'remember-lama-aman',
        ]);
        $oldPasswordHash = (string) $target->getRawOriginal('password');
        $token = $target->createToken('token-lama')->plainTextToken;
        $tokenId = (int) $target->tokens()->firstOrFail()->getKey();
        $sessionId = 'sess-lama-'.substr(md5($failingTable), 0, 8);

        DB::table('sessions')->insert([
            'id' => $sessionId,
            'user_id' => $target->getKey(),
            'ip_address' => '127.0.0.1',
            'user_agent' => 'test-agent',
            'payload' => 'payload',
            'last_activity' => now()->getTimestamp(),
        ]);

        $secretFailure = 'DB_SECRET_'.strtoupper($failingTable).' sid='.$sessionId.' token='.$token;
        $logs = [];
        Log::listen(function (MessageLogged $event) use (&$logs): void {
            $logs[] = $this->describeLogEvent($event);
        });
        $this->failDeleteQueriesFor($failingTable, (int) $target->getKey(), $secretFailure);

        $response = $this->actingAsUser($actor)
            ->withHeaders(['X-Request-ID' => 'req-reset-gagal-0001'])
            ->postJson("/api/v1/users/{$target->getKey()}/reset-password");

        $response->assertStatus(500)
            ->assertJsonPath('success', false)
            ->assertJsonPath('code', 'SESSION_INVALIDATION_FAILED')
            ->assertJsonPath('message', 'Gagal mengakhiri sesi pengguna. Silakan coba lagi.');

        $body = (string) $response->getContent();
        $fresh = $target->fresh();
        $this->assertNotNull($fresh);
        $this->assertSame($oldPasswordHash, (string) $fresh->getRawOriginal('password'));
        $this->assertTrue(Hash::check('SandiLama123!', (string) $fresh->getAttribute('password')));
        $this->assertFalse((bool) $fresh->must_change_password);
        $this->assertSame('remember-lama-aman', $fresh->remember_token);
        $this->assertDatabaseHas('sessions', ['id' => $sessionId, 'user_id' => $target->getKey()]);
        $this->assertDatabaseHas('personal_access_tokens', ['id' => $tokenId]);
        $this->assertSame(0, AuditLog::query()->where('action', 'account.password_reset')->count());

        $secrets = [
            'SandiLama123!',
            $oldPasswordHash,
            $token,
            $sessionId,
            $secretFailure,
        ];

        foreach ($secrets as $secret) {
            $this->assertStringNotContainsString($secret, $body);
        }

        $this->assertNotEmpty($logs, 'Kegagalan invalidasi harus tercatat dengan konteks aman.');
        $allLogs = implode("\n", $logs);

        foreach ($secrets as $secret) {
            $this->assertStringNotContainsString($secret, $allLogs);
        }
    }
}
