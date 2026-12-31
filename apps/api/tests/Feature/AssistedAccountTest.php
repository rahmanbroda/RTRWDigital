<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\AuditLog;
use App\Models\KkClaim;
use App\Models\Role;
use App\Models\Rt;
use App\Models\Rw;
use App\Models\User;
use App\Services\IdentityService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Tests\Support\Phase1CFixtures;
use Tests\TestCase;

/**
 * Phase 1C — AUT-03/AUT-04/AUT-05: akun KK bantuan pengurus, password awal
 * acak sekali tampil, wajib ganti kata sandi, satu akun utama per KK, dan
 * penambahan role pengurus pada akun yang sama.
 */
class AssistedAccountTest extends TestCase
{
    use Phase1CFixtures;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->configureIdentityForTests();
        $this->seedMvpRoles();
    }

    public function test_ketua_rt_creates_assisted_account_with_one_time_password_and_forced_change(): void
    {
        $rw = $this->makeRw('RWA');
        $rt = $this->makeRt($rw, '01');
        $household = $this->makeHousehold($rw, $rt, '3201111111110001');

        $ketuaRt = $this->makeUser();
        $this->assignRole($ketuaRt, Role::CODE_KETUA_RT, $rw, $rt);

        $response = $this->actingAsUser($ketuaRt)
            ->postJson("/api/v1/households/{$household->getKey()}/account", [
                'username' => 'warga.bantu',
                'phone' => '0812-9876-5432',
                'email' => 'bantu@example.test',
            ])
            ->assertCreated()
            ->assertJsonPath('data.account.username', 'warga.bantu')
            ->assertJsonPath('data.account.householdId', (int) $household->getKey())
            ->assertJsonPath('data.account.mustChangePassword', true)
            ->assertJsonPath('data.account.roles.0.code', Role::CODE_WARGA);

        $temporaryPassword = (string) $response->json('data.temporaryPassword');
        $userId = (int) $response->json('data.account.id');
        $this->assertSame(16, strlen($temporaryPassword));

        $body = (string) $response->getContent();
        $this->assertStringNotContainsString('0812-9876-5432', $body);
        $this->assertStringNotContainsString('6281298765432', $body);
        $this->assertStringNotContainsString('phone_ciphertext', $body);
        $this->assertStringNotContainsString('phone_hmac', $body);

        $user = User::query()->findOrFail($userId);
        $this->assertSame((int) $household->getKey(), (int) $user->household_id);
        $this->assertSame(User::STATUS_ACTIVE, $user->account_status);
        $this->assertTrue($user->must_change_password);
        $this->assertSame((int) $ketuaRt->getKey(), (int) $user->created_by);
        $this->assertNull($user->password_changed_at);
        $this->assertTrue(Hash::check($temporaryPassword, (string) $user->getAttribute('password')));
        $this->assertNotSame($temporaryPassword, $user->getRawOriginal('password'));
        $this->assertStringStartsWith('$2y$', (string) $user->getRawOriginal('password'));
        $this->assertStringNotContainsString($temporaryPassword, (string) $user->getRawOriginal('password'));

        $this->assertSame(1, User::query()->where('household_id', $household->getKey())->count());
        $this->assertSame((int) $user->getKey(), (int) User::query()->where('household_id', $household->getKey())->value('id'));
        $this->assertTrue($user->hasRole(Role::CODE_WARGA));

        $identity = app(IdentityService::class);
        $phone = $identity->phone('081298765432');
        $this->assertSame($phone['hmac'], $user->phone_hmac);
        $this->assertSame(32, strlen((string) $user->phone_hmac));
        $this->assertStringStartsWith('gcm:v1:1:', (string) $user->phone_ciphertext);
        $this->assertStringNotContainsString('081298765432', (string) $user->phone_ciphertext);
        $this->assertSame('081298765432', $identity->decryptCiphertext((string) $user->phone_ciphertext));

        $audit = AuditLog::query()->where('action', 'account.assisted_created')->firstOrFail();
        $this->assertSame((int) $ketuaRt->getKey(), (int) $audit->user_id);
        $this->assertSame((int) $user->getKey(), (int) $audit->entity_id);
        $this->assertSame((int) $rw->getKey(), (int) $audit->rw_id);
        $this->assertSame((int) $rt->getKey(), (int) $audit->rt_id);
        $this->assertNotNull($audit->request_id);
        $this->assertTrue((bool) $audit->after_data['must_change_password']);
        $this->assertAuditRowsDoNotContain([
            $temporaryPassword,
            (string) $user->getRawOriginal('password'),
            '081298765432',
            (string) $user->phone_ciphertext,
            bin2hex((string) $user->phone_hmac),
        ]);

        // Akun utama kedua untuk KK yang sama selalu ditolak.
        $second = $this->actingAsUser($ketuaRt)
            ->postJson("/api/v1/households/{$household->getKey()}/account", [
                'username' => 'warga.kedua',
            ])
            ->assertConflict()
            ->assertJsonPath('code', 'KK_ALREADY_CLAIMED');
        $this->assertSame(1, User::query()->where('household_id', $household->getKey())->count());
        $this->assertNotNull($second);

        // Login dengan sandi sementara lalu wajib ganti sandi sebelum fitur lain.
        Auth::forgetGuards();
        $this->withHeaders($this->statefulHeaders())
            ->postJson('/api/v1/auth/login', [
                'identifier' => 'warga.bantu',
                'password' => $temporaryPassword,
            ])
            ->assertOk()
            ->assertJsonPath('data.user.mustChangePassword', true)
            ->assertJsonPath('data.user.householdId', (int) $household->getKey());

        $this->getJson('/api/v1/auth/me')
            ->assertOk()
            ->assertJsonPath('data.mustChangePassword', true);

        $this->getJson('/api/v1/kk-claims')
            ->assertForbidden()
            ->assertJsonPath('code', 'MUST_CHANGE_PASSWORD');

        $newPassword = 'SandiBaruAman123!';
        $this->postJson('/api/v1/auth/change-password', [
            'current_password' => $temporaryPassword,
            'password' => $newPassword,
            'password_confirmation' => $newPassword,
        ])->assertOk()
            ->assertJsonPath('data.mustChangePassword', false);

        $this->getJson('/api/v1/kk-claims')->assertOk();

        $user->refresh();
        $this->assertFalse($user->must_change_password);
        $this->assertNotNull($user->password_changed_at);
        $this->assertTrue(Hash::check($newPassword, (string) $user->getAttribute('password')));
        $this->assertFalse(Hash::check($temporaryPassword, (string) $user->getAttribute('password')));

        // Nomor HP terenkripsi dapat dipakai login setelah sandi diganti.
        Auth::forgetGuards();
        $this->postJson('/api/v1/auth/login', [
            'identifier' => '0812-9876-5432',
            'password' => $newPassword,
        ])->assertOk()
            ->assertJsonPath('data.user.id', $userId);
    }

    public function test_assisted_account_creation_is_limited_to_scoped_rw_and_rt_admins(): void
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
            $household = $this->makeHousehold($rwA, $rtA1);
            $response = $this->actingAsUser($actor)
                ->postJson("/api/v1/households/{$household->getKey()}/account")
                ->assertCreated()
                ->assertJsonPath('data.account.householdId', (int) $household->getKey());

            $this->assertSame(
                1,
                User::query()->where('household_id', $household->getKey())->count(),
            );
            $this->assertNotEmpty($response->json('data.temporaryPassword'));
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

        foreach ([$bendaharaRwA, $bendaharaRtA1, $ketuaRtA2, $ketuaRwB, $warga] as $denied) {
            $household = $this->makeHousehold($rwA, $rtA1);
            $this->actingAsUser($denied)
                ->postJson("/api/v1/households/{$household->getKey()}/account")
                ->assertForbidden()
                ->assertJsonPath('code', 'FORBIDDEN');
            $this->assertSame(
                0,
                User::query()->where('household_id', $household->getKey())->count(),
            );
        }

        // Ketua RT A1 tidak boleh membuat akun untuk KK di RT A2.
        $householdA2 = $this->makeHousehold($rwA, $rtA2);
        $this->actingAsUser($ketuaRtA1)
            ->postJson("/api/v1/households/{$householdA2->getKey()}/account")
            ->assertForbidden();
        $this->assertSame(0, User::query()->where('household_id', $householdA2->getKey())->count());

        // KK di RW B tidak boleh disentuh pengurus RW A.
        $householdB = $this->makeHousehold($rwB, $rtB1);
        $this->actingAsUser($ketuaRwA)
            ->postJson("/api/v1/households/{$householdB->getKey()}/account")
            ->assertForbidden();
        $this->assertSame(0, User::query()->where('household_id', $householdB->getKey())->count());
    }

    public function test_username_generation_validation_and_inactive_household_rules(): void
    {
        $rw = $this->makeRw('RWA');
        $rt = $this->makeRt($rw, '01');
        $ketuaRt = $this->makeUser();
        $this->assignRole($ketuaRt, Role::CODE_KETUA_RT, $rw, $rt);

        $household1 = $this->makeHousehold($rw, $rt);
        $generated = $this->actingAsUser($ketuaRt)
            ->postJson("/api/v1/households/{$household1->getKey()}/account", [])
            ->assertCreated();

        $generatedUsername = (string) $generated->json('data.account.username');
        $this->assertMatchesRegularExpression('/^warga-[a-z0-9]{10}$/', $generatedUsername);
        $this->assertSame(16, strlen((string) $generated->json('data.temporaryPassword')));

        // Username bentrok ditolak tanpa membuat akun.
        $household2 = $this->makeHousehold($rw, $rt);
        $this->actingAsUser($ketuaRt)
            ->postJson("/api/v1/households/{$household2->getKey()}/account", [
                'username' => $generatedUsername,
            ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('username');
        $this->assertSame(0, User::query()->where('household_id', $household2->getKey())->count());

        // Email, nomor HP, dan format nomor HP divalidasi.
        $this->makeUser(['email' => 'terpakai@example.test']);
        $this->actingAsUser($ketuaRt)
            ->postJson("/api/v1/households/{$household2->getKey()}/account", [
                'email' => 'terpakai@example.test',
            ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('email');

        $this->actingAsUser($ketuaRt)
            ->postJson("/api/v1/households/{$household2->getKey()}/account", [
                'phone' => 'bukan-nomor',
            ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('phone');

        $this->actingAsUser($ketuaRt)
            ->postJson("/api/v1/households/{$household2->getKey()}/account", [
                'username' => 'x',
            ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('username');

        $this->assertSame(0, User::query()->where('household_id', $household2->getKey())->count());

        // KK tidak aktif ditolak oleh service (422).
        $inactive = $this->makeHousehold($rw, $rt, null, [
            'household_status' => 'inactive',
        ]);
        $this->actingAsUser($ketuaRt)
            ->postJson("/api/v1/households/{$inactive->getKey()}/account", [
                'username' => 'kk.nonaktif',
            ])
            ->assertUnprocessable()
            ->assertJsonPath('success', false);
        $this->assertSame(0, User::query()->where('household_id', $inactive->getKey())->count());

        // Pembuatan valid dengan data opsional tetap berhasil.
        $this->actingAsUser($ketuaRt)
            ->postJson("/api/v1/households/{$household2->getKey()}/account", [
                'username' => 'warga.valid',
                'email' => 'valid.baru@example.test',
                'phone' => '085611223344',
            ])
            ->assertCreated()
            ->assertJsonPath('data.account.username', 'warga.valid');
        $this->assertSame(1, User::query()->where('household_id', $household2->getKey())->count());
    }

    public function test_soft_deleted_household_account_still_blocks_new_main_account(): void
    {
        $rw = $this->makeRw('RWA');
        $rt = $this->makeRt($rw, '01');
        $kk = '3202222222220001';
        $nik = '3202222222220002';
        $household = $this->makeHousehold($rw, $rt, $kk);
        $this->makeResident($rw, $household, $nik, 'Kepala Keluarga');

        $ketuaRt = $this->makeUser();
        $this->assignRole($ketuaRt, Role::CODE_KETUA_RT, $rw, $rt);

        $existing = $this->makeHouseholdUser($rw, $rt, $household);
        $existing->delete();

        $this->actingAsUser($ketuaRt)
            ->postJson("/api/v1/households/{$household->getKey()}/account", [
                'username' => 'warga.baru',
            ])
            ->assertConflict()
            ->assertJsonPath('code', 'KK_ALREADY_CLAIMED');

        // Registrasi mandiri existing juga ditolak meski akun lama soft-deleted.
        $payload = [
            'username' => 'klaim.baru',
            'password' => 'KlaimAman123!',
            'password_confirmation' => 'KlaimAman123!',
            'claim_type' => KkClaim::TYPE_EXISTING,
            'kk_number' => $kk,
            'claimant_nik' => $nik,
            'claimant_name' => 'Pemohon Lama',
            'requested_rt_id' => $rt->getKey(),
        ];
        $this->postJson('/api/v1/auth/register', $payload)
            ->assertConflict()
            ->assertJsonPath('code', 'KK_ALREADY_CLAIMED');

        $this->assertSame(1, User::withTrashed()->where('household_id', $household->getKey())->count());
        $this->assertFalse(User::query()->where('username', 'klaim.baru')->exists());
    }

    public function test_assisted_account_can_receive_extra_officer_roles_in_same_scope(): void
    {
        $rw = $this->makeRw('RWA');
        $rt = $this->makeRt($rw, '01');
        $household = $this->makeHousehold($rw, $rt);

        $ketuaRt = $this->makeUser();
        $this->assignRole($ketuaRt, Role::CODE_KETUA_RT, $rw, $rt);
        $ketuaRw = $this->makeUser();
        $this->assignRole($ketuaRw, Role::CODE_KETUA_RW, $rw);

        $created = $this->actingAsUser($ketuaRt)
            ->postJson("/api/v1/households/{$household->getKey()}/account", [
                'username' => 'warga.pengurus',
            ])
            ->assertCreated();

        $user = User::query()->findOrFail((int) $created->json('data.account.id'));
        $this->assertTrue($user->hasRole(Role::CODE_WARGA));

        $this->actingAsUser($ketuaRw)
            ->postJson("/api/v1/users/{$user->getKey()}/roles", [
                'role_code' => Role::CODE_KETUA_RT,
                'rt_id' => $rt->getKey(),
            ])
            ->assertCreated()
            ->assertJsonPath('data.role.code', Role::CODE_KETUA_RT)
            ->assertJsonPath('data.scope.rwId', (int) $rw->getKey())
            ->assertJsonPath('data.scope.rtId', (int) $rt->getKey());

        $this->assertSame(1, User::query()->where('household_id', $household->getKey())->count());
        $this->assertSame(2, $user->fresh()->activeAssignments()->count());

        $me = $this->actingAsUser($user->fresh())
            ->getJson('/api/v1/auth/me')
            ->assertOk()
            ->assertJsonPath('data.householdId', (int) $household->getKey())
            ->assertJsonPath('data.mustChangePassword', true)
            ->assertJsonPath('data.roles.0.code', Role::CODE_KETUA_RT)
            ->assertJsonPath('data.roles.0.scope.rwId', (int) $rw->getKey())
            ->assertJsonPath('data.roles.0.scope.rtId', (int) $rt->getKey())
            ->assertJsonPath('data.roles.1.code', Role::CODE_WARGA)
            ->assertJsonPath('data.roles.1.scope.rwId', null)
            ->assertJsonPath('data.roles.1.scope.rtId', null);
        $this->assertCount(2, $me->json('data.roles'));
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

    /**
     * @param  list<string>  $needles
     */
    private function assertAuditRowsDoNotContain(array $needles): void
    {
        $rows = DB::table('audit_logs')
            ->select(['action', 'entity_type', 'entity_id', 'before_data', 'after_data', 'user_id', 'rw_id', 'rt_id', 'request_id'])
            ->get();
        $serialized = json_encode($rows, JSON_THROW_ON_ERROR);

        foreach ($needles as $needle) {
            if ($needle !== '') {
                $this->assertStringNotContainsString($needle, $serialized);
            }
        }

        $this->assertGreaterThan(0, AuditLog::query()->count());
    }
}
