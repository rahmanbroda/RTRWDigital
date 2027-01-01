<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\Household;
use App\Models\Resident;
use App\Services\IdentityService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\Support\Phase1CFixtures;
use Tests\Support\Phase1DFixtures;
use Tests\TestCase;

/**
 * Phase 1D - WRG-01..03: CRUD KK/warga, konsistensi wilayah, aturan kepala
 * keluarga, enkripsi + blind index HMAC, masking payload, serta pencarian/filter.
 */
class PopulationCrudTest extends TestCase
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

    public function test_household_create_encrypts_kk_masks_payload_and_rejects_duplicates(): void
    {
        $ctx = $this->makePhase1DContext();
        $kk = $this->uniqueDigits(16);

        $response = $this->actingAsUser($ctx['ketuaRtA1'])
            ->postJson('/api/v1/households', [
                'rt_id' => $ctx['rtA1']->getKey(),
                'house_id' => $ctx['houseA1']->getKey(),
                'kk_number' => $kk,
                'moved_in_at' => '2026-01-15',
                'address_override' => 'Jalan Melati No. 10',
                'notes' => 'KK baru',
            ])
            ->assertCreated()
            ->assertJsonPath('data.rtId', (int) $ctx['rtA1']->getKey())
            ->assertJsonPath('data.houseId', (int) $ctx['houseA1']->getKey())
            ->assertJsonPath('data.householdStatus', 'active')
            ->assertJsonPath('data.movedInAt', '2026-01-15')
            ->assertJsonPath('data.notes', 'KK baru');

        $body = (string) $response->getContent();
        $this->assertStringNotContainsString($kk, $body);
        $this->assertStringNotContainsString('kk_number_ciphertext', $body);
        $this->assertStringNotContainsString('kk_number_hmac', $body);
        $this->assertStringNotContainsString('kkCiphertext', $body);
        $this->assertIsString($response->json('data.maskedKk'));
        $this->assertStringEndsWith(substr($kk, -4), (string) $response->json('data.maskedKk'));

        $householdId = (int) $response->json('data.id');
        $row = DB::table('households')->where('id', $householdId)->first();
        $identity = app(IdentityService::class);
        $this->assertNotSame($kk, $row->kk_number_ciphertext);
        $this->assertSame($kk, $identity->decryptCiphertext((string) $row->kk_number_ciphertext));
        $this->assertSame($identity->identity($kk)['hmac'], (string) $row->kk_number_hmac);

        $audit = DB::table('audit_logs')
            ->where('action', 'household.created')
            ->where('entity_id', $householdId)
            ->first();
        $this->assertNotNull($audit);
        $this->assertStringNotContainsString($kk, (string) $audit->before_data);
        $this->assertStringNotContainsString($kk, (string) $audit->after_data);

        // Nomor KK duplikat di RW yang sama (termasuk lintas RT) ditolak.
        $this->actingAsUser($ctx['ketuaRtA2'])
            ->postJson('/api/v1/households', [
                'rt_id' => $ctx['rtA2']->getKey(),
                'kk_number' => $kk,
            ])
            ->assertStatus(409)
            ->assertJsonPath('code', 'DUPLICATE_KK');

        // KK yang sudah dihapus lunak tetap menahan duplikasi.
        $kkDeleted = $this->uniqueDigits(16);
        $created = $this->actingAsUser($ctx['sekretarisRwA'])
            ->postJson('/api/v1/households', [
                'rt_id' => $ctx['rtA2']->getKey(),
                'kk_number' => $kkDeleted,
            ])
            ->assertCreated();

        $deletedId = (int) $created->json('data.id');
        $this->actingAsUser($ctx['sekretarisRwA'])
            ->deleteJson("/api/v1/households/{$deletedId}")
            ->assertOk();
        $this->assertSoftDeleted('households', ['id' => $deletedId]);

        $this->actingAsUser($ctx['ketuaRtA1'])
            ->postJson('/api/v1/households', [
                'rt_id' => $ctx['rtA1']->getKey(),
                'kk_number' => $kkDeleted,
            ])
            ->assertStatus(409)
            ->assertJsonPath('code', 'DUPLICATE_KK');

        // Rumah harus berada di RT yang sama dengan KK.
        $this->actingAsUser($ctx['ketuaRtA1'])
            ->postJson('/api/v1/households', [
                'rt_id' => $ctx['rtA1']->getKey(),
                'house_id' => $ctx['houseA2']->getKey(),
                'kk_number' => $this->uniqueDigits(16),
            ])
            ->assertUnprocessable()
            ->assertJsonPath('code', 'VALIDATION_ERROR')
            ->assertJsonValidationErrors(['house_id']);

        // Matriks tulis: hanya Sekretaris RW dan Ketua/Sekretaris RT dalam scope.
        foreach ([$ctx['ketuaRwA'], $ctx['bendaharaRwA'], $ctx['bendaharaRtA1'], $ctx['ownerA1'], $ctx['ketuaRtA2']] as $denied) {
            $this->actingAsUser($denied)
                ->postJson('/api/v1/households', [
                    'rt_id' => $ctx['rtA1']->getKey(),
                    'kk_number' => $this->uniqueDigits(16),
                ])
                ->assertForbidden();
        }

        $this->actingAsUser($ctx['ketuaRwB'])
            ->postJson('/api/v1/households', [
                'rt_id' => $ctx['rtA1']->getKey(),
                'kk_number' => $this->uniqueDigits(16),
            ])
            ->assertForbidden();

        $this->actingAsUser($ctx['sekretarisRwA'])
            ->postJson('/api/v1/households', [
                'rt_id' => $ctx['rtA2']->getKey(),
                'kk_number' => $this->uniqueDigits(16),
            ])
            ->assertCreated();
    }

    public function test_household_update_enforces_head_membership_and_limits_warga_edits(): void
    {
        $ctx = $this->makePhase1DContext();
        $household = $ctx['householdA1'];
        $head = $ctx['headA1'];
        $member = $ctx['memberA1'];

        $this->actingAsUser($ctx['ketuaRtA1'])
            ->patchJson("/api/v1/households/{$household->getKey()}", [
                'head_resident_id' => $member->getKey(),
                'notes' => 'Ganti kepala',
            ])
            ->assertOk()
            ->assertJsonPath('data.headResidentId', (int) $member->getKey())
            ->assertJsonPath('data.headResident.id', (int) $member->getKey())
            ->assertJsonPath('data.notes', 'Ganti kepala');

        $this->assertTrue((bool) $member->refresh()->is_household_head);
        $this->assertFalse((bool) $head->refresh()->is_household_head);

        // Kepala keluarga harus anggota aktif dari KK yang sama.
        $this->actingAsUser($ctx['ketuaRtA1'])
            ->patchJson("/api/v1/households/{$household->getKey()}", [
                'head_resident_id' => $ctx['headA2']->getKey(),
            ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['head_resident_id']);

        $inactive = $this->makeResident($ctx['rwA'], $household, $this->uniqueDigits(16), 'Sudah Pindah', [
            'resident_status' => 'moved_out',
        ]);

        $this->actingAsUser($ctx['ketuaRtA1'])
            ->patchJson("/api/v1/households/{$household->getKey()}", [
                'head_resident_id' => $inactive->getKey(),
            ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['head_resident_id']);

        // Warga hanya boleh mengubah alamat tambahan dan catatan KK sendiri.
        $this->actingAsUser($ctx['ownerA1'])
            ->patchJson("/api/v1/households/{$household->getKey()}", [
                'address_override' => 'Alamat dari warga',
                'notes' => 'Catatan warga',
            ])
            ->assertOk()
            ->assertJsonPath('data.addressOverride', 'Alamat dari warga')
            ->assertJsonPath('data.notes', 'Catatan warga');

        foreach ([
            ['household_status' => 'inactive'],
            ['kk_number' => $this->uniqueDigits(16)],
            ['house_id' => $ctx['houseA1']->getKey()],
        ] as $forbiddenPayload) {
            $this->actingAsUser($ctx['ownerA1'])
                ->patchJson("/api/v1/households/{$household->getKey()}", $forbiddenPayload)
                ->assertForbidden();
        }

        foreach ([$ctx['otherWargaA1'], $ctx['bendaharaRtA1'], $ctx['ketuaRwA'], $ctx['ketuaRtA2'], $ctx['ketuaRwB']] as $denied) {
            $this->actingAsUser($denied)
                ->patchJson("/api/v1/households/{$household->getKey()}", ['notes' => 'Ditolak'])
                ->assertForbidden();
        }

        $this->actingAsUser($ctx['sekretarisRwA'])
            ->patchJson("/api/v1/households/{$household->getKey()}", [
                'household_status' => 'moved_out',
                'moved_out_at' => '2026-02-01',
            ])
            ->assertOk()
            ->assertJsonPath('data.householdStatus', 'moved_out')
            ->assertJsonPath('data.movedOutAt', '2026-02-01');

        // KK tidak aktif tidak dapat menerima anggota baru.
        $this->actingAsUser($ctx['ketuaRtA1'])
            ->postJson('/api/v1/residents', [
                'household_id' => $household->getKey(),
                'nik' => $this->uniqueDigits(16),
                'full_name' => 'Anggota Baru',
            ])
            ->assertStatus(409)
            ->assertJsonPath('code', 'HOUSEHOLD_INACTIVE');

        $this->assertDatabaseHas('audit_logs', ['action' => 'household.updated', 'entity_id' => $household->getKey()]);
    }

    public function test_resident_update_audits_identity_changes_without_values(): void
    {
        $ctx = $this->makePhase1DContext();
        $created = $this->actingAsUser($ctx['ketuaRtA1'])
            ->postJson('/api/v1/residents', [
                'household_id' => $ctx['householdA1']->getKey(),
                'nik' => $this->uniqueDigits(16),
                'full_name' => 'Warga Audit',
                'phone' => '0812-1234-5678',
            ])
            ->assertCreated();

        $residentId = (int) $created->json('data.id');
        $resident = Resident::query()->findOrFail($residentId);
        $old = DB::table('residents')->where('id', $resident->getKey())->first();
        $newNik = $this->uniqueDigits(16);
        $newPhone = '0812-9999-0000';

        $this->actingAsUser($ctx['ketuaRtA1'])
            ->patchJson("/api/v1/residents/{$residentId}", [
                'nik' => $newNik,
                'phone' => $newPhone,
            ])
            ->assertOk();

        $after = DB::table('residents')->where('id', $residentId)->first();
        $audit = DB::table('audit_logs')
            ->where('action', 'resident.updated')
            ->where('entity_id', $residentId)
            ->latest('id')
            ->first();

        $this->assertNotNull($audit);
        $this->assertSame((int) $ctx['ketuaRtA1']->getKey(), (int) $audit->user_id);
        $this->assertSame((int) $ctx['rwA']->getKey(), (int) $audit->rw_id);
        $this->assertSame((int) $ctx['rtA1']->getKey(), (int) $audit->rt_id);

        $afterData = json_decode((string) $audit->after_data, true);
        $this->assertIsArray($afterData);
        $this->assertSame(['nik', 'phone'], $afterData['identity_fields_changed'] ?? null);

        foreach ([$old->nik_ciphertext, $old->nik_hmac, $old->phone_ciphertext, $old->phone_hmac, $after->nik_ciphertext, $after->nik_hmac, $after->phone_ciphertext, $after->phone_hmac] as $secret) {
            $this->assertNotNull($secret);
            $this->assertStringNotContainsString((string) $secret, (string) $audit->before_data);
            $this->assertStringNotContainsString((string) $secret, (string) $audit->after_data);
        }

        $this->assertStringNotContainsString($newNik, (string) $audit->before_data);
        $this->assertStringNotContainsString($newNik, (string) $audit->after_data);
        $this->assertStringNotContainsString($newPhone, (string) $audit->before_data);
        $this->assertStringNotContainsString($newPhone, (string) $audit->after_data);
    }

    public function test_resident_phone_clear_audits_phone_change_without_values(): void
    {
        $ctx = $this->makePhase1DContext();
        $phone = '0812-1111-2222';
        $created = $this->actingAsUser($ctx['ketuaRtA1'])
            ->postJson('/api/v1/residents', [
                'household_id' => $ctx['householdA1']->getKey(),
                'nik' => $this->uniqueDigits(16),
                'full_name' => 'Warga Telepon',
                'phone' => $phone,
            ])
            ->assertCreated();

        $this->assertIsString($created->json('data.maskedPhone'));

        $residentId = (int) $created->json('data.id');
        $old = DB::table('residents')->where('id', $residentId)->first();

        $this->actingAsUser($ctx['ketuaRtA1'])
            ->patchJson("/api/v1/residents/{$residentId}", ['phone' => null])
            ->assertOk();

        $after = DB::table('residents')->where('id', $residentId)->first();
        $audit = DB::table('audit_logs')
            ->where('action', 'resident.updated')
            ->where('entity_id', $residentId)
            ->latest('id')
            ->first();

        $this->assertNotNull($audit);
        $afterData = json_decode((string) $audit->after_data, true);
        $this->assertIsArray($afterData);
        $this->assertSame(['phone'], $afterData['identity_fields_changed'] ?? null);
        $this->assertNull($after->phone_ciphertext);
        $this->assertNull($after->phone_hmac);
        $this->assertStringNotContainsString((string) $old->phone_ciphertext, (string) $audit->after_data);
        $this->assertStringNotContainsString((string) $old->phone_hmac, (string) $audit->after_data);
        $this->assertStringNotContainsString($phone, (string) $audit->after_data);
    }

    public function test_household_kk_change_audits_kk_number_without_values(): void
    {
        $ctx = $this->makePhase1DContext();
        $household = $ctx['householdA1']->refresh();
        $old = DB::table('households')->where('id', $household->getKey())->first();
        $newKk = $this->uniqueDigits(16);

        $this->actingAsUser($ctx['ketuaRtA1'])
            ->patchJson("/api/v1/households/{$household->getKey()}", [
                'kk_number' => $newKk,
            ])
            ->assertOk();

        $after = DB::table('households')->where('id', $household->getKey())->first();
        $audit = DB::table('audit_logs')
            ->where('action', 'household.updated')
            ->where('entity_id', $household->getKey())
            ->latest('id')
            ->first();

        $this->assertNotNull($audit);
        $this->assertSame((int) $ctx['ketuaRtA1']->getKey(), (int) $audit->user_id);
        $this->assertSame((int) $ctx['rwA']->getKey(), (int) $audit->rw_id);
        $this->assertSame((int) $ctx['rtA1']->getKey(), (int) $audit->rt_id);

        $afterData = json_decode((string) $audit->after_data, true);
        $this->assertIsArray($afterData);
        $this->assertSame(['kk_number'], $afterData['identity_fields_changed'] ?? null);

        foreach ([$old->kk_number_ciphertext, $old->kk_number_hmac, $after->kk_number_ciphertext, $after->kk_number_hmac] as $secret) {
            $this->assertNotNull($secret);
            $this->assertStringNotContainsString((string) $secret, (string) $audit->before_data);
            $this->assertStringNotContainsString((string) $secret, (string) $audit->after_data);
        }

        $this->assertStringNotContainsString($newKk, (string) $audit->after_data);
    }

    public function test_resident_attribute_change_does_not_report_identity_change(): void
    {
        $ctx = $this->makePhase1DContext();
        $resident = $ctx['memberA1']->refresh();

        $this->actingAsUser($ctx['ownerA1'])
            ->patchJson("/api/v1/residents/{$resident->getKey()}", [
                'occupation' => 'Guru',
                'notes' => 'Catatan tanpa identitas',
            ])
            ->assertOk();

        $audit = DB::table('audit_logs')
            ->where('action', 'resident.updated')
            ->where('entity_id', $resident->getKey())
            ->latest('id')
            ->first();

        $this->assertNotNull($audit);
        $afterData = json_decode((string) $audit->after_data, true);
        $this->assertIsArray($afterData);
        $this->assertArrayNotHasKey('identity_fields_changed', $afterData);
    }

    public function test_resident_create_encrypts_identities_masks_payload_and_enforces_head_rules(): void
    {
        $ctx = $this->makePhase1DContext();
        $nik = $this->uniqueDigits(16);
        $phone = '0812-3456-7890';

        $response = $this->actingAsUser($ctx['ketuaRtA1'])
            ->postJson('/api/v1/residents', [
                'household_id' => $ctx['householdA1']->getKey(),
                'nik' => $nik,
                'full_name' => 'Warga Baru',
                'gender' => 'p',
                'birth_place' => 'Bandung',
                'birth_date' => '1990-01-02',
                'marital_status' => 'menikah',
                'occupation' => 'Guru',
                'relationship_to_head' => 'istri',
                'phone' => $phone,
                'notes' => 'Data awal',
            ])
            ->assertCreated()
            ->assertJsonPath('data.fullName', 'Warga Baru')
            ->assertJsonPath('data.gender', 'P')
            ->assertJsonPath('data.occupation', 'Guru')
            ->assertJsonPath('data.isHouseholdHead', false);

        $body = (string) $response->getContent();
        $this->assertStringNotContainsString($nik, $body);
        $this->assertStringNotContainsString('0812-3456-7890', $body);
        $this->assertStringNotContainsString('081234567890', $body);
        $this->assertStringNotContainsString('6281234567890', $body);
        $this->assertStringNotContainsString('nik_ciphertext', $body);
        $this->assertStringNotContainsString('nik_hmac', $body);
        $this->assertStringNotContainsString('phone_ciphertext', $body);
        $this->assertStringNotContainsString('phone_hmac', $body);
        $this->assertIsString($response->json('data.maskedNik'));
        $this->assertStringEndsWith(substr($nik, -4), (string) $response->json('data.maskedNik'));
        $this->assertIsString($response->json('data.maskedPhone'));

        $residentId = (int) $response->json('data.id');
        $row = DB::table('residents')->where('id', $residentId)->first();
        $identity = app(IdentityService::class);
        $this->assertSame($nik, $identity->decryptCiphertext((string) $row->nik_ciphertext));
        $this->assertSame($identity->identity($nik)['hmac'], (string) $row->nik_hmac);
        $this->assertSame(
            $identity->phone($phone)['normalized'],
            $identity->decryptCiphertext((string) $row->phone_ciphertext),
        );
        $this->assertSame($identity->phone($phone)['hmac'], (string) $row->phone_hmac);

        $audit = DB::table('audit_logs')
            ->where('action', 'resident.created')
            ->where('entity_id', $residentId)
            ->first();
        $this->assertNotNull($audit);
        $this->assertStringNotContainsString($nik, (string) $audit->before_data);
        $this->assertStringNotContainsString($nik, (string) $audit->after_data);
        $this->assertStringNotContainsString('081234567890', (string) $audit->after_data);

        // NIK duplikat lintas KK/RT tetap ditolak berbasis HMAC.
        $this->actingAsUser($ctx['ketuaRtA2'])
            ->postJson('/api/v1/residents', [
                'household_id' => $ctx['householdA2']->getKey(),
                'nik' => $nik,
                'full_name' => 'Duplikat NIK',
            ])
            ->assertStatus(409)
            ->assertJsonPath('code', 'DUPLICATE_NIK');

        // Kepala keluarga kedua ditolak; kepala dengan status non-aktif ditolak.
        $this->actingAsUser($ctx['ketuaRtA1'])
            ->postJson('/api/v1/residents', [
                'household_id' => $ctx['householdA1']->getKey(),
                'nik' => $this->uniqueDigits(16),
                'full_name' => 'Kepala Kedua',
                'is_household_head' => true,
            ])
            ->assertStatus(409)
            ->assertJsonPath('code', 'HEAD_EXISTS');

        $newHousehold = $this->makeHousehold($ctx['rwA'], $ctx['rtA1'], $this->uniqueDigits(16));
        $this->actingAsUser($ctx['ketuaRtA1'])
            ->postJson('/api/v1/residents', [
                'household_id' => $newHousehold->getKey(),
                'nik' => $this->uniqueDigits(16),
                'full_name' => 'Kepala Meninggal',
                'is_household_head' => true,
                'resident_status' => 'deceased',
            ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['is_household_head']);

        $this->actingAsUser($ctx['ketuaRtA1'])
            ->postJson('/api/v1/residents', [
                'household_id' => $newHousehold->getKey(),
                'nik' => $this->uniqueDigits(16),
                'full_name' => 'Kepala Baru',
                'is_household_head' => true,
            ])
            ->assertCreated()
            ->assertJsonPath('data.isHouseholdHead', true);

        $this->assertNotNull($newHousehold->refresh()->head_resident_id);

        foreach ([$ctx['ketuaRwA'], $ctx['bendaharaRwA'], $ctx['bendaharaRtA1'], $ctx['ownerA1'], $ctx['ketuaRtA2'], $ctx['ketuaRwB']] as $denied) {
            $this->actingAsUser($denied)
                ->postJson('/api/v1/residents', [
                    'household_id' => $ctx['householdA1']->getKey(),
                    'nik' => $this->uniqueDigits(16),
                    'full_name' => 'Ditolak',
                ])
                ->assertForbidden();
        }

        $this->actingAsUser($ctx['sekretarisRwA'])
            ->postJson('/api/v1/residents', [
                'household_id' => $ctx['householdA1']->getKey(),
                'nik' => $this->uniqueDigits(16),
                'full_name' => 'Ditambah Sekretaris RW',
            ])
            ->assertCreated();
    }

    public function test_resident_update_limits_warga_head_switching_transfer_and_delete_guards(): void
    {
        $ctx = $this->makePhase1DContext();
        $head = $ctx['headA1'];
        $member = $ctx['memberA1'];
        $household = $ctx['householdA1'];
        $identity = app(IdentityService::class);

        // Warga: hanya occupation, marital_status, phone, notes pada KK sendiri.
        $this->actingAsUser($ctx['ownerA1'])
            ->patchJson("/api/v1/residents/{$member->getKey()}", [
                'occupation' => 'Guru',
                'marital_status' => 'menikah',
                'phone' => '0812-0000-1111',
                'notes' => 'Diperbarui warga',
            ])
            ->assertOk()
            ->assertJsonPath('data.occupation', 'Guru')
            ->assertJsonPath('data.maritalStatus', 'menikah')
            ->assertJsonPath('data.notes', 'Diperbarui warga');

        $this->assertStringNotContainsString('081200001111', (string) $this->actingAsUser($ctx['ownerA1'])
            ->getJson("/api/v1/residents/{$member->getKey()}")
            ->getContent());

        foreach ([
            ['full_name' => 'Ditolak Warga'],
            ['resident_status' => 'inactive'],
            ['is_household_head' => true],
            ['household_id' => $ctx['householdA2']->getKey()],
        ] as $forbiddenPayload) {
            $this->actingAsUser($ctx['ownerA1'])
                ->patchJson("/api/v1/residents/{$member->getKey()}", $forbiddenPayload)
                ->assertForbidden();
        }

        foreach ([$ctx['otherWargaA1'], $ctx['bendaharaRtA1'], $ctx['ketuaRwA'], $ctx['ketuaRtA2'], $ctx['ketuaRwB']] as $denied) {
            $this->actingAsUser($denied)
                ->patchJson("/api/v1/residents/{$member->getKey()}", ['occupation' => 'Ditolak'])
                ->assertForbidden();
        }

        // Validasi duplikasi NIK saat update dan update field staf.
        $this->actingAsUser($ctx['ketuaRtA1'])
            ->patchJson("/api/v1/residents/{$member->getKey()}", [
                'nik' => $ctx['headNikA1'],
            ])
            ->assertStatus(409)
            ->assertJsonPath('code', 'DUPLICATE_NIK');

        $newNik = $this->uniqueDigits(16);
        $this->actingAsUser($ctx['ketuaRtA1'])
            ->patchJson("/api/v1/residents/{$member->getKey()}", [
                'nik' => $newNik,
                'full_name' => 'Nama Baru Anggota',
                'phone' => null,
            ])
            ->assertOk()
            ->assertJsonPath('data.fullName', 'Nama Baru Anggota')
            ->assertJsonPath('data.maskedPhone', null);

        $memberRow = DB::table('residents')->where('id', $member->id)->first();
        $this->assertSame($newNik, $identity->decryptCiphertext((string) $memberRow->nik_ciphertext));
        $this->assertNull($memberRow->phone_ciphertext);

        // Kepala keluarga tidak boleh dinonaktifkan/dilepas tanpa pengganti.
        $this->actingAsUser($ctx['ketuaRtA1'])
            ->patchJson("/api/v1/residents/{$head->getKey()}", ['resident_status' => 'deceased'])
            ->assertStatus(409)
            ->assertJsonPath('code', 'HEAD_REQUIRED');

        $this->actingAsUser($ctx['ketuaRtA1'])
            ->patchJson("/api/v1/residents/{$head->getKey()}", ['is_household_head' => false])
            ->assertStatus(409)
            ->assertJsonPath('code', 'HEAD_REQUIRED');

        // Penggantian kepala melalui anggota lain, lalu kembali ke kepala lama.
        $this->actingAsUser($ctx['ketuaRtA1'])
            ->patchJson("/api/v1/residents/{$member->getKey()}", ['is_household_head' => true])
            ->assertOk()
            ->assertJsonPath('data.isHouseholdHead', true);

        $this->assertSame((int) $member->id, (int) $household->refresh()->head_resident_id);
        $this->assertFalse((bool) $head->refresh()->is_household_head);

        $this->actingAsUser($ctx['ketuaRtA1'])
            ->patchJson("/api/v1/residents/{$member->getKey()}", ['is_household_head' => false])
            ->assertStatus(409)
            ->assertJsonPath('code', 'HEAD_REQUIRED');

        $this->actingAsUser($ctx['ketuaRtA1'])
            ->patchJson("/api/v1/residents/{$head->getKey()}", ['is_household_head' => true])
            ->assertOk();

        $this->assertTrue((bool) $head->refresh()->is_household_head);
        $this->assertFalse((bool) $member->refresh()->is_household_head);
        $this->assertSame((int) $head->id, (int) $household->refresh()->head_resident_id);

        // Kepala tidak dapat dipindahkan KK sebelum ada pengganti.
        $this->actingAsUser($ctx['ketuaRtA1'])
            ->patchJson("/api/v1/residents/{$head->getKey()}", [
                'household_id' => $ctx['householdA2']->getKey(),
            ])
            ->assertStatus(409)
            ->assertJsonPath('code', 'HEAD_REQUIRED');

        // Anggota non-kepala dapat dipindahkan ke KK lain di RT yang boleh ditulis aktor.
        $this->actingAsUser($ctx['ketuaRtA1'])
            ->patchJson("/api/v1/residents/{$member->getKey()}", [
                'household_id' => $ctx['householdA2']->getKey(),
            ])
            ->assertForbidden();

        $this->actingAsUser($ctx['sekretarisRwA'])
            ->patchJson("/api/v1/residents/{$member->getKey()}", [
                'household_id' => $ctx['householdA2']->getKey(),
            ])
            ->assertOk()
            ->assertJsonPath('data.householdId', (int) $ctx['householdA2']->getKey());

        $this->assertSame((int) $ctx['householdA2']->id, (int) $member->refresh()->household_id);

        // Tidak dapat memindahkan warga ke KK di RW berbeda.
        $member2 = $this->makeResident($ctx['rwA'], $household, $this->uniqueDigits(16), 'Anggota Pindah');
        $this->actingAsUser($ctx['sekretarisRwA'])
            ->patchJson("/api/v1/residents/{$member2->getKey()}", [
                'household_id' => $ctx['householdB1']->getKey(),
            ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['household_id']);

        // Penghapusan warga: kepala ditolak, riwayat peristiwa menahan hapus.
        $memberDelete = $this->makeResident($ctx['rwA'], $household, $this->uniqueDigits(16), 'Akan Dihapus');
        $memberWithEvent = $this->makeResident($ctx['rwA'], $household, $this->uniqueDigits(16), 'Punya Riwayat');
        $this->makeResidentEvent($memberWithEvent, $ctx['ketuaRtA1']);

        foreach ([$ctx['ownerA1'], $ctx['bendaharaRtA1'], $ctx['ketuaRwA'], $ctx['ketuaRtA2'], $ctx['ketuaRwB']] as $denied) {
            $this->actingAsUser($denied)
                ->deleteJson("/api/v1/residents/{$memberDelete->getKey()}")
                ->assertForbidden();
        }

        $this->actingAsUser($ctx['ketuaRtA1'])
            ->deleteJson("/api/v1/residents/{$head->getKey()}")
            ->assertStatus(409)
            ->assertJsonPath('code', 'HEAD_REQUIRED');

        $this->actingAsUser($ctx['ketuaRtA1'])
            ->deleteJson("/api/v1/residents/{$memberWithEvent->getKey()}")
            ->assertStatus(409)
            ->assertJsonPath('code', 'RESIDENT_HISTORY_EXISTS');

        $this->actingAsUser($ctx['ketuaRtA1'])
            ->deleteJson("/api/v1/residents/{$memberDelete->getKey()}")
            ->assertOk();

        $this->assertSoftDeleted('residents', ['id' => $memberDelete->getKey()]);
        $this->assertDatabaseHas('audit_logs', ['action' => 'resident.deleted', 'entity_id' => $memberDelete->getKey()]);

        $this->actingAsUser($ctx['ketuaRtA1'])
            ->deleteJson("/api/v1/households/{$household->getKey()}")
            ->assertStatus(409)
            ->assertJsonPath('code', 'HOUSEHOLD_IN_USE');

        foreach ([$ctx['ownerA1'], $ctx['bendaharaRtA1'], $ctx['ketuaRwA'], $ctx['ketuaRtA2']] as $denied) {
            $this->actingAsUser($denied)
                ->deleteJson("/api/v1/households/{$household->getKey()}")
                ->assertForbidden();
        }

        $this->actingAsUser($ctx['sekretarisRwA'])
            ->deleteJson("/api/v1/households/{$household->getKey()}")
            ->assertStatus(409)
            ->assertJsonPath('code', 'HOUSEHOLD_IN_USE');

        // KK kosong dapat dihapus, tetapi KK dengan warga soft-deleted tetap ditahan.
        $emptyHousehold = $this->makeHousehold($ctx['rwA'], $ctx['rtA1'], $this->uniqueDigits(16));
        $this->actingAsUser($ctx['sekretarisRwA'])
            ->deleteJson("/api/v1/households/{$emptyHousehold->getKey()}")
            ->assertOk();
        $this->assertSoftDeleted('households', ['id' => $emptyHousehold->getKey()]);

        $softDeletedResidentHousehold = $this->makeHousehold($ctx['rwA'], $ctx['rtA1'], $this->uniqueDigits(16));
        $tempResident = $this->makeResident($ctx['rwA'], $softDeletedResidentHousehold, $this->uniqueDigits(16), 'Sementara');
        $tempNik = app(IdentityService::class)->decryptCiphertext((string) DB::table('residents')->where('id', $tempResident->id)->value('nik_ciphertext'));

        $this->actingAsUser($ctx['ketuaRtA1'])
            ->deleteJson("/api/v1/residents/{$tempResident->getKey()}")
            ->assertOk();

        $this->actingAsUser($ctx['sekretarisRwA'])
            ->deleteJson("/api/v1/households/{$softDeletedResidentHousehold->getKey()}")
            ->assertStatus(409)
            ->assertJsonPath('code', 'HOUSEHOLD_IN_USE');

        $this->actingAsUser($ctx['ketuaRtA1'])
            ->postJson('/api/v1/residents', [
                'household_id' => $emptyHousehold->getKey(),
                'nik' => $tempNik,
                'full_name' => 'Tidak Boleh Kembali',
            ])
            ->assertForbidden(); // KK sudah soft-deleted -> policy menolak (fail-closed)

        $otherActiveHousehold = $this->makeHousehold($ctx['rwA'], $ctx['rtA1'], $this->uniqueDigits(16));
        $this->actingAsUser($ctx['ketuaRtA1'])
            ->postJson('/api/v1/residents', [
                'household_id' => $otherActiveHousehold->getKey(),
                'nik' => $tempNik,
                'full_name' => 'Duplikat NIK Terhapus',
            ])
            ->assertStatus(409)
            ->assertJsonPath('code', 'DUPLICATE_NIK');
    }

    public function test_lists_filters_search_scope_and_fail_closed_inconsistent_data(): void
    {
        $ctx = $this->makePhase1DContext();
        $melati = $this->makeHouseholdWithHead($ctx['rwA'], $ctx['rtA1'], null, 'Kepala Melati');
        $inactiveHousehold = $this->makeHousehold($ctx['rwA'], $ctx['rtA1'], $this->uniqueDigits(16), [
            'household_status' => 'inactive',
            'notes' => 'KK nonaktif',
        ]);
        $contractResident = $this->makeResident($ctx['rwA'], $ctx['householdA1'], $this->uniqueDigits(16), 'Warga Kontrak', [
            'gender' => 'P',
            'occupation' => 'Perawat',
            'resident_status' => 'contract',
        ]);

        // Filter KK by plaintext nomor KK menggunakan HMAC, bukan LIKE.
        $this->actingAsUser($ctx['ketuaRtA1'])
            ->getJson('/api/v1/households?kk_number='.$ctx['kkA1'])
            ->assertOk()
            ->assertJsonPath('meta.total', 1)
            ->assertJsonPath('data.0.id', (int) $ctx['householdA1']->getKey());

        $this->actingAsUser($ctx['ketuaRtA1'])
            ->getJson('/api/v1/households?kk_number='.$ctx['kkA2'])
            ->assertOk()
            ->assertJsonPath('meta.total', 0);

        $this->actingAsUser($ctx['ketuaRtA1'])
            ->getJson('/api/v1/households?status=inactive')
            ->assertOk()
            ->assertJsonPath('meta.total', 1)
            ->assertJsonPath('data.0.id', (int) $inactiveHousehold->getKey());

        $this->actingAsUser($ctx['ketuaRtA1'])
            ->getJson('/api/v1/households?q=Kepala%20Melati')
            ->assertOk()
            ->assertJsonPath('meta.total', 1)
            ->assertJsonPath('data.0.id', (int) $melati['household']->getKey());

        // Pencarian juga menjangkau nama jalan rumah terkait.
        $this->actingAsUser($ctx['ketuaRtA1'])
            ->getJson('/api/v1/households?q=Jalan%20Melati')
            ->assertOk()
            ->assertJsonPath('meta.total', 1)
            ->assertJsonPath('data.0.id', (int) $ctx['householdA1']->getKey());

        $this->actingAsUser($ctx['ketuaRtA1'])
            ->getJson('/api/v1/households?rt_id='.$ctx['rtA2']->getKey())
            ->assertOk()
            ->assertJsonPath('meta.total', 0);

        // Lists mengikuti scope peran.
        $rtList = $this->actingAsUser($ctx['ketuaRtA1'])
            ->getJson('/api/v1/households')
            ->assertOk()
            ->assertJsonPath('meta.total', 4);
        $this->assertDataHasIds($rtList, [(int) $ctx['householdA1']->getKey()]);
        $this->assertDataMissingIds($rtList, [(int) $ctx['householdA2']->getKey()]);

        $this->actingAsUser($ctx['bendaharaRwA'])
            ->getJson('/api/v1/households')
            ->assertForbidden();

        $bendaharaRtList = $this->actingAsUser($ctx['bendaharaRtA1'])
            ->getJson('/api/v1/households')
            ->assertOk()
            ->assertJsonPath('meta.total', 4);
        $this->assertDataHasIds($bendaharaRtList, [(int) $ctx['householdA1']->getKey()]);

        $this->actingAsUser($ctx['ownerA1'])
            ->getJson('/api/v1/households')
            ->assertOk()
            ->assertJsonPath('meta.total', 1)
            ->assertJsonPath('data.0.id', (int) $ctx['householdA1']->getKey());

        $rwList = $this->actingAsUser($ctx['ketuaRwA'])
            ->getJson('/api/v1/households')
            ->assertOk()
            ->assertJsonPath('meta.total', 5);
        $this->assertDataHasIds($rwList, [
            (int) $ctx['householdA1']->getKey(),
            (int) $ctx['householdA2']->getKey(),
        ]);
        $this->assertDataMissingIds($rwList, [(int) $ctx['householdB1']->getKey()]);

        foreach ([
            [$ctx['ketuaRtA2'], '/api/v1/households/'.$ctx['householdA1']->getKey()],
            [$ctx['ketuaRwB'], '/api/v1/households/'.$ctx['householdA1']->getKey()],
            [$ctx['bendaharaRwA'], '/api/v1/households/'.$ctx['householdA1']->getKey()],
            [$ctx['otherWargaA1'], '/api/v1/households/'.$ctx['householdA1']->getKey()],
        ] as [$actor, $uri]) {
            $this->actingAsUser($actor)->getJson($uri)->assertForbidden();
        }

        $this->actingAsUser($ctx['bendaharaRtA1'])
            ->getJson('/api/v1/households/'.$ctx['householdA1']->getKey())
            ->assertOk();

        $this->actingAsUser($ctx['ownerA1'])
            ->getJson('/api/v1/households/'.$ctx['householdA1']->getKey())
            ->assertOk();

        // Daftar warga + filter RT/KK/status/gender/pencarian.
        $rtResidents = $this->actingAsUser($ctx['ketuaRtA1'])
            ->getJson('/api/v1/residents')
            ->assertOk()
            ->assertJsonPath('meta.total', 4);
        $this->assertDataHasIds($rtResidents, [(int) $ctx['headA1']->getKey()]);
        $this->assertDataMissingIds($rtResidents, [(int) $ctx['headA2']->getKey()]);

        $this->actingAsUser($ctx['ketuaRtA1'])
            ->getJson('/api/v1/residents?per_page=1')
            ->assertOk()
            ->assertJsonPath('meta.total', 4)
            ->assertJsonPath('meta.last_page', 4)
            ->assertJsonCount(1, 'data');

        $this->actingAsUser($ctx['ketuaRwA'])
            ->getJson('/api/v1/residents?rt_id='.$ctx['rtA2']->getKey())
            ->assertOk()
            ->assertJsonPath('meta.total', 1)
            ->assertJsonPath('data.0.id', (int) $ctx['headA2']->getKey());

        $this->actingAsUser($ctx['ketuaRtA1'])
            ->getJson('/api/v1/residents?rt_id='.$ctx['rtA2']->getKey())
            ->assertOk()
            ->assertJsonPath('meta.total', 0);

        $this->actingAsUser($ctx['ketuaRwA'])
            ->getJson('/api/v1/residents?household_id='.$ctx['householdA1']->getKey())
            ->assertOk()
            ->assertJsonPath('meta.total', 3);

        $this->actingAsUser($ctx['ketuaRwA'])
            ->getJson('/api/v1/residents?status=contract')
            ->assertOk()
            ->assertJsonPath('meta.total', 1)
            ->assertJsonPath('data.0.id', (int) $contractResident->getKey());

        $femaleResidents = $this->actingAsUser($ctx['ketuaRwA'])
            ->getJson('/api/v1/residents?gender=P')
            ->assertOk()
            ->assertJsonPath('meta.total', 2);
        $this->assertDataHasIds($femaleResidents, [
            (int) $ctx['memberA1']->getKey(),
            (int) $contractResident->getKey(),
        ]);
        $this->assertDataMissingIds($femaleResidents, [(int) $ctx['headA1']->getKey()]);

        $kkResidents = $this->actingAsUser($ctx['ketuaRwA'])
            ->getJson('/api/v1/residents?kk_number='.$ctx['kkA1'])
            ->assertOk()
            ->assertJsonPath('meta.total', 3);
        $this->assertDataMissingIds($kkResidents, [(int) $ctx['headA2']->getKey()]);

        $this->actingAsUser($ctx['ketuaRwA'])
            ->getJson('/api/v1/residents?q=Perawat')
            ->assertOk()
            ->assertJsonPath('meta.total', 1)
            ->assertJsonPath('data.0.id', (int) $contractResident->getKey());

        $this->actingAsUser($ctx['ketuaRwA'])
            ->getJson('/api/v1/residents?status=tidak-valid')
            ->assertUnprocessable();

        $this->actingAsUser($ctx['bendaharaRwA'])
            ->getJson('/api/v1/residents')
            ->assertForbidden();

        $ownHouseholdResidents = $this->actingAsUser($ctx['ownerA1'])
            ->getJson('/api/v1/residents')
            ->assertOk()
            ->assertJsonPath('meta.total', 3);
        $this->assertDataMissingIds($ownHouseholdResidents, [(int) $ctx['headA2']->getKey()]);

        $this->actingAsUser($ctx['otherWargaA1'])
            ->getJson('/api/v1/residents')
            ->assertOk()
            ->assertJsonPath('meta.total', 0);

        $this->actingAsUser($ctx['ketuaRtA2'])
            ->getJson('/api/v1/residents')
            ->assertOk()
            ->assertJsonPath('meta.total', 1)
            ->assertJsonPath('data.0.id', (int) $ctx['headA2']->getKey());

        $this->actingAsUser($ctx['ketuaRwB'])
            ->getJson('/api/v1/residents')
            ->assertOk()
            ->assertJsonPath('meta.total', 1)
            ->assertJsonPath('data.0.id', (int) $ctx['headB1']->getKey());

        $this->actingAsUser($ctx['bendaharaRtA1'])
            ->getJson('/api/v1/residents/'.$ctx['headA1']->getKey())
            ->assertOk();

        $this->actingAsUser($ctx['ownerA1'])
            ->getJson('/api/v1/residents/'.$ctx['memberA1']->getKey())
            ->assertOk();

        foreach ([
            [$ctx['ketuaRtA1'], '/api/v1/residents/'.$ctx['headA2']->getKey()],
            [$ctx['ketuaRtA2'], '/api/v1/residents/'.$ctx['headA1']->getKey()],
            [$ctx['ketuaRwB'], '/api/v1/residents/'.$ctx['headA1']->getKey()],
            [$ctx['bendaharaRwA'], '/api/v1/residents/'.$ctx['headA1']->getKey()],
            [$ctx['otherWargaA1'], '/api/v1/residents/'.$ctx['memberA1']->getKey()],
        ] as [$actor, $uri]) {
            $this->actingAsUser($actor)->getJson($uri)->assertForbidden();
        }

        // Data tidak konsisten (RT milik RW lain) harus fail-closed.
        $badHousehold = Household::create([
            'rw_id' => $ctx['rwA']->getKey(),
            'rt_id' => $ctx['rtB1']->getKey(),
            'household_status' => 'active',
        ]);
        $badResident = $this->makeResident($ctx['rwA'], $badHousehold, $this->uniqueDigits(16), 'Data Rusak');

        $this->actingAsUser($ctx['ketuaRwA'])
            ->getJson("/api/v1/households/{$badHousehold->getKey()}")
            ->assertForbidden();

        $this->actingAsUser($ctx['ketuaRwA'])
            ->getJson("/api/v1/residents/{$badResident->getKey()}")
            ->assertForbidden();

        $listResponse = $this->actingAsUser($ctx['ketuaRwA'])
            ->getJson('/api/v1/residents')
            ->assertOk();
        $this->assertNotContains(
            (int) $badResident->getKey(),
            collect($listResponse->json('data'))->pluck('id')->all(),
        );
    }
}
