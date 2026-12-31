<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\AuditLog;
use App\Models\Role;
use App\Models\User;
use App\Services\AuthService;
use App\Services\IdentityService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Illuminate\Log\Events\MessageLogged;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;
use Tests\Support\Phase1CFixtures;
use Tests\TestCase;

/**
 * Phase 1C — AUT-01/AUT-04: login username/HP, keamanan login, sesi Sanctum,
 * gate wajib ganti kata sandi, dan audit tanpa identitas mentah.
 */
class AuthFlowTest extends TestCase
{
    use Phase1CFixtures;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->configureIdentityForTests();
        $this->seedMvpRoles();
    }

    public function test_login_with_username_returns_user_payload_and_audits_without_secret(): void
    {
        $user = $this->makeUser([
            'username' => 'budi.login',
            'password' => 'KunciLogin123!',
        ]);
        $this->assignRole($user, Role::CODE_WARGA);

        $response = $this->withHeaders($this->statefulHeaders())
            ->postJson('/api/v1/auth/login', [
                'identifier' => '  budi.login  ',
                'password' => 'KunciLogin123!',
            ]);

        $response->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('message', 'Berhasil masuk.')
            ->assertJsonPath('data.user.username', 'budi.login')
            ->assertJsonPath('data.user.mustChangePassword', false)
            ->assertJsonPath('data.user.roles.0.code', Role::CODE_WARGA);
        $response->assertCookie(config('session.cookie'));

        $body = (string) $response->getContent();
        $this->assertStringNotContainsString('KunciLogin123!', $body);
        $this->assertStringNotContainsString('password', $body);
        $this->assertStringNotContainsString('phone_ciphertext', $body);

        $this->assertTrue(Auth::guard('web')->check());

        $fresh = $user->fresh();
        $this->assertNotNull($fresh?->last_login_at);
        $this->assertSame(0, (int) $fresh?->failed_login_count);
        $this->assertNull($fresh?->locked_until);

        $audit = AuditLog::query()->where('action', 'auth.login')->firstOrFail();
        $this->assertSame((int) $user->getKey(), (int) $audit->user_id);
        $this->assertStringNotContainsString('budi.login', json_encode($audit->toArray(), JSON_THROW_ON_ERROR));
        $this->assertStringNotContainsString('KunciLogin123!', json_encode($audit->toArray(), JSON_THROW_ON_ERROR));
    }

    public function test_login_with_phone_accepts_normalized_variants_and_hides_identity(): void
    {
        $phone = app(IdentityService::class)->phone('081234567890');
        $user = $this->makeUser([
            'username' => 'warga.hp',
            'phone_ciphertext' => $phone['ciphertext'],
            'phone_hmac' => $phone['hmac'],
            'password' => 'KunciHp12345!',
        ]);

        foreach (['081234567890', '+62 812-3456-7890', '62812.3456.7890'] as $identifier) {
            Auth::guard('web')->logout();

            $response = $this->postJson('/api/v1/auth/login', [
                'identifier' => $identifier,
                'password' => 'KunciHp12345!',
            ]);

            $response->assertOk()
                ->assertJsonPath('data.user.id', (int) $user->getKey())
                ->assertJsonPath('data.user.username', 'warga.hp');

            $content = (string) $response->getContent();
            $this->assertStringNotContainsString('081234567890', $content);
            $this->assertStringNotContainsString($identifier, $content);
        }

        $fresh = $user->fresh();
        $this->assertStringNotContainsString('081234567890', (string) $fresh?->phone_ciphertext);
        $this->assertSame(32, strlen((string) $fresh?->phone_hmac));
    }

    public function test_failed_login_is_generic_for_unknown_wrong_password_and_inactive_accounts(): void
    {
        $active = $this->makeUser([
            'username' => 'aktif.user',
            'password' => 'BenarSekali123!',
            'failed_login_count' => 0,
        ]);

        $inactiveUsers = [];
        foreach ([
            User::STATUS_PENDING,
            User::STATUS_SUSPENDED,
            User::STATUS_DISABLED,
        ] as $status) {
            $inactiveUsers[$status] = $this->makeUser([
                'username' => 'user.'.$status,
                'password' => 'BenarSekali123!',
                'account_status' => $status,
            ]);
        }

        $attempts = [
            ['identifier' => 'tidak.ada', 'password' => 'apapun12345'],
            ['identifier' => 'aktif.user', 'password' => 'salah-password'],
            ['identifier' => 'user.pending', 'password' => 'BenarSekali123!'],
            ['identifier' => 'user.suspended', 'password' => 'BenarSekali123!'],
            ['identifier' => 'user.disabled', 'password' => 'BenarSekali123!'],
        ];

        foreach ($attempts as $attempt) {
            $response = $this->postJson('/api/v1/auth/login', $attempt);

            $response->assertUnauthorized()
                ->assertJsonPath('success', false)
                ->assertJsonPath('message', 'Kredensial tidak valid.')
                ->assertJsonPath('code', 'AUTH_FAILED');

            $this->assertFalse(Auth::guard('web')->check());
        }

        // Hanya akun aktif yang salah password yang menghitung kegagalan.
        $this->assertSame(1, (int) $active->fresh()?->failed_login_count);
        $this->assertNull($active->fresh()?->last_login_at);

        foreach ($inactiveUsers as $status => $user) {
            $fresh = $user->fresh();
            $this->assertSame(0, (int) $fresh?->failed_login_count, $status);
            $this->assertNull($fresh?->last_login_at, $status);
            $this->assertNull($fresh?->locked_until, $status);
        }

        // Audit kegagalan tidak memuat identifier mentah.
        $audits = AuditLog::query()->where('action', 'auth.login_failed')->get();
        $this->assertGreaterThanOrEqual(5, $audits->count());
        $serialized = json_encode($audits->toArray(), JSON_THROW_ON_ERROR);
        foreach (['tidak.ada', 'aktif.user', 'user.pending', 'user.suspended', 'user.disabled'] as $identifier) {
            $this->assertStringNotContainsString($identifier, $serialized);
        }
        $this->assertStringNotContainsString('salah-password', $serialized);
        $this->assertStringNotContainsString('BenarSekali123!', $serialized);
    }

    public function test_account_locks_after_five_failures_and_recovers_after_lock_expires(): void
    {
        $user = $this->makeUser([
            'username' => 'terkunci.user',
            'password' => 'KunciBenar123!',
        ]);

        for ($attempt = 1; $attempt <= 4; $attempt++) {
            $this->postJson('/api/v1/auth/login', [
                'identifier' => 'terkunci.user',
                'password' => 'KunciSalah123!',
            ])->assertUnauthorized()->assertJsonPath('code', 'AUTH_FAILED');

            $this->assertSame($attempt, (int) $user->fresh()?->failed_login_count);
            $this->assertNull($user->fresh()?->locked_until);
        }

        $fifth = $this->postJson('/api/v1/auth/login', [
            'identifier' => 'terkunci.user',
            'password' => 'KunciSalah123!',
        ]);

        $fifth->assertStatus(429)
            ->assertJsonPath('code', 'AUTH_LOCKED');
        $this->assertTrue($fifth->headers->has('Retry-After'));

        $locked = $user->fresh();
        $this->assertSame(5, (int) $locked?->failed_login_count);
        $this->assertNotNull($locked?->locked_until);
        $this->assertTrue($locked->locked_until->isFuture());

        // Selama terkunci, kredensial benar pun ditolak.
        $this->postJson('/api/v1/auth/login', [
            'identifier' => 'terkunci.user',
            'password' => 'KunciBenar123!',
        ])->assertStatus(429)->assertJsonPath('code', 'AUTH_LOCKED');

        $this->assertNull($user->fresh()?->last_login_at);
        $this->assertFalse(Auth::guard('web')->check());

        $this->travel(16)->minutes();

        $this->postJson('/api/v1/auth/login', [
            'identifier' => 'terkunci.user',
            'password' => 'KunciBenar123!',
        ])->assertOk()->assertJsonPath('data.user.username', 'terkunci.user');

        $recovered = $user->fresh();
        $this->assertSame(0, (int) $recovered?->failed_login_count);
        $this->assertNull($recovered?->locked_until);
        $this->assertNotNull($recovered?->last_login_at);

        $this->travelBack();
    }

    public function test_failure_count_in_old_window_is_reset_after_fifteen_minutes(): void
    {
        $user = $this->makeUser([
            'username' => 'jendela.user',
            'password' => 'KunciBenar123!',
        ]);

        for ($attempt = 1; $attempt <= 4; $attempt++) {
            $this->postJson('/api/v1/auth/login', [
                'identifier' => 'jendela.user',
                'password' => 'KunciSalah123!',
            ])->assertUnauthorized();
        }

        $this->travel(16)->minutes();

        $this->postJson('/api/v1/auth/login', [
            'identifier' => 'jendela.user',
            'password' => 'KunciSalah123!',
        ])->assertUnauthorized()->assertJsonPath('code', 'AUTH_FAILED');

        $fresh = $user->fresh();
        $this->assertSame(1, (int) $fresh?->failed_login_count);
        $this->assertNull($fresh?->locked_until);

        $this->travelBack();
    }

    public function test_ip_rate_limit_rejects_after_configured_attempts(): void
    {
        config([
            'auth.login.ip_max_attempts' => 2,
            'auth.login.ip_decay_seconds' => 900,
        ]);
        RateLimiter::clear('login-ip:'.hash('sha256', '127.0.0.1'));

        $this->makeUser([
            'username' => 'korban.ip',
            'password' => 'KunciBenar123!',
        ]);

        $this->postJson('/api/v1/auth/login', [
            'identifier' => 'user.satu',
            'password' => 'salah12345',
        ])->assertUnauthorized();

        $this->postJson('/api/v1/auth/login', [
            'identifier' => 'user.dua',
            'password' => 'salah12345',
        ])->assertUnauthorized();

        $blocked = $this->postJson('/api/v1/auth/login', [
            'identifier' => 'korban.ip',
            'password' => 'KunciBenar123!',
        ]);

        $blocked->assertStatus(429)
            ->assertJsonPath('code', 'AUTH_RATE_LIMITED');
        $this->assertTrue($blocked->headers->has('Retry-After'));

        // Kredensial benar pun tertahan oleh rate limit IP.
        $this->postJson('/api/v1/auth/login', [
            'identifier' => 'korban.ip',
            'password' => 'KunciBenar123!',
        ])->assertStatus(429)->assertJsonPath('code', 'AUTH_RATE_LIMITED');
    }

    public function test_me_requires_auth_and_returns_only_currently_active_role_assignments(): void
    {
        $this->getJson('/api/v1/auth/me')->assertUnauthorized();

        $rw = $this->makeRw('RWA');
        $rt = $this->makeRt($rw, '01');
        $user = $this->makeHouseholdUser($rw, $rt);

        $this->assignRole($user, Role::CODE_KETUA_RT, $rw, $rt, [
            'valid_from' => now()->subDay()->toDateString(),
            'valid_until' => now()->addMonth()->toDateString(),
        ]);
        $this->assignRole($user, Role::CODE_BENDAHARA_RT, $rw, $rt, [
            'valid_from' => now()->subMonths(2)->toDateString(),
            'valid_until' => now()->subDay()->toDateString(),
        ]);
        $this->assignRole($user, Role::CODE_SEKRETARIS_RT, $rw, $rt, [
            'valid_from' => now()->addDay()->toDateString(),
        ]);

        $response = $this->actingAsUser($user, 'web')->getJson('/api/v1/auth/me');

        $response->assertOk()
            ->assertJsonPath('data.id', (int) $user->getKey())
            ->assertJsonPath('data.username', $user->username)
            ->assertJsonPath('data.mustChangePassword', false)
            ->assertJsonPath('data.roles.0.code', Role::CODE_KETUA_RT)
            ->assertJsonPath('data.roles.0.scope.rwId', (int) $rw->getKey())
            ->assertJsonPath('data.roles.0.scope.rtId', (int) $rt->getKey());

        $codes = collect($response->json('data.roles'))->pluck('code')->all();
        $this->assertSame([Role::CODE_KETUA_RT, Role::CODE_WARGA], $codes);
    }

    public function test_inactive_account_is_blocked_when_status_changes_mid_session(): void
    {
        $user = $this->makeUser(['account_status' => User::STATUS_ACTIVE]);

        $this->actingAsUser($user, 'web')->getJson('/api/v1/auth/me')->assertOk();

        $user->forceFill(['account_status' => User::STATUS_SUSPENDED])->save();

        $this->getJson('/api/v1/auth/me')
            ->assertForbidden()
            ->assertJsonPath('code', 'ACCOUNT_INACTIVE');

        $this->assertFalse(Auth::guard('web')->check());
    }

    public function test_forced_password_change_blocks_business_endpoints_until_password_is_changed(): void
    {
        $rw = $this->makeRw('RWB');
        $user = $this->makeHouseholdUser($rw, $this->makeRt($rw, '01'), null, [
            'password' => 'Sementara123!',
            'must_change_password' => true,
        ]);
        $this->assignRole($user, Role::CODE_KETUA_RW, $rw);

        $this->actingAsUser($user, 'web');

        $this->getJson('/api/v1/auth/me')
            ->assertOk()
            ->assertJsonPath('data.mustChangePassword', true);

        // Endpoint bisnis ditolak oleh gate backend (bukan sekadar menu frontend).
        $this->getJson('/api/v1/users')
            ->assertForbidden()
            ->assertJsonPath('code', 'MUST_CHANGE_PASSWORD');

        $this->getJson('/api/v1/kk-claims')
            ->assertForbidden()
            ->assertJsonPath('code', 'MUST_CHANGE_PASSWORD');

        // Validasi ganti sandi.
        $this->postJson('/api/v1/auth/change-password', [
            'current_password' => 'SalahSekali123!',
            'password' => 'PasswordBaru123!',
            'password_confirmation' => 'PasswordBaru123!',
        ])->assertUnprocessable()->assertJsonValidationErrors('current_password');

        $this->postJson('/api/v1/auth/change-password', [
            'current_password' => 'Sementara123!',
            'password' => 'Sementara123!',
            'password_confirmation' => 'Sementara123!',
        ])->assertUnprocessable()->assertJsonValidationErrors('password');

        $this->postJson('/api/v1/auth/change-password', [
            'current_password' => 'Sementara123!',
            'password' => 'PasswordBaru123!',
            'password_confirmation' => 'PasswordBeda123!',
        ])->assertUnprocessable()->assertJsonValidationErrors('password');

        $this->postJson('/api/v1/auth/change-password', [
            'current_password' => 'Sementara123!',
            'password' => 'PasswordBaru123!',
            'password_confirmation' => 'PasswordBaru123!',
        ])->assertOk()
            ->assertJsonPath('data.mustChangePassword', false);

        $fresh = $user->fresh();
        $this->assertFalse((bool) $fresh?->must_change_password);
        $this->assertNotNull($fresh?->password_changed_at);
        $this->assertTrue(Hash::check('PasswordBaru123!', (string) $fresh?->password));
        $this->assertFalse(Hash::check('Sementara123!', (string) $fresh?->password));

        $this->getJson('/api/v1/users')->assertOk();

        $audit = AuditLog::query()->where('action', 'auth.password_changed')->firstOrFail();
        $serialized = json_encode($audit->toArray(), JSON_THROW_ON_ERROR);
        $this->assertStringNotContainsString('Sementara123!', $serialized);
        $this->assertStringNotContainsString('PasswordBaru123!', $serialized);
    }

    public function test_change_password_invalidates_other_sessions_tokens_and_remember_token(): void
    {
        $user = $this->makeUser([
            'password' => 'LamaSekali123!',
            'must_change_password' => true,
        ]);
        $oldRemember = $user->remember_token;
        $token = $user->createToken('sesi-lain')->plainTextToken;

        DB::table('sessions')->insert([
            'id' => 'sesi-lama-'.Str::lower(Str::random(8)),
            'user_id' => $user->getKey(),
            'ip_address' => '127.0.0.1',
            'user_agent' => 'test',
            'payload' => 'payload',
            'last_activity' => now()->getTimestamp(),
        ]);

        $this->actingAsUser($user, 'web');

        $this->postJson('/api/v1/auth/change-password', [
            'current_password' => 'LamaSekali123!',
            'password' => 'BaruSekali123!',
            'password_confirmation' => 'BaruSekali123!',
        ])->assertOk();

        $this->assertSame(0, DB::table('sessions')->where('user_id', $user->getKey())->count());
        $this->assertSame(0, $user->tokens()->count());
        $this->assertNotSame($oldRemember, $user->fresh()?->remember_token);
        $this->assertNotNull($token);
    }

    public function test_change_password_keeps_current_session_and_removes_other_sessions(): void
    {
        $user = $this->makeUser([
            'password' => 'LamaSekali123!',
            'must_change_password' => true,
            'remember_token' => 'remember-awal-aman',
        ]);
        $user->createToken('token-lama');
        $now = now()->getTimestamp();

        DB::table('sessions')->insert([
            [
                'id' => 'sesi-sekarang',
                'user_id' => $user->getKey(),
                'ip_address' => '127.0.0.1',
                'user_agent' => 'test',
                'payload' => 'payload',
                'last_activity' => $now,
            ],
            [
                'id' => 'sesi-lain',
                'user_id' => $user->getKey(),
                'ip_address' => '127.0.0.1',
                'user_agent' => 'test',
                'payload' => 'payload',
                'last_activity' => $now,
            ],
        ]);

        $request = Request::create('/api/v1/auth/change-password', 'POST', server: ['REMOTE_ADDR' => '127.0.0.1']);
        $updated = app(AuthService::class)->changePassword(
            $user,
            'LamaSekali123!',
            'BaruSekali123!',
            'sesi-sekarang',
            $request,
        );

        $this->assertFalse((bool) $updated->must_change_password);
        $this->assertTrue(Hash::check('BaruSekali123!', (string) $updated->getAttribute('password')));
        $this->assertDatabaseHas('sessions', ['id' => 'sesi-sekarang', 'user_id' => $user->getKey()]);
        $this->assertDatabaseMissing('sessions', ['id' => 'sesi-lain']);
        $this->assertSame(0, $user->tokens()->count());
        $this->assertNotSame('remember-awal-aman', $updated->remember_token);
    }

    public function test_change_password_fails_closed_when_session_deletion_fails(): void
    {
        $this->assertChangePasswordFailsWhenDeletionFails('sessions');
    }

    public function test_change_password_fails_closed_when_token_deletion_fails(): void
    {
        $this->assertChangePasswordFailsWhenDeletionFails('personal_access_tokens');
    }

    public function test_logout_clears_authenticated_session_and_is_audited(): void
    {
        $user = $this->makeUser(['username' => 'keluar.user']);

        $this->actingAsUser($user, 'web');

        $this->getJson('/api/v1/auth/me')->assertOk();

        $this->postJson('/api/v1/auth/logout')
            ->assertOk()
            ->assertJsonPath('message', 'Berhasil keluar.');

        $this->assertFalse(Auth::guard('web')->check());

        $this->getJson('/api/v1/auth/me')->assertUnauthorized();

        $audit = AuditLog::query()->where('action', 'auth.logout')->firstOrFail();
        $this->assertSame((int) $user->getKey(), (int) $audit->entity_id);
    }

    public function test_login_then_me_then_logout_flow_uses_cookie_session(): void
    {
        $user = $this->makeUser([
            'username' => 'alur.sesi',
            'password' => 'AlurSesi123!',
        ]);

        $headers = $this->statefulHeaders();

        $this->withHeaders($headers)->postJson('/api/v1/auth/login', [
            'identifier' => 'alur.sesi',
            'password' => 'AlurSesi123!',
        ])->assertOk();

        $this->withHeaders($headers)->getJson('/api/v1/auth/me')
            ->assertOk()
            ->assertJsonPath('data.username', 'alur.sesi');

        $this->withHeaders($headers)->postJson('/api/v1/auth/logout')->assertOk();

        $this->withHeaders($headers)->getJson('/api/v1/auth/me')->assertUnauthorized();
    }

    private function assertChangePasswordFailsWhenDeletionFails(string $failingTable): void
    {
        $user = $this->makeUser([
            'password' => 'LamaSekali123!',
            'must_change_password' => true,
            'remember_token' => 'remember-awal-aman',
        ]);
        $oldPasswordHash = (string) $user->getRawOriginal('password');
        $token = $user->createToken('token-lama')->plainTextToken;
        $tokenId = (int) $user->tokens()->firstOrFail()->getKey();
        $sessionId = 'sesi-lama-'.substr(md5($failingTable), 0, 8);

        DB::table('sessions')->insert([
            'id' => $sessionId,
            'user_id' => $user->getKey(),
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
        $this->failDeleteQueriesFor($failingTable, (int) $user->getKey(), $secretFailure);

        $response = $this->actingAsUser($user, 'web')
            ->withHeaders(['X-Request-ID' => 'req-ganti-gagal-0001'])
            ->postJson('/api/v1/auth/change-password', [
                'current_password' => 'LamaSekali123!',
                'password' => 'BaruSekali123!',
                'password_confirmation' => 'BaruSekali123!',
            ]);

        $response->assertStatus(500)
            ->assertJsonPath('success', false)
            ->assertJsonPath('code', 'SESSION_INVALIDATION_FAILED')
            ->assertJsonPath('message', 'Gagal mengakhiri sesi pengguna. Silakan coba lagi.');

        $body = (string) $response->getContent();
        $fresh = $user->fresh();
        $this->assertNotNull($fresh);
        $this->assertSame($oldPasswordHash, (string) $fresh->getRawOriginal('password'));
        $this->assertTrue(Hash::check('LamaSekali123!', (string) $fresh->getAttribute('password')));
        $this->assertFalse(Hash::check('BaruSekali123!', (string) $fresh->getAttribute('password')));
        $this->assertTrue((bool) $fresh->must_change_password);
        $this->assertNull($fresh->password_changed_at);
        $this->assertSame('remember-awal-aman', $fresh->remember_token);
        $this->assertDatabaseHas('sessions', ['id' => $sessionId, 'user_id' => $user->getKey()]);
        $this->assertDatabaseHas('personal_access_tokens', ['id' => $tokenId]);
        $this->assertSame(
            0,
            AuditLog::query()
                ->where('action', 'auth.password_changed')
                ->where('entity_id', $user->getKey())
                ->count(),
        );

        $secrets = [
            'LamaSekali123!',
            'BaruSekali123!',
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

    /**
     * @return array<string, string>
     */
    private function statefulHeaders(): array
    {
        return [
            'Referer' => 'http://localhost:3000/',
            'Origin' => 'http://localhost:3000',
        ];
    }
}
