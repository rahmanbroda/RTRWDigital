<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\House;
use App\Models\Rt;
use App\Models\Rw;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Support\Phase1CFixtures;
use Tests\Support\Phase1DFixtures;
use Tests\TestCase;

/**
 * Phase 1D - WRG-01: profil RW, CRUD RT, CRUD rumah, konsistensi wilayah,
 * guard hapus, pencarian/filter, dan penolakan lintas scope.
 */
class RegionCrudTest extends TestCase
{
    use Phase1CFixtures;
    use Phase1DFixtures;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->configureIdentityForTests();
        $this->seedMvpRoles();
    }

    public function test_rw_profile_is_readable_by_all_active_roles_but_only_ketua_rw_can_update_it(): void
    {
        $ctx = $this->makePhase1DContext();

        $this->getJson('/api/v1/rw-profile')->assertUnauthorized();

        $this->actingAsUser($ctx['ketuaRwA'])
            ->getJson('/api/v1/rw-profile')
            ->assertOk()
            ->assertJsonPath('data.code', 'RWA')
            ->assertJsonPath('data.name', 'RW RWA')
            ->assertJsonPath('data.ringkas', false)
            ->assertJsonStructure(['data' => ['id', 'code', 'name', 'address', 'phone', 'email', 'isActive', 'ringkas']]);

        $this->actingAsUser($ctx['ownerA1'])
            ->getJson('/api/v1/rw-profile')
            ->assertOk()
            ->assertJsonPath('data.code', 'RWA')
            ->assertJsonPath('data.ringkas', true)
            ->assertJsonMissingPath('data.address')
            ->assertJsonMissingPath('data.phone')
            ->assertJsonMissingPath('data.email');

        $this->actingAsUser($ctx['ketuaRtA1'])
            ->patchJson('/api/v1/rw-profile', ['name' => 'RW Diubah Pengurus'])
            ->assertForbidden()
            ->assertJsonPath('code', 'FORBIDDEN');

        $this->actingAsUser($ctx['sekretarisRwA'])
            ->patchJson('/api/v1/rw-profile', ['name' => 'RW Diubah Sekretaris'])
            ->assertForbidden();

        $this->actingAsUser($ctx['ownerA1'])
            ->patchJson('/api/v1/rw-profile', ['name' => 'RW Diubah Warga'])
            ->assertForbidden();

        $this->actingAsUser($ctx['ketuaRwA'])
            ->patchJson('/api/v1/rw-profile', [
                'name' => 'RW Melati Indah',
                'village_name' => 'Desa Melati',
                'subdistrict_name' => 'Kecamatan Mekar',
                'regency_name' => 'Kabupaten Harapan',
                'province_name' => 'Jawa Barat',
                'address' => 'Jalan Utama No. 1',
                'phone' => '022-123456',
                'email' => 'rw@example.test',
            ])
            ->assertOk()
            ->assertJsonPath('data.name', 'RW Melati Indah')
            ->assertJsonPath('data.villageName', 'Desa Melati')
            ->assertJsonPath('data.address', 'Jalan Utama No. 1')
            ->assertJsonPath('data.email', 'rw@example.test');

        $rw = Rw::query()->findOrFail($ctx['rwA']->getKey());
        $this->assertSame('RW Melati Indah', $rw->name);
        $this->assertSame('Desa Melati', $rw->village_name);
        $this->assertSame('Jalan Utama No. 1', $rw->address);

        $this->assertDatabaseHas('audit_logs', [
            'action' => 'rw_profile.updated',
            'entity_type' => 'rws',
            'entity_id' => $rw->getKey(),
            'user_id' => $ctx['ketuaRwA']->getKey(),
        ]);

        $this->actingAsUser($ctx['ketuaRwA'])
            ->patchJson('/api/v1/rw-profile', ['email' => 'bukan-email'])
            ->assertUnprocessable()
            ->assertJsonPath('code', 'VALIDATION_ERROR');
    }

    public function test_rt_crud_duplicate_guards_scope_and_delete_protection(): void
    {
        $ctx = $this->makePhase1DContext();

        $this->actingAsUser($ctx['ketuaRwA'])
            ->postJson('/api/v1/rts', [
                'rt_number' => '03',
                'name' => 'RT Tiga',
                'address_description' => 'Blok Timur',
            ])
            ->assertCreated()
            ->assertJsonPath('data.rwId', (int) $ctx['rwA']->getKey())
            ->assertJsonPath('data.rtNumber', '03')
            ->assertJsonPath('data.name', 'RT Tiga');

        $this->assertDatabaseHas('audit_logs', [
            'action' => 'rt.created',
            'entity_type' => 'rts',
            'entity_id' => Rt::query()->where('rt_number', '03')->where('rw_id', $ctx['rwA']->id)->value('id'),
        ]);

        $this->actingAsUser($ctx['ketuaRwA'])
            ->postJson('/api/v1/rts', ['rt_number' => '03'])
            ->assertStatus(409)
            ->assertJsonPath('code', 'DUPLICATE_RT');

        $this->actingAsUser($ctx['ketuaRwA'])
            ->postJson('/api/v1/rts', ['rt_number' => '03 04'])
            ->assertUnprocessable()
            ->assertJsonPath('code', 'VALIDATION_ERROR');

        // Hanya Ketua RW yang boleh menulis profil RT (pada RW-nya sendiri).
        foreach ([
            $ctx['sekretarisRwA'],
            $ctx['bendaharaRwA'],
            $ctx['ketuaRtA1'],
            $ctx['sekretarisRtA1'],
            $ctx['bendaharaRtA1'],
            $ctx['ownerA1'],
        ] as $denied) {
            $this->actingAsUser($denied)
                ->postJson('/api/v1/rts', ['rt_number' => '99'])
                ->assertForbidden()
                ->assertJsonPath('code', 'FORBIDDEN');
        }

        // Daftar RT mengikuti scope aktor.
        $this->actingAsUser($ctx['ketuaRwA'])
            ->getJson('/api/v1/rts')
            ->assertOk()
            ->assertJsonPath('meta.total', 3);

        $this->actingAsUser($ctx['bendaharaRwA'])
            ->getJson('/api/v1/rts')
            ->assertOk()
            ->assertJsonPath('meta.total', 3);

        $this->actingAsUser($ctx['ketuaRtA1'])
            ->getJson('/api/v1/rts')
            ->assertOk()
            ->assertJsonPath('meta.total', 1)
            ->assertJsonPath('data.0.id', (int) $ctx['rtA1']->getKey());

        $this->actingAsUser($ctx['ownerA1'])
            ->getJson('/api/v1/rts')
            ->assertOk()
            ->assertJsonPath('meta.total', 1)
            ->assertJsonPath('data.0.id', (int) $ctx['rtA1']->getKey())
            ->assertJsonPath('data.0.ringkas', true);

        $this->actingAsUser($ctx['ketuaRwB'])
            ->getJson('/api/v1/rts')
            ->assertOk()
            ->assertJsonPath('meta.total', 1)
            ->assertJsonPath('data.0.id', (int) $ctx['rtB1']->getKey());

        // Detail & update lintas scope ditolak.
        $this->actingAsUser($ctx['ketuaRtA1'])
            ->getJson("/api/v1/rts/{$ctx['rtA1']->getKey()}")
            ->assertOk()
            ->assertJsonPath('data.rtNumber', '01');

        $this->actingAsUser($ctx['ketuaRtA1'])
            ->getJson("/api/v1/rts/{$ctx['rtA2']->getKey()}")
            ->assertForbidden();

        $this->actingAsUser($ctx['ketuaRwB'])
            ->getJson("/api/v1/rts/{$ctx['rtA1']->getKey()}")
            ->assertForbidden();

        $this->actingAsUser($ctx['ketuaRwA'])
            ->patchJson("/api/v1/rts/{$ctx['rtA1']->getKey()}", [
                'name' => 'RT Satu Baru',
                'is_active' => false,
            ])
            ->assertOk()
            ->assertJsonPath('data.name', 'RT Satu Baru')
            ->assertJsonPath('data.isActive', false);

        $this->assertFalse((bool) $ctx['rtA1']->refresh()->is_active);

        $this->actingAsUser($ctx['ketuaRwA'])
            ->patchJson("/api/v1/rts/{$ctx['rtA1']->getKey()}", ['rt_number' => '02'])
            ->assertStatus(409)
            ->assertJsonPath('code', 'DUPLICATE_RT');

        foreach ([$ctx['sekretarisRwA'], $ctx['ketuaRtA1'], $ctx['ownerA1']] as $denied) {
            $this->actingAsUser($denied)
                ->patchJson("/api/v1/rts/{$ctx['rtA1']->getKey()}", ['name' => 'Ditolak'])
                ->assertForbidden();
        }

        // RT kosong dapat dihapus, RT dengan rumah/KK tidak.
        $rt03 = Rt::query()->where('rw_id', $ctx['rwA']->id)->where('rt_number', '03')->firstOrFail();

        $this->actingAsUser($ctx['ketuaRtA1'])
            ->deleteJson("/api/v1/rts/{$rt03->getKey()}")
            ->assertForbidden();

        $this->actingAsUser($ctx['ketuaRwA'])
            ->deleteJson("/api/v1/rts/{$rt03->getKey()}")
            ->assertOk();

        $this->assertDatabaseMissing('rts', ['id' => $rt03->getKey()]);
        $this->assertDatabaseHas('audit_logs', ['action' => 'rt.deleted', 'entity_id' => $rt03->getKey()]);

        $this->actingAsUser($ctx['ketuaRwA'])
            ->deleteJson("/api/v1/rts/{$ctx['rtA1']->getKey()}")
            ->assertStatus(409)
            ->assertJsonPath('code', 'RT_IN_USE');

        // KK yang sudah dihapus lunak tetap menjadi riwayat yang menahan RT.
        $rt04 = $this->makeRt($ctx['rwA'], '04');
        $orphanHousehold = $this->makeHousehold($ctx['rwA'], $rt04);

        $this->actingAsUser($ctx['sekretarisRwA'])
            ->deleteJson("/api/v1/households/{$orphanHousehold->getKey()}")
            ->assertOk();

        $this->assertSoftDeleted('households', ['id' => $orphanHousehold->getKey()]);

        $this->actingAsUser($ctx['ketuaRwA'])
            ->deleteJson("/api/v1/rts/{$rt04->getKey()}")
            ->assertStatus(409)
            ->assertJsonPath('code', 'RT_IN_USE');
    }

    public function test_house_crud_duplicate_codes_search_filters_and_delete_guard(): void
    {
        $ctx = $this->makePhase1DContext();

        $this->actingAsUser($ctx['sekretarisRwA'])
            ->postJson('/api/v1/houses', [
                'rt_id' => $ctx['rtA1']->getKey(),
                'house_code' => 'H-100',
                'street_name' => 'Jalan Kenanga',
                'house_number' => '10',
                'block_name' => 'A',
                'occupancy_status' => 'occupied',
            ])
            ->assertCreated()
            ->assertJsonPath('data.rtId', (int) $ctx['rtA1']->getKey())
            ->assertJsonPath('data.houseCode', 'H-100');

        $this->assertDatabaseHas('audit_logs', ['action' => 'house.created', 'entity_type' => 'houses']);

        $this->actingAsUser($ctx['ketuaRtA1'])
            ->postJson('/api/v1/houses', [
                'rt_id' => $ctx['rtA1']->getKey(),
                'house_code' => 'H-100',
            ])
            ->assertStatus(409)
            ->assertJsonPath('code', 'DUPLICATE_HOUSE_CODE');

        // Kode yang sama boleh di RT berbeda.
        $this->actingAsUser($ctx['ketuaRtA2'])
            ->postJson('/api/v1/houses', [
                'rt_id' => $ctx['rtA2']->getKey(),
                'house_code' => 'H-100',
            ])
            ->assertCreated();

        $this->actingAsUser($ctx['ketuaRtA2'])
            ->postJson('/api/v1/houses', [
                'rt_id' => $ctx['rtA2']->getKey(),
                'house_code' => 'H-100',
            ])
            ->assertStatus(409)
            ->assertJsonPath('code', 'DUPLICATE_HOUSE_CODE');

        // Matriks tulis: Sekretaris RW, Ketua/Sekretaris RT pada RT sendiri.
        $this->actingAsUser($ctx['sekretarisRtA1'])
            ->postJson('/api/v1/houses', [
                'rt_id' => $ctx['rtA1']->getKey(),
                'house_code' => 'H-101',
            ])
            ->assertCreated();

        foreach ([
            $ctx['ketuaRwA'],
            $ctx['bendaharaRwA'],
            $ctx['bendaharaRtA1'],
            $ctx['ownerA1'],
            $ctx['ketuaRtA2'],
            $ctx['ketuaRwB'],
        ] as $denied) {
            $this->actingAsUser($denied)
                ->postJson('/api/v1/houses', [
                    'rt_id' => $ctx['rtA1']->getKey(),
                    'house_code' => 'H-DENIED',
                ])
                ->assertForbidden();
        }

        $this->actingAsUser($ctx['ketuaRtA1'])
            ->postJson('/api/v1/houses', [
                'rt_id' => $ctx['rtA2']->getKey(),
                'house_code' => 'H-LINTAS',
            ])
            ->assertForbidden();

        $this->actingAsUser($ctx['ketuaRtA1'])
            ->postJson('/api/v1/houses', [
                'rt_id' => 999999,
                'house_code' => 'H-X',
            ])
            ->assertUnprocessable();

        $this->actingAsUser($ctx['ketuaRtA1'])
            ->postJson('/api/v1/houses', [
                'rt_id' => $ctx['rtA1']->getKey(),
                'occupancy_status' => 'Tidak Valid!',
            ])
            ->assertUnprocessable();

        // Update + konflik kode + validasi status hunian.
        $h100 = House::query()->where('rt_id', $ctx['rtA1']->id)->where('house_code', 'H-100')->firstOrFail();
        $h101 = House::query()->where('rt_id', $ctx['rtA1']->id)->where('house_code', 'H-101')->firstOrFail();

        $this->actingAsUser($ctx['sekretarisRtA1'])
            ->patchJson("/api/v1/houses/{$h100->getKey()}", [
                'street_name' => 'Jalan Kenanga Baru',
                'notes' => 'Sudah direnovasi',
            ])
            ->assertOk()
            ->assertJsonPath('data.streetName', 'Jalan Kenanga Baru')
            ->assertJsonPath('data.notes', 'Sudah direnovasi');

        $this->actingAsUser($ctx['ketuaRtA1'])
            ->patchJson("/api/v1/houses/{$h100->getKey()}", ['house_code' => 'H-101'])
            ->assertStatus(409)
            ->assertJsonPath('code', 'DUPLICATE_HOUSE_CODE');

        $this->actingAsUser($ctx['ketuaRtA1'])
            ->patchJson("/api/v1/houses/{$h100->getKey()}", ['occupancy_status' => 'Tidak Valid!'])
            ->assertUnprocessable();

        $this->actingAsUser($ctx['bendaharaRtA1'])
            ->patchJson("/api/v1/houses/{$h100->getKey()}", ['notes' => 'Ditolak'])
            ->assertForbidden();

        // Daftar & filter sesuai scope.
        $this->actingAsUser($ctx['ketuaRtA1'])
            ->getJson('/api/v1/houses')
            ->assertOk()
            ->assertJsonPath('meta.total', 3); // A-01, H-100, H-101

        $this->actingAsUser($ctx['ketuaRtA1'])
            ->getJson('/api/v1/houses?q=Kenanga')
            ->assertOk()
            ->assertJsonPath('meta.total', 1)
            ->assertJsonPath('data.0.houseCode', 'H-100');

        $this->actingAsUser($ctx['ketuaRtA1'])
            ->getJson('/api/v1/houses?occupancy_status=occupied')
            ->assertOk()
            ->assertJsonPath('meta.total', 3);

        $this->actingAsUser($ctx['bendaharaRwA'])
            ->getJson('/api/v1/houses')
            ->assertForbidden();

        $this->actingAsUser($ctx['ownerA1'])
            ->getJson('/api/v1/houses')
            ->assertOk()
            ->assertJsonPath('meta.total', 1)
            ->assertJsonPath('data.0.id', (int) $ctx['houseA1']->getKey());

        $this->actingAsUser($ctx['ketuaRtA1'])
            ->getJson("/api/v1/houses/{$ctx['houseA2']->getKey()}")
            ->assertForbidden();

        $this->actingAsUser($ctx['ownerA1'])
            ->getJson("/api/v1/houses/{$ctx['houseA1']->getKey()}")
            ->assertOk();

        $this->actingAsUser($ctx['ownerA1'])
            ->getJson("/api/v1/houses/{$ctx['houseA2']->getKey()}")
            ->assertForbidden();

        // Hapus: hanya rumah kosong; KK soft-deleted tetap menahan penghapusan.
        $this->actingAsUser($ctx['ketuaRtA1'])
            ->deleteJson("/api/v1/houses/{$h101->getKey()}")
            ->assertOk();

        $this->assertDatabaseMissing('houses', ['id' => $h101->getKey()]);
        $this->assertDatabaseHas('audit_logs', ['action' => 'house.deleted', 'entity_id' => $h101->getKey()]);

        $this->actingAsUser($ctx['sekretarisRwA'])
            ->deleteJson("/api/v1/houses/{$ctx['houseA1']->getKey()}")
            ->assertStatus(409)
            ->assertJsonPath('code', 'HOUSE_IN_USE');

        $houseDelete = $this->makeHouse($ctx['rtA1'], 'H-DEL');
        $householdDelete = $this->makeHousehold($ctx['rwA'], $ctx['rtA1'], $this->uniqueDigits(16), [
            'house_id' => $houseDelete->getKey(),
        ]);

        $this->actingAsUser($ctx['sekretarisRwA'])
            ->deleteJson("/api/v1/households/{$householdDelete->getKey()}")
            ->assertOk();

        $this->actingAsUser($ctx['ketuaRtA1'])
            ->deleteJson("/api/v1/houses/{$houseDelete->getKey()}")
            ->assertStatus(409)
            ->assertJsonPath('code', 'HOUSE_IN_USE');
    }
}
