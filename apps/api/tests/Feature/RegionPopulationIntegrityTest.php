<?php

namespace Tests\Feature;

use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * Phase 1A.1 — uji integritas DATA 7 tabel region & population:
 * foreign key internal menolak referensi tidak valid, CHECK constraint
 * ditegakkan MySQL, UNIQUE menolak duplikat, dan aturan ON DELETE berjalan
 * sesuai schema_mysql_v1.5.sql. Berjalan di MySQL (rt_rw_digital_test).
 */
class RegionPopulationIntegrityTest extends TestCase
{
    use RefreshDatabase;

    private ?int $recorderUserId = null;

    private function recorderUserId(): int
    {
        if ($this->recorderUserId === null) {
            $this->recorderUserId = (int) DB::table('users')->insertGetId([
                'username' => 'recorder-'.uniqid(),
                'password' => 'hash-uji',
            ]);
        }

        return $this->recorderUserId;
    }

    public function test_rt_cannot_reference_missing_rw(): void
    {
        $this->assertInsertRejected('rts', ['rw_id' => 999999, 'rt_number' => '001']);

        $rwId = $this->insertRw();
        $this->assertGreaterThan(0, $this->insertRt($rwId));
    }

    public function test_house_cannot_reference_missing_rt(): void
    {
        $this->assertInsertRejected('houses', ['rt_id' => 999999, 'house_code' => 'H-01']);

        $rtId = $this->insertRt($this->insertRw());
        $this->assertGreaterThan(0, $this->insertHouse($rtId, 'H-01'));
    }

    public function test_household_cannot_reference_missing_rw_rt_or_house(): void
    {
        $rwId = $this->insertRw();
        $rtId = $this->insertRt($rwId);

        $this->assertInsertRejected('households', ['rw_id' => 999999, 'rt_id' => $rtId]);
        $this->assertInsertRejected('households', ['rw_id' => $rwId, 'rt_id' => 999999]);
        $this->assertInsertRejected('households', ['rw_id' => $rwId, 'rt_id' => $rtId, 'house_id' => 999999]);

        $this->assertGreaterThan(0, $this->insertHousehold($rwId, $rtId));
    }

    public function test_resident_cannot_reference_missing_rw_or_household(): void
    {
        $rwId = $this->insertRw();
        $rtId = $this->insertRt($rwId);
        $householdId = $this->insertHousehold($rwId, $rtId);

        $this->assertInsertRejected('residents', ['rw_id' => 999999, 'household_id' => $householdId, 'full_name' => 'Tanpa RW']);
        $this->assertInsertRejected('residents', ['rw_id' => $rwId, 'household_id' => 999999, 'full_name' => 'Tanpa KK']);

        // household_id NULL diizinkan (karantina impor/DCC), rw_id tetap wajib valid.
        $this->assertGreaterThan(0, $this->insertResident($rwId, null));
    }

    public function test_head_resident_can_be_linked_after_both_tables_exist(): void
    {
        $rwId = $this->insertRw();
        $rtId = $this->insertRt($rwId);
        $householdId = $this->insertHousehold($rwId, $rtId);
        $residentId = $this->insertResident($rwId, $householdId);

        // Warga yang tidak tersedia ditolak FK fk_households_head_resident.
        $this->assertUpdateRejected('households', $householdId, ['head_resident_id' => 999999]);

        // Setelah kedua tabel tersedia, kepala KK dapat dihubungkan.
        DB::table('households')->where('id', $householdId)->update(['head_resident_id' => $residentId]);
        $this->assertSame($residentId, (int) DB::table('households')->where('id', $householdId)->value('head_resident_id'));

        // ON DELETE SET NULL: menghapus warga kepala KK mengosongkan head_resident_id.
        DB::table('residents')->where('id', $residentId)->delete();
        $this->assertNull(DB::table('households')->where('id', $householdId)->value('head_resident_id'));
    }

    public function test_resident_event_cannot_reference_missing_resident_or_destination_rt(): void
    {
        $rwId = $this->insertRw();
        $rtId = $this->insertRt($rwId);
        $householdId = $this->insertHousehold($rwId, $rtId);
        $residentId = $this->insertResident($rwId, $householdId);

        $this->assertInsertRejected('resident_events', ['resident_id' => 999999, 'event_type' => 'birth', 'event_date' => '2026-01-01', 'recorded_by' => $this->recorderUserId()]);
        $this->assertInsertRejected('resident_events', ['resident_id' => $residentId, 'event_type' => 'move_out', 'event_date' => '2026-01-01', 'destination_rt_id' => 999999, 'recorded_by' => $this->recorderUserId()]);

        // destination_rt_id nullable → event tanpa tujuan RT diterima.
        $this->assertGreaterThan(0, $this->insertEvent($residentId, ['event_type' => 'birth']));
    }

    public function test_resident_document_cannot_reference_missing_resident_or_event(): void
    {
        $rwId = $this->insertRw();
        $rtId = $this->insertRt($rwId);
        $householdId = $this->insertHousehold($rwId, $rtId);
        $residentId = $this->insertResident($rwId, $householdId);

        // file_id kini ber-FK ke stored_files (fk_resident_documents_file, Phase 1A.3b)
        // → setiap dokumen wajib menunjuk stored_files nyata.
        $fileId = $this->insertStoredFile('private/dokumen-relasi.pdf', 'application/pdf');

        $this->assertInsertRejected('resident_documents', ['resident_id' => 999999, 'document_type' => 'ktp', 'file_id' => $fileId]);
        $this->assertInsertRejected('resident_documents', ['resident_id' => $residentId, 'resident_event_id' => 999999, 'document_type' => 'ktp', 'file_id' => $fileId]);

        // uploaded_by SUDAH ber-FK ke users sejak Phase 1A.2.1 → gunakan user nyata.
        $documentId = (int) DB::table('resident_documents')->insertGetId([
            'resident_id' => $residentId,
            'document_type' => 'kk',
            'file_id' => $fileId,
            'uploaded_by' => $this->recorderUserId(),
        ]);
        $this->assertGreaterThan(0, $documentId);
    }

    public function test_check_constraints_reject_invalid_values(): void
    {
        $rwId = $this->insertRw();
        $rtId = $this->insertRt($rwId);
        $householdId = $this->insertHousehold($rwId, $rtId);
        $residentId = $this->insertResident($rwId, $householdId);

        // chk_households_status
        $this->assertInsertRejected('households', ['rw_id' => $rwId, 'rt_id' => $rtId, 'household_status' => 'unknown']);
        // chk_residents_gender
        $this->assertInsertRejected('residents', ['rw_id' => $rwId, 'household_id' => $householdId, 'full_name' => 'X', 'gender' => 'X']);
        // chk_residents_status
        $this->assertInsertRejected('residents', ['rw_id' => $rwId, 'household_id' => $householdId, 'full_name' => 'X', 'resident_status' => 'pindah']);
        // chk_resident_events_type
        $this->assertInsertRejected('resident_events', ['resident_id' => $residentId, 'event_type' => 'married', 'event_date' => '2026-01-01', 'recorded_by' => $this->recorderUserId()]);

        // Nilai sah tetap diterima (termasuk gender NULL).
        DB::table('households')->where('id', $householdId)->update(['household_status' => 'moved_out']);
        DB::table('residents')->where('id', $residentId)->update(['gender' => null, 'resident_status' => 'deceased']);
        $this->assertGreaterThan(0, $this->insertResident($rwId, $householdId, ['gender' => 'P', 'resident_status' => 'contract']));
        $this->assertGreaterThan(0, $this->insertEvent($residentId, ['event_type' => 'death']));
    }

    public function test_unique_constraints_reject_duplicates(): void
    {
        $rwId = $this->insertRw('RW-01');
        $this->assertInsertRejected('rws', ['code' => 'RW-01', 'name' => 'Duplikat']);

        $rtId = $this->insertRt($rwId, '001');
        $this->assertInsertRejected('rts', ['rw_id' => $rwId, 'rt_number' => '001']);

        // Nomor RT sama di RW berbeda tetap boleh (unique per RW).
        $rwId2 = $this->insertRw('RW-02');
        $this->assertGreaterThan(0, $this->insertRt($rwId2, '001'));

        $this->insertHouse($rtId, 'H-01');
        $this->assertInsertRejected('houses', ['rt_id' => $rtId, 'house_code' => 'H-01']);
        // house_code NULL boleh berulang (semantik UNIQUE MySQL terhadap NULL).
        $this->assertGreaterThan(0, $this->insertHouse($rtId, null));
        $this->assertGreaterThan(0, $this->insertHouse($rtId, null));

        $kkHmac = str_repeat('k', 32);
        $householdId = $this->insertHousehold($rwId, $rtId, ['kk_number_hmac' => $kkHmac]);
        $this->assertInsertRejected('households', ['rw_id' => $rwId, 'rt_id' => $rtId, 'kk_number_hmac' => $kkHmac]);
        // HMAC KK sama di RW berbeda boleh (unique per RW).
        $rtId2 = $this->insertRt($rwId2, '002');
        $this->assertGreaterThan(0, $this->insertHousehold($rwId2, $rtId2, ['kk_number_hmac' => $kkHmac]));
        // KK tanpa nomor (hmac NULL) boleh lebih dari satu.
        $this->assertGreaterThan(0, $this->insertHousehold($rwId, $rtId));
        $this->assertGreaterThan(0, $this->insertHousehold($rwId, $rtId));

        $nikHmac = str_repeat('n', 32);
        $this->assertGreaterThan(0, $this->insertResident($rwId, $householdId, ['nik_hmac' => $nikHmac]));
        $this->assertInsertRejected('residents', ['rw_id' => $rwId, 'household_id' => $householdId, 'full_name' => 'Duplikat NIK', 'nik_hmac' => $nikHmac]);
    }

    public function test_parent_deletes_are_restricted_when_children_exist(): void
    {
        $rwId = $this->insertRw();
        $rtId = $this->insertRt($rwId);
        $houseId = $this->insertHouse($rtId, 'H-01');
        $householdId = $this->insertHousehold($rwId, $rtId, ['house_id' => $houseId]);
        $residentId = $this->insertResident($rwId, $householdId);
        $this->insertEvent($residentId);

        $this->assertDeleteRejected('rws', $rwId);                // masih ada rts/households/residents
        $this->assertDeleteRejected('rts', $rtId);                // masih ada houses/households
        $this->assertDeleteRejected('households', $householdId);  // masih ada residents
        $this->assertDeleteRejected('residents', $residentId);    // masih ada resident_events

        // Dokumen juga anak dari resident (RESTRICT); file_id wajib stored_files nyata.
        DB::table('resident_documents')->insert([
            'resident_id' => $residentId,
            'document_type' => 'ktp',
            'file_id' => $this->insertStoredFile('private/dokumen-restrict.pdf', 'application/pdf'),
        ]);
        $this->assertDeleteRejected('residents', $residentId);
    }

    public function test_deleting_house_clears_household_house_id(): void
    {
        $rwId = $this->insertRw();
        $rtId = $this->insertRt($rwId);
        $houseId = $this->insertHouse($rtId, 'H-01');
        $householdId = $this->insertHousehold($rwId, $rtId, ['house_id' => $houseId]);

        DB::table('houses')->where('id', $houseId)->delete();

        $this->assertNull(DB::table('households')->where('id', $householdId)->value('house_id'));
    }

    private function insertRw(string $code = 'RW-01'): int
    {
        return (int) DB::table('rws')->insertGetId(['code' => $code, 'name' => 'RW '.$code]);
    }

    private function insertRt(int $rwId, string $number = '001'): int
    {
        return (int) DB::table('rts')->insertGetId(['rw_id' => $rwId, 'rt_number' => $number]);
    }

    private function insertHouse(int $rtId, ?string $code = null): int
    {
        return (int) DB::table('houses')->insertGetId(['rt_id' => $rtId, 'house_code' => $code]);
    }

    /**
     * @param  array<string, mixed>  $overrides
     */
    private function insertHousehold(int $rwId, int $rtId, array $overrides = []): int
    {
        return (int) DB::table('households')->insertGetId(array_merge(['rw_id' => $rwId, 'rt_id' => $rtId], $overrides));
    }

    /**
     * @param  array<string, mixed>  $overrides
     */
    private function insertResident(int $rwId, ?int $householdId, array $overrides = []): int
    {
        return (int) DB::table('residents')->insertGetId(array_merge([
            'rw_id' => $rwId,
            'household_id' => $householdId,
            'full_name' => 'Warga Uji',
        ], $overrides));
    }

    /**
     * @param  array<string, mixed>  $overrides
     */
    private function insertEvent(int $residentId, array $overrides = []): int
    {
        return (int) DB::table('resident_events')->insertGetId(array_merge([
            'resident_id' => $residentId,
            'event_type' => 'move_in',
            'event_date' => '2026-01-10',
            'recorded_by' => $this->recorderUserId(),
        ], $overrides));
    }

    private function insertStoredFile(string $storagePath, string $mimeType = 'application/octet-stream'): int
    {
        return (int) DB::table('stored_files')->insertGetId([
            'disk' => 'private',
            'storage_path' => $storagePath,
            'original_filename' => basename($storagePath),
            'generated_filename' => basename($storagePath),
            'mime_type' => $mimeType,
            'size_bytes' => 2048,
        ]);
    }

    /**
     * @param  array<string, mixed>  $data
     */
    private function assertInsertRejected(string $table, array $data): void
    {
        $rejected = false;

        try {
            DB::table($table)->insert($data);
        } catch (QueryException) {
            $rejected = true;
        }

        $this->assertTrue($rejected, "Insert ke tabel {$table} seharusnya ditolak database.");
    }

    /**
     * @param  array<string, mixed>  $data
     */
    private function assertUpdateRejected(string $table, int $id, array $data): void
    {
        $rejected = false;

        try {
            DB::table($table)->where('id', $id)->update($data);
        } catch (QueryException) {
            $rejected = true;
        }

        $this->assertTrue($rejected, "Update tabel {$table} seharusnya ditolak database.");
    }

    private function assertDeleteRejected(string $table, int $id): void
    {
        $rejected = false;

        try {
            DB::table($table)->where('id', $id)->delete();
        } catch (QueryException) {
            $rejected = true;
        }

        $this->assertTrue($rejected, "Delete dari tabel {$table} seharusnya ditolak database.");
    }
}
