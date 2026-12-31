<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\AuditLog;
use App\Models\Role;
use App\Models\UserRole;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Auth;
use Tests\Support\Phase1CFixtures;
use Tests\TestCase;

/**
 * Phase 1C — pengelolaan akun & role oleh Ketua RW, batas scope RT/RW,
 * validitas tanggal penugasan, deduplikasi scope nullable, dan pencabutan role.
 */
class AccountManagementTest extends TestCase
{
    use Phase1CFixtures;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->configureIdentityForTests();
        $this->seedMvpRoles();
    }

    public function test_account_list_is_scoped_by_rw_and_rt_and_denied_for_non_admins(): void
    {
        $rwA = $this->makeRw('RWA');
        $rtA1 = $this->makeRt($rwA, '01');
        $rtA2 = $this->makeRt($rwA, '02');
        $rwB = $this->makeRw('RWB');
        $rtB1 = $this->makeRt($rwB, '01');

        $ketuaRwA = $this->makeUser(['username' => 'ketua.rwa']);
        $this->assignRole($ketuaRwA, Role::CODE_KETUA_RW, $rwA);
        $ketuaRwB = $this->makeUser(['username' => 'ketua.rwb']);
        $this->assignRole($ketuaRwB, Role::CODE_KETUA_RW, $rwB);
        $ketuaRtA1 = $this->makeUser(['username' => 'ketua.rta1']);
        $this->assignRole($ketuaRtA1, Role::CODE_KETUA_RT, $rwA, $rtA1);

        $wargaA1 = $this->makeHouseholdUser($rwA, $rtA1, null, ['username' => 'warga.rta1']);
        $wargaA2 = $this->makeHouseholdUser($rwA, $rtA2, null, ['username' => 'warga.rta2']);
        $wargaB1 = $this->makeHouseholdUser($rwB, $rtB1, null, ['username' => 'warga.rtb1']);

        $officerA1 = $this->makeUser(['username' => 'officer.rta1']);
        $this->assignRole($officerA1, Role::CODE_SEKRETARIS_RT, $rwA, $rtA1);
        $officerB1 = $this->makeUser(['username' => 'officer.rtb1']);
        $this->assignRole($officerB1, Role::CODE_BENDAHARA_RT, $rwB, $rtB1);

        $this->actingAsUser($ketuaRwA, 'web');
        $response = $this->getJson('/api/v1/users')->assertOk();
        $usernames = collect($response->json('data'))->pluck('username')->all();

        $this->assertContains('ketua.rwa', $usernames);
        $this->assertContains('warga.rta1', $usernames);
        $this->assertContains('warga.rta2', $usernames);
        $this->assertContains('officer.rta1', $usernames);
        $this->assertNotContains('warga.rtb1', $usernames);
        $this->assertNotContains('officer.rtb1', $usernames);
        $this->assertNotContains('ketua.rwb', $usernames);
        $response->assertJsonPath('meta.total', count($usernames));

        // Ketua RT hanya melihat akun KK di RT sendiri (plus dirinya sendiri),
        // bukan akun pengurus tanpa KK lain.
        $this->actingAsUser($ketuaRtA1, 'web');
        $rtResponse = $this->getJson('/api/v1/users')->assertOk();
        $rtUsernames = collect($rtResponse->json('data'))->pluck('username')->all();

        $this->assertContains('ketua.rta1', $rtUsernames);
        $this->assertContains('warga.rta1', $rtUsernames);
        $this->assertNotContains('warga.rta2', $rtUsernames);
        $this->assertNotContains('officer.rta1', $rtUsernames);
        $this->assertNotContains('warga.rtb1', $rtUsernames);

        $ketuaRwBresponse = $this->actingAsUser($ketuaRwB, 'web')->getJson('/api/v1/users')->assertOk();
        $usernamesB = collect($ketuaRwBresponse->json('data'))->pluck('username')->all();
        $this->assertContains('warga.rtb1', $usernamesB);
        $this->assertContains('officer.rtb1', $usernamesB);
        $this->assertNotContains('warga.rta1', $usernamesB);

        // Bendahara RW/RT dan warga tidak boleh melihat daftar akun.
        $bendaharaRw = $this->makeUser();
        $this->assignRole($bendaharaRw, Role::CODE_BENDAHARA_RW, $rwA);
        $bendaharaRt = $this->makeUser();
        $this->assignRole($bendaharaRt, Role::CODE_BENDAHARA_RT, $rwA, $rtA1);

        foreach ([$bendaharaRw, $bendaharaRt, $wargaA1] as $denied) {
            $this->actingAsUser($denied, 'web')
                ->getJson('/api/v1/users')
                ->assertForbidden()
                ->assertJsonPath('success', false)
                ->assertJsonPath('code', 'FORBIDDEN');
        }
    }

    public function test_ketua_rw_assigns_roles_with_scope_validation_deduplication_and_date_validity(): void
    {
        $rwA = $this->makeRw('RWA');
        $rtA1 = $this->makeRt($rwA, '01');
        $rwB = $this->makeRw('RWB');

        $ketuaRwA = $this->makeUser();
        $this->assignRole($ketuaRwA, Role::CODE_KETUA_RW, $rwA);
        $ketuaRwB = $this->makeUser();
        $this->assignRole($ketuaRwB, Role::CODE_KETUA_RW, $rwB);
        $ketuaRt = $this->makeUser();
        $this->assignRole($ketuaRt, Role::CODE_KETUA_RT, $rwA, $rtA1);

        $target = $this->makeHouseholdUser($rwA, $rtA1);
        $this->actingAsUser($ketuaRwA, 'web');

        $response = $this->postJson("/api/v1/users/{$target->getKey()}/roles", [
            'role_code' => Role::CODE_KETUA_RT,
            'rt_id' => $rtA1->getKey(),
        ])->assertCreated()
            ->assertJsonPath('data.role.code', Role::CODE_KETUA_RT)
            ->assertJsonPath('data.scope.rwId', (int) $rwA->getKey())
            ->assertJsonPath('data.scope.rtId', (int) $rtA1->getKey())
            ->assertJsonPath('data.assignmentStatus', UserRole::STATUS_ACTIVE);

        $assignmentId = (int) $response->json('data.id');
        $this->assertDatabaseHas('user_roles', [
            'id' => $assignmentId,
            'user_id' => $target->getKey(),
            'rw_id' => $rwA->getKey(),
            'rt_id' => $rtA1->getKey(),
            'assignment_status' => UserRole::STATUS_ACTIVE,
        ]);

        // Duplikat penugasan aktif dengan scope sama ditolak.
        $this->postJson("/api/v1/users/{$target->getKey()}/roles", [
            'role_code' => Role::CODE_KETUA_RT,
            'rt_id' => $rtA1->getKey(),
        ])->assertUnprocessable()
            ->assertJsonPath('code', 'VALIDATION_ERROR')
            ->assertJsonValidationErrors('role_code');

        // Deduplikasi scope nullable: role warga sudah aktif tanpa scope.
        $this->postJson("/api/v1/users/{$target->getKey()}/roles", [
            'role_code' => Role::CODE_WARGA,
        ])->assertUnprocessable()
            ->assertJsonValidationErrors('role_code');

        $this->assertSame(
            1,
            UserRole::query()
                ->where('user_id', $target->getKey())
                ->where('rt_id', null)
                ->where('rw_id', null)
                ->count(),
        );

        // Validasi scope role.
        $this->postJson("/api/v1/users/{$target->getKey()}/roles", [
            'role_code' => Role::CODE_KETUA_RW,
            'rw_id' => $rwA->getKey(),
            'rt_id' => $rtA1->getKey(),
        ])->assertUnprocessable()->assertJsonValidationErrors('rt_id');

        $this->postJson("/api/v1/users/{$target->getKey()}/roles", [
            'role_code' => Role::CODE_SEKRETARIS_RT,
        ])->assertUnprocessable()->assertJsonValidationErrors('rt_id');

        $this->postJson("/api/v1/users/{$target->getKey()}/roles", [
            'role_code' => Role::CODE_KETUA_RW,
        ])->assertUnprocessable()->assertJsonValidationErrors('rw_id');

        $this->postJson("/api/v1/users/{$target->getKey()}/roles", [
            'role_code' => Role::CODE_KETUA_RT,
            'rt_id' => 999999,
        ])->assertUnprocessable()->assertJsonValidationErrors('rt_id');

        // Role yang tidak diizinkan MVP (petugas_keamanan) ditolak.
        $this->postJson("/api/v1/users/{$target->getKey()}/roles", [
            'role_code' => 'petugas_keamanan',
        ])->assertUnprocessable()->assertJsonValidationErrors('role_code');
        $this->assertFalse(Role::query()->where('code', 'petugas_keamanan')->exists());

        // Rentang tanggal tidak valid.
        $this->postJson("/api/v1/users/{$target->getKey()}/roles", [
            'role_code' => Role::CODE_SEKRETARIS_RT,
            'rt_id' => $rtA1->getKey(),
            'valid_from' => '2026-12-31',
            'valid_until' => '2026-12-01',
        ])->assertUnprocessable()->assertJsonValidationErrors('valid_until');

        // Penugasan dengan masa berlaku di masa depan belum aktif.
        $future = $this->postJson("/api/v1/users/{$target->getKey()}/roles", [
            'role_code' => Role::CODE_SEKRETARIS_RT,
            'rt_id' => $rtA1->getKey(),
            'valid_from' => now()->addDays(2)->toDateString(),
            'valid_until' => now()->addDays(10)->toDateString(),
        ])->assertCreated();

        $this->assertFalse($target->fresh()->hasRole(Role::CODE_SEKRETARIS_RT));
        $this->assertTrue($target->fresh()->hasRole(Role::CODE_KETUA_RT));

        $this->travel(3)->days();
        $this->assertTrue($target->fresh()->hasRole(Role::CODE_SEKRETARIS_RT));

        $this->travel(8)->days();
        $this->assertFalse($target->fresh()->hasRole(Role::CODE_SEKRETARIS_RT));
        $this->travelBack();

        // Assignment kedaluwarsa tidak boleh memberi akses.
        $expired = $this->postJson("/api/v1/users/{$target->getKey()}/roles", [
            'role_code' => Role::CODE_BENDAHARA_RT,
            'rt_id' => $rtA1->getKey(),
            'valid_from' => now()->subDays(30)->toDateString(),
            'valid_until' => now()->subDay()->toDateString(),
        ])->assertCreated();
        $this->assertFalse($target->fresh()->hasRole(Role::CODE_BENDAHARA_RT));

        // Role RW hanya dapat ditetapkan pada scope RW yang sesuai.
        $this->postJson("/api/v1/users/{$target->getKey()}/roles", [
            'role_code' => Role::CODE_SEKRETARIS_RW,
            'rw_id' => $rwB->getKey(),
        ])->assertForbidden()->assertJsonPath('code', 'FORBIDDEN');

        // Aktor non-Ketua RW dan Ketua RW wilayah lain ditolak.
        $this->actingAsUser($ketuaRt, 'web')->postJson("/api/v1/users/{$target->getKey()}/roles", [
            'role_code' => Role::CODE_SEKRETARIS_RT,
            'rt_id' => $rtA1->getKey(),
        ])->assertForbidden();

        $this->actingAsUser($ketuaRwB, 'web')->postJson("/api/v1/users/{$target->getKey()}/roles", [
            'role_code' => Role::CODE_SEKRETARIS_RT,
            'rt_id' => $rtA1->getKey(),
        ])->assertForbidden();

        // Penugasan RW yang sah oleh Ketua RW dalam scope.
        $this->actingAsUser($ketuaRwA, 'web')->postJson("/api/v1/users/{$target->getKey()}/roles", [
            'role_code' => Role::CODE_SEKRETARIS_RW,
            'rw_id' => $rwA->getKey(),
        ])->assertCreated()
            ->assertJsonPath('data.scope.rwId', (int) $rwA->getKey())
            ->assertJsonPath('data.scope.rtId', null);

        $this->assertTrue($target->fresh()->hasRole(Role::CODE_SEKRETARIS_RW));
        $this->assertNotNull($future->json('data.id'));
        $this->assertNotNull($expired->json('data.id'));

        $audits = AuditLog::query()->where('action', 'role.assigned')->get();
        $this->assertGreaterThanOrEqual(4, $audits->count());
        $serialized = json_encode($audits->toArray(), JSON_THROW_ON_ERROR);
        $this->assertStringNotContainsString($target->password, $serialized);
        $this->assertStringNotContainsString('petugas_keamanan', $serialized);
    }

    public function test_ketua_rw_revokes_roles_and_revoked_role_disappears_from_me(): void
    {
        $rwA = $this->makeRw('RWA');
        $rtA1 = $this->makeRt($rwA, '01');
        $rwB = $this->makeRw('RWB');

        $ketuaRwA = $this->makeUser();
        $this->assignRole($ketuaRwA, Role::CODE_KETUA_RW, $rwA);
        $ketuaRwB = $this->makeUser();
        $this->assignRole($ketuaRwB, Role::CODE_KETUA_RW, $rwB);

        $target = $this->makeHouseholdUser($rwA, $rtA1);
        $assignment = $this->assignRole($target, Role::CODE_KETUA_RT, $rwA, $rtA1);

        $this->actingAsUser($ketuaRwB, 'web')
            ->deleteJson("/api/v1/users/{$target->getKey()}/roles/{$assignment->getKey()}")
            ->assertForbidden();

        $this->actingAsUser($ketuaRwA, 'web')
            ->deleteJson("/api/v1/users/{$target->getKey()}/roles/{$assignment->getKey()}")
            ->assertOk()
            ->assertJsonPath('data.assignmentStatus', UserRole::STATUS_REVOKED);

        $this->assertSame(
            UserRole::STATUS_REVOKED,
            $assignment->fresh()?->assignment_status,
        );
        $this->assertFalse($target->fresh()->hasRole(Role::CODE_KETUA_RT));
        $this->assertTrue($target->fresh()->hasRole(Role::CODE_WARGA));

        // Pencabutan idempoten.
        $this->actingAsUser($ketuaRwA, 'web')
            ->deleteJson("/api/v1/users/{$target->getKey()}/roles/{$assignment->getKey()}")
            ->assertOk()
            ->assertJsonPath('data.assignmentStatus', UserRole::STATUS_REVOKED);

        $this->actingAsUser($target, 'web')->getJson('/api/v1/auth/me')
            ->assertOk()
            ->assertJsonPath('data.roles.0.code', Role::CODE_WARGA);

        $meRoles = collect($this->getJson('/api/v1/auth/me')->json('data.roles'))->pluck('code')->all();
        $this->assertSame([Role::CODE_WARGA], $meRoles);

        // Assignment yang sudah dicabut tidak memblokir penugasan baru (scope sama)
        $this->actingAsUser($ketuaRwA, 'web')->postJson("/api/v1/users/{$target->getKey()}/roles", [
            'role_code' => Role::CODE_KETUA_RT,
            'rt_id' => $rtA1->getKey(),
        ])->assertCreated();

        $this->assertTrue($target->fresh()->hasRole(Role::CODE_KETUA_RT));
        Auth::guard('web')->logout();
    }
}
