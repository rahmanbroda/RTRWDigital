<?php

namespace Tests\Feature;

use App\Models\House;
use App\Models\Household;
use App\Models\Resident;
use App\Models\ResidentDocument;
use App\Models\ResidentEvent;
use App\Models\Rt;
use App\Models\Rw;
use App\Models\StoredFile;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Phase 1A.1/1A.3b — verifikasi 7 model Eloquent dasar: nama tabel, fillable,
 * casts, hidden, dan relasi sesuai struktur database v1.5, termasuk relasi
 * file Phase 1A.3b (Rw::logoFile dan ResidentDocument::file ke StoredFile).
 */
class RegionPopulationModelTest extends TestCase
{
    use RefreshDatabase;

    public function test_models_map_to_expected_tables(): void
    {
        $this->assertSame('rws', (new Rw)->getTable());
        $this->assertSame('rts', (new Rt)->getTable());
        $this->assertSame('houses', (new House)->getTable());
        $this->assertSame('households', (new Household)->getTable());
        $this->assertSame('residents', (new Resident)->getTable());
        $this->assertSame('resident_events', (new ResidentEvent)->getTable());
        $this->assertSame('resident_documents', (new ResidentDocument)->getTable());
    }

    public function test_models_define_explicit_fillable_attributes(): void
    {
        $this->assertSame(
            ['code', 'name', 'village_name', 'subdistrict_name', 'regency_name', 'province_name', 'address', 'phone', 'email', 'logo_file_id', 'is_active'],
            (new Rw)->getFillable()
        );
        $this->assertSame(
            ['rw_id', 'rt_number', 'name', 'address_description', 'is_active'],
            (new Rt)->getFillable()
        );
        $this->assertSame(
            ['rt_id', 'house_code', 'street_name', 'house_number', 'block_name', 'address_detail', 'occupancy_status', 'notes'],
            (new House)->getFillable()
        );
        $this->assertSame(
            ['rw_id', 'rt_id', 'house_id', 'kk_number_ciphertext', 'kk_number_hmac', 'head_resident_id', 'household_status', 'address_override', 'moved_in_at', 'moved_out_at', 'notes'],
            (new Household)->getFillable()
        );
        $this->assertSame(
            ['rw_id', 'household_id', 'nik_ciphertext', 'nik_hmac', 'full_name', 'gender', 'birth_place', 'birth_date', 'marital_status', 'occupation', 'relationship_to_head', 'phone_ciphertext', 'phone_hmac', 'resident_status', 'is_household_head', 'notes'],
            (new Resident)->getFillable()
        );
        $this->assertSame(
            ['resident_id', 'event_type', 'event_date', 'origin_address', 'destination_address', 'destination_rt_id', 'notes', 'recorded_by'],
            (new ResidentEvent)->getFillable()
        );
        $this->assertSame(
            ['resident_id', 'resident_event_id', 'document_type', 'file_id', 'document_date', 'notes', 'uploaded_by'],
            (new ResidentDocument)->getFillable()
        );
    }

    public function test_models_cast_dates_and_booleans(): void
    {
        $this->assertSame('boolean', (new Rw)->getCasts()['is_active']);
        $this->assertSame('boolean', (new Rt)->getCasts()['is_active']);
        $this->assertSame('date', (new Household)->getCasts()['moved_in_at']);
        $this->assertSame('date', (new Household)->getCasts()['moved_out_at']);
        $this->assertSame('date', (new Resident)->getCasts()['birth_date']);
        $this->assertSame('boolean', (new Resident)->getCasts()['is_household_head']);
        $this->assertSame('date', (new ResidentEvent)->getCasts()['event_date']);
        $this->assertSame('date', (new ResidentDocument)->getCasts()['document_date']);
    }

    public function test_sensitive_identity_columns_are_hidden_from_serialization(): void
    {
        $household = (new Household)->setRawAttributes([
            'kk_number_ciphertext' => 'ciphertext-kk',
            'kk_number_hmac' => str_repeat('k', 32),
            'household_status' => 'active',
        ]);
        $householdArray = $household->toArray();
        $this->assertArrayNotHasKey('kk_number_ciphertext', $householdArray);
        $this->assertArrayNotHasKey('kk_number_hmac', $householdArray);

        $resident = (new Resident)->setRawAttributes([
            'nik_ciphertext' => 'ciphertext-nik',
            'nik_hmac' => str_repeat('n', 32),
            'phone_ciphertext' => 'ciphertext-phone',
            'phone_hmac' => str_repeat('p', 32),
            'full_name' => 'Warga Uji',
        ]);
        $residentArray = $resident->toArray();
        foreach (['nik_ciphertext', 'nik_hmac', 'phone_ciphertext', 'phone_hmac'] as $hiddenColumn) {
            $this->assertArrayNotHasKey($hiddenColumn, $residentArray, "{$hiddenColumn} harus disembunyikan dari serialisasi.");
        }
    }

    public function test_region_population_relationships_resolve_correctly(): void
    {
        $rw = Rw::create(['code' => 'RW-01', 'name' => 'RW 01']);
        $rt = Rt::create(['rw_id' => $rw->id, 'rt_number' => '001', 'name' => 'RT 001']);
        $house = House::create(['rt_id' => $rt->id, 'house_code' => 'H-001', 'street_name' => 'Jl. Melati', 'house_number' => '10']);
        $household = Household::create(['rw_id' => $rw->id, 'rt_id' => $rt->id, 'house_id' => $house->id, 'household_status' => 'active']);
        $head = Resident::create([
            'rw_id' => $rw->id,
            'household_id' => $household->id,
            'full_name' => 'Budi Santoso',
            'gender' => 'L',
            'relationship_to_head' => 'kepala_keluarga',
            'is_household_head' => true,
        ]);
        $household->update(['head_resident_id' => $head->id]);

        // belongsTo
        $this->assertSame($rw->id, $rt->rw?->id);
        $this->assertSame($rt->id, $house->rt?->id);
        $this->assertSame($rw->id, $household->rw?->id);
        $this->assertSame($rt->id, $household->rt?->id);
        $this->assertSame($house->id, $household->house?->id);
        $this->assertSame($head->id, $household->headResident?->id);
        $this->assertSame($rw->id, $head->rw?->id);
        $this->assertSame($household->id, $head->household?->id);
        $this->assertSame($household->id, $head->headOfHousehold?->id);

        // hasMany
        $this->assertTrue($rw->rts()->whereKey($rt->id)->exists());
        $this->assertTrue($rw->households()->whereKey($household->id)->exists());
        $this->assertTrue($rw->residents()->whereKey($head->id)->exists());
        $this->assertTrue($rt->houses()->whereKey($house->id)->exists());
        $this->assertTrue($rt->households()->whereKey($household->id)->exists());
        $this->assertTrue($house->households()->whereKey($household->id)->exists());
        $this->assertTrue($household->residents()->whereKey($head->id)->exists());

        // Fase 1A.3b: relasi logo file pada Rw (fk_rws_logo_file → stored_files.id).
        $logo = StoredFile::create([
            'storage_path' => 'private/logo-rw.png',
            'original_filename' => 'logo-rw.png',
            'generated_filename' => 'logo-rw-abc.png',
            'mime_type' => 'image/png',
            'size_bytes' => 1024,
        ]);

        $rw->update(['logo_file_id' => $logo->id]);

        $this->assertSame($logo->id, $rw->fresh()->logoFile?->id);
    }

    public function test_resident_event_and_document_relationships(): void
    {
        [$rw, $rt, $household, $resident] = $this->makeBase();
        $otherRt = Rt::create(['rw_id' => $rw->id, 'rt_number' => '002']);
        $recorder = $this->makeUser();

        $event = ResidentEvent::create([
            'resident_id' => $resident->id,
            'event_type' => 'move_in',
            'event_date' => '2026-01-15',
            'destination_rt_id' => $otherRt->id,
            'recorded_by' => $recorder->id,
        ]);

        $storedFile = StoredFile::create([
            'storage_path' => 'private/dokumen-relasi.pdf',
            'original_filename' => 'dokumen-relasi.pdf',
            'generated_filename' => 'dokumen-relasi-abc.pdf',
            'mime_type' => 'application/pdf',
            'size_bytes' => 2048,
        ]);

        $document = ResidentDocument::create([
            'resident_id' => $resident->id,
            'resident_event_id' => $event->id,
            'document_type' => 'ktp',
            'file_id' => $storedFile->id,
            'document_date' => '2026-01-16',
            'uploaded_by' => $recorder->id,
        ]);

        $this->assertSame($resident->id, $event->resident?->id);
        $this->assertSame($otherRt->id, $event->destinationRt?->id);
        $this->assertTrue($resident->events()->whereKey($event->id)->exists());
        $this->assertTrue($resident->documents()->whereKey($document->id)->exists());

        $this->assertSame($resident->id, $document->resident?->id);
        $this->assertSame($event->id, $document->residentEvent?->id);
        $this->assertTrue($event->documents()->whereKey($document->id)->exists());

        // Relasi User aktif penuh: FK fk_resident_events_recorder &
        // fk_resident_documents_uploader terpasang di Phase 1A.2.1.
        $this->assertTrue(method_exists($event, 'recorder'));
        $this->assertTrue(method_exists($document, 'uploader'));
        $this->assertSame($recorder->id, $event->recorder?->id);
        $this->assertSame($recorder->id, $document->uploader?->id);

        // Fase 1A.3b: relasi file aktif (fk_resident_documents_file → stored_files.id).
        $this->assertTrue(method_exists($document, 'file'));
        $this->assertSame($storedFile->id, $document->fresh()->file?->id);
    }

    public function test_resident_event_and_document_use_created_at_only(): void
    {
        $this->assertNull(ResidentEvent::UPDATED_AT);
        $this->assertNull(ResidentDocument::UPDATED_AT);

        [, , , $resident] = $this->makeBase();

        $storedFile = StoredFile::create([
            'storage_path' => 'private/dokumen-created-at.pdf',
            'original_filename' => 'dokumen-created-at.pdf',
            'generated_filename' => 'dokumen-created-at-abc.pdf',
            'mime_type' => 'application/pdf',
            'size_bytes' => 2048,
        ]);

        $event = ResidentEvent::create([
            'resident_id' => $resident->id,
            'event_type' => 'birth',
            'event_date' => '2026-02-01',
            'recorded_by' => $this->makeUser()->id,
        ]);
        $document = ResidentDocument::create([
            'resident_id' => $resident->id,
            'document_type' => 'kk',
            'file_id' => $storedFile->id,
        ]);

        $this->assertArrayHasKey('created_at', $event->getAttributes());
        $this->assertArrayNotHasKey('updated_at', $event->getAttributes());
        $this->assertArrayHasKey('created_at', $document->getAttributes());
        $this->assertArrayNotHasKey('updated_at', $document->getAttributes());
    }

    public function test_household_and_resident_soft_delete_behavior(): void
    {
        [, , $household, $resident] = $this->makeBase();

        $resident->delete();
        $this->assertSoftDeleted('residents', ['id' => $resident->id]);
        $this->assertNull(Resident::find($resident->id));
        $this->assertNotNull(Resident::withTrashed()->find($resident->id)?->deleted_at);

        $household->delete();
        $this->assertSoftDeleted('households', ['id' => $household->id]);
        $this->assertNull(Household::find($household->id));
        $this->assertNotNull(Household::withTrashed()->find($household->id)?->deleted_at);
    }

    /**
     * @return array{0: Rw, 1: Rt, 2: Household, 3: Resident}
     */
    private function makeBase(): array
    {
        $rw = Rw::create(['code' => 'RW-01', 'name' => 'RW 01']);
        $rt = Rt::create(['rw_id' => $rw->id, 'rt_number' => '001']);
        $household = Household::create(['rw_id' => $rw->id, 'rt_id' => $rt->id]);
        $resident = Resident::create([
            'rw_id' => $rw->id,
            'household_id' => $household->id,
            'full_name' => 'Warga Uji',
        ]);

        return [$rw, $rt, $household, $resident];
    }

    private function makeUser(): User
    {
        return User::create([
            'username' => 'pengguna-'.uniqid(),
            'password' => 'rahasia-uji',
        ]);
    }
}
