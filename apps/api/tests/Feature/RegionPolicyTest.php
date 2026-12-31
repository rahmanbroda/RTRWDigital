<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\Household;
use App\Models\Role;
use App\Models\User;
use App\Models\UserRole;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Gate;
use Tests\Support\Phase1CFixtures;
use Tests\TestCase;

/**
 * Phase 1C — Policy wilayah: isolasi RT/RW, batas role, self-access,
 * dan penugasan role yang hanya boleh dilakukan Ketua RW dalam scope.
 */
class RegionPolicyTest extends TestCase
{
    use Phase1CFixtures;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->configureIdentityForTests();
        $this->seedMvpRoles();
    }

    public function test_household_policy_isolates_rw_rt_and_excludes_bendahara_rw(): void
    {
        $rwA = $this->makeRw('RWA');
        $rtA1 = $this->makeRt($rwA, '01');
        $rtA2 = $this->makeRt($rwA, '02');
        $rwB = $this->makeRw('RWB');
        $rtB1 = $this->makeRt($rwB, '01');

        $household = $this->makeHousehold($rwA, $rtA1, '3201010101010001');
        $owner = $this->makeHouseholdUser($rwA, $rtA1, $household);
        $otherWarga = $this->makeHouseholdUser($rwA, $rtA1);

        $ketuaRwA = $this->makeUser();
        $this->assignRole($ketuaRwA, Role::CODE_KETUA_RW, $rwA);
        $sekretarisRwA = $this->makeUser();
        $this->assignRole($sekretarisRwA, Role::CODE_SEKRETARIS_RW, $rwA);
        $bendaharaRwA = $this->makeUser();
        $this->assignRole($bendaharaRwA, Role::CODE_BENDAHARA_RW, $rwA);
        $ketuaRt1 = $this->makeUser();
        $this->assignRole($ketuaRt1, Role::CODE_KETUA_RT, $rwA, $rtA1);
        $sekretarisRt1 = $this->makeUser();
        $this->assignRole($sekretarisRt1, Role::CODE_SEKRETARIS_RT, $rwA, $rtA1);
        $bendaharaRt1 = $this->makeUser();
        $this->assignRole($bendaharaRt1, Role::CODE_BENDAHARA_RT, $rwA, $rtA1);
        $ketuaRt2 = $this->makeUser();
        $this->assignRole($ketuaRt2, Role::CODE_KETUA_RT, $rwA, $rtA2);
        $ketuaRwB = $this->makeUser();
        $this->assignRole($ketuaRwB, Role::CODE_KETUA_RW, $rwB);
        $ketuaRtB = $this->makeUser();
        $this->assignRole($ketuaRtB, Role::CODE_KETUA_RT, $rwB, $rtB1);

        $this->assertTrue(Gate::forUser($owner)->allows('view', $household));
        $this->assertTrue(Gate::forUser($owner)->allows('update', $household));
        $this->assertFalse(Gate::forUser($otherWarga)->allows('view', $household));
        $this->assertFalse(Gate::forUser($otherWarga)->allows('update', $household));

        foreach ([$ketuaRwA, $sekretarisRwA, $ketuaRt1, $sekretarisRt1, $bendaharaRt1] as $allowedViewer) {
            $this->assertTrue(Gate::forUser($allowedViewer)->allows('view', $household));
        }

        $this->assertTrue(Gate::forUser($ketuaRwA)->allows('update', $household));
        $this->assertTrue(Gate::forUser($sekretarisRwA)->allows('update', $household));
        $this->assertTrue(Gate::forUser($ketuaRt1)->allows('update', $household));
        $this->assertTrue(Gate::forUser($sekretarisRt1)->allows('update', $household));
        $this->assertFalse(Gate::forUser($bendaharaRt1)->allows('update', $household));
        $this->assertFalse(Gate::forUser($bendaharaRwA)->allows('view', $household));
        $this->assertFalse(Gate::forUser($bendaharaRwA)->allows('update', $household));
        $this->assertFalse(Gate::forUser($ketuaRt2)->allows('view', $household));
        $this->assertFalse(Gate::forUser($ketuaRwB)->allows('view', $household));
        $this->assertFalse(Gate::forUser($ketuaRtB)->allows('view', $household));

        // Akun KK hanya dikelola Ketua/Sekretaris RW/RT sesuai scope.
        foreach ([
            $ketuaRwA,
            $sekretarisRwA,
            $ketuaRt1,
            $sekretarisRt1,
        ] as $accountManager) {
            $this->assertTrue(Gate::forUser($accountManager)->allows('createAccount', $household));
        }

        foreach ([$bendaharaRwA, $bendaharaRt1, $otherWarga, $ketuaRt2, $ketuaRwB] as $deniedManager) {
            $this->assertFalse(Gate::forUser($deniedManager)->allows('createAccount', $household));
        }

        // Akun target dalam scope: view/update/reset.
        $this->assertTrue(Gate::forUser($owner)->allows('view', $owner));
        $this->assertTrue(Gate::forUser($owner)->allows('update', $owner));
        $this->assertTrue(Gate::forUser($ketuaRt1)->allows('view', $owner));
        $this->assertTrue(Gate::forUser($ketuaRt1)->allows('resetPassword', $owner));
        $this->assertTrue(Gate::forUser($sekretarisRwA)->allows('resetPassword', $owner));
        $this->assertFalse(Gate::forUser($ketuaRt2)->allows('view', $owner));
        $this->assertFalse(Gate::forUser($ketuaRt2)->allows('resetPassword', $owner));
        $this->assertFalse(Gate::forUser($bendaharaRwA)->allows('view', $owner));
        $this->assertFalse(Gate::forUser($bendaharaRt1)->allows('resetPassword', $owner));
        $this->assertFalse(Gate::forUser($otherWarga)->allows('view', $owner));
        $this->assertFalse(Gate::forUser($owner)->allows('resetPassword', $owner));
    }

    public function test_officer_account_without_household_only_managed_by_ketua_rw_in_scope(): void
    {
        $rwA = $this->makeRw('RWA');
        $rtA1 = $this->makeRt($rwA, '01');
        $rwB = $this->makeRw('RWB');
        $rtB1 = $this->makeRt($rwB, '01');

        $officer = $this->makeUser();
        $this->assignRole($officer, Role::CODE_KETUA_RT, $rwA, $rtA1);

        $ketuaRwA = $this->makeUser();
        $this->assignRole($ketuaRwA, Role::CODE_KETUA_RW, $rwA);
        $sekretarisRwA = $this->makeUser();
        $this->assignRole($sekretarisRwA, Role::CODE_SEKRETARIS_RW, $rwA);
        $ketuaRtA1 = $this->makeUser();
        $this->assignRole($ketuaRtA1, Role::CODE_KETUA_RT, $rwA, $rtA1);
        $ketuaRwB = $this->makeUser();
        $this->assignRole($ketuaRwB, Role::CODE_KETUA_RW, $rwB);

        $this->assertTrue(Gate::forUser($ketuaRwA)->allows('view', $officer));
        $this->assertTrue(Gate::forUser($ketuaRwA)->allows('update', $officer));
        $this->assertTrue(Gate::forUser($ketuaRwA)->allows('resetPassword', $officer));

        foreach ([$sekretarisRwA, $ketuaRtA1, $ketuaRwB] as $denied) {
            $this->assertFalse(Gate::forUser($denied)->allows('view', $officer));
            $this->assertFalse(Gate::forUser($denied)->allows('resetPassword', $officer));
        }

        $warga = $this->makeHouseholdUser($rwA, $rtA1);
        $this->assertTrue(Gate::forUser($officer)->allows('viewAny', User::class));
        $this->assertFalse(Gate::forUser($warga)->allows('viewAny', User::class));
        $this->assertTrue(Gate::forUser($ketuaRwA)->allows('view', $warga));
    }

    public function test_only_ketua_rw_can_assign_or_revoke_roles_in_scope(): void
    {
        $rwA = $this->makeRw('RWA');
        $rtA1 = $this->makeRt($rwA, '01');
        $rwB = $this->makeRw('RWB');

        $target = $this->makeHouseholdUser($rwA, $rtA1);
        $ketuaRwA = $this->makeUser();
        $this->assignRole($ketuaRwA, Role::CODE_KETUA_RW, $rwA);
        $sekretarisRwA = $this->makeUser();
        $this->assignRole($sekretarisRwA, Role::CODE_SEKRETARIS_RW, $rwA);
        $bendaharaRwA = $this->makeUser();
        $this->assignRole($bendaharaRwA, Role::CODE_BENDAHARA_RW, $rwA);
        $ketuaRt1 = $this->makeUser();
        $this->assignRole($ketuaRt1, Role::CODE_KETUA_RT, $rwA, $rtA1);
        $ketuaRwB = $this->makeUser();
        $this->assignRole($ketuaRwB, Role::CODE_KETUA_RW, $rwB);

        $this->assertTrue(Gate::forUser($ketuaRwA)->allows('assignRole', [$target, (int) $rwA->getKey()]));
        $this->assertTrue(Gate::forUser($ketuaRwA)->allows('assignRole', [$target, null]));

        foreach ([$sekretarisRwA, $bendaharaRwA, $ketuaRt1] as $denied) {
            $this->assertFalse(Gate::forUser($denied)->allows('assignRole', [$target, (int) $rwA->getKey()]));
        }

        $this->assertFalse(
            Gate::forUser($ketuaRwB)->allows('assignRole', [$target, (int) $rwA->getKey()]),
            'Ketua RW wilayah lain tidak boleh menetapkan role lintas RW.',
        );
        $this->assertFalse(
            Gate::forUser($ketuaRwA)->allows('assignRole', [$target, (int) $rwB->getKey()]),
            'Scope role harus sesuai RW target.',
        );

        $assignment = UserRole::query()
            ->where('user_id', $target->getKey())
            ->whereHas('role', fn ($q) => $q->where('code', Role::CODE_WARGA))
            ->firstOrFail();

        $this->assertTrue(Gate::forUser($ketuaRwA)->allows('revokeRole', [$target, $assignment]));
        $this->assertFalse(Gate::forUser($sekretarisRwA)->allows('revokeRole', [$target, $assignment]));
        $this->assertFalse(Gate::forUser($ketuaRt1)->allows('revokeRole', [$target, $assignment]));
        $this->assertFalse(Gate::forUser($ketuaRwB)->allows('revokeRole', [$target, $assignment]));

        // Assignment milik user lain tidak dapat dicabut lewat target yang salah.
        $otherTarget = $this->makeHouseholdUser($rwA, $rtA1);
        $this->assertFalse(Gate::forUser($ketuaRwA)->allows('revokeRole', [$otherTarget, $assignment]));
    }

    public function test_inactive_actor_and_expired_assignment_are_fail_closed(): void
    {
        $rw = $this->makeRw('RWA');
        $rt = $this->makeRt($rw, '01');
        $household = $this->makeHousehold($rw, $rt);
        $resident = $this->makeResident($rw, $household);

        $inactive = $this->makeUser(['account_status' => User::STATUS_DISABLED]);
        $this->assignRole($inactive, Role::CODE_KETUA_RW, $rw);

        $expired = $this->makeUser();
        $this->assignRole($expired, Role::CODE_KETUA_RW, $rw, null, [
            'valid_until' => now()->subDay()->toDateString(),
        ]);
        $future = $this->makeUser();
        $this->assignRole($future, Role::CODE_KETUA_RW, $rw, null, [
            'valid_from' => now()->addDay()->toDateString(),
        ]);

        foreach ([$inactive, $expired, $future] as $actor) {
            $this->assertFalse(Gate::forUser($actor)->allows('view', $household));
            $this->assertFalse(Gate::forUser($actor)->allows('createAccount', $household));
            $this->assertFalse(Gate::forUser($actor)->allows('viewAny', User::class));
        }

        // Data household yang tidak konsisten (RT beda RW) ditolak.
        $otherRw = $this->makeRw('RWB');
        $invalidHousehold = Household::create([
            'rw_id' => $otherRw->getKey(),
            'rt_id' => $rt->getKey(),
            'household_status' => 'active',
        ])->refresh();
        $ketuaRw = $this->makeUser();
        $this->assignRole($ketuaRw, Role::CODE_KETUA_RW, $rw);

        $this->assertFalse(Gate::forUser($ketuaRw)->allows('view', $invalidHousehold));
        $this->assertFalse(Gate::forUser($ketuaRw)->allows('createAccount', $invalidHousehold));
    }
}
