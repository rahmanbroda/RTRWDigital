<?php

namespace Tests\Feature;

use App\Models\StoredFile;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * Phase 1A.3a/1A.3b — uji integritas DATA tabel `stored_files`: default DDL,
 * CHECK classification, unique `(disk, storage_path)`, FK `uploaded_by`
 * (menolak user tidak valid; ON DELETE SET NULL), penyimpanan `sha256_hash`
 * BINARY(32), serta perilaku tiga FK file Phase 1A.3b (id yatim ditolak;
 * SET NULL/RESTRICT saat hard-delete; soft delete tidak memicu aksi FK).
 *
 * Berjalan di MySQL `rt_rw_digital_test`; preflight safety guard (TestCase)
 * berjalan SEBELUM RefreshDatabase sehingga tidak mungkin menyentuh database dev.
 */
class StoredFileIntegrityTest extends TestCase
{
    use RefreshDatabase;

    public function test_defaults_are_applied_when_columns_are_omitted(): void
    {
        $id = (int) DB::table('stored_files')->insertGetId([
            'storage_path' => 'private/default.pdf',
            'original_filename' => 'default.pdf',
            'generated_filename' => 'default-abc.pdf',
            'mime_type' => 'application/pdf',
            'size_bytes' => 2048,
        ]);

        $row = DB::table('stored_files')->where('id', $id)->first();

        $this->assertSame('private', (string) $row->disk, 'Default disk harus private.');
        $this->assertSame('internal', (string) $row->classification, 'Default classification harus internal.');
        $this->assertNotNull($row->uploaded_at, 'uploaded_at harus terisi DEFAULT CURRENT_TIMESTAMP.');
        $this->assertNull($row->deleted_at, 'deleted_at harus NULL bila tidak diisi.');
        $this->assertNull($row->extension);
        $this->assertNull($row->sha256_hash);
        $this->assertNull($row->uploaded_by);
    }

    public function test_uploaded_at_default_uses_database_current_timestamp(): void
    {
        $before = (string) DB::selectOne('SELECT NOW() AS n')->n;

        $id = (int) DB::table('stored_files')->insertGetId($this->row(['storage_path' => 'private/waktu.pdf']));

        $after = (string) DB::selectOne('SELECT NOW() AS n')->n;

        $uploadedAt = (string) DB::table('stored_files')->where('id', $id)->value('uploaded_at');

        $this->assertTrue(
            $uploadedAt >= $before && $uploadedAt <= $after,
            "uploaded_at ({$uploadedAt}) harus waktu database saat insert (antara {$before} dan {$after})."
        );
    }

    public function test_all_valid_classifications_are_accepted(): void
    {
        foreach (['public', 'internal', 'personal', 'sensitive'] as $index => $classification) {
            $id = (int) DB::table('stored_files')->insertGetId($this->row([
                'storage_path' => "private/klasifikasi-{$index}.pdf",
                'classification' => $classification,
            ]));

            $this->assertGreaterThan(0, $id);
            $this->assertSame($classification, (string) DB::table('stored_files')->where('id', $id)->value('classification'));
        }
    }

    public function test_invalid_classification_is_rejected_by_check_constraint(): void
    {
        foreach (['confidential', 'restricted', 'draft', ''] as $index => $invalid) {
            // storage_path berbeda per kasus agar penolakan pasti berasal dari
            // CHECK constraint, bukan dari unique uq_stored_files_path.
            $this->assertInsertRejected('stored_files', $this->row([
                'classification' => $invalid,
                'storage_path' => "private/invalid-{$index}.pdf",
            ]));
        }

        // CATATAN PERILAKU BASELINE: kolasi utf8mb4_unicode_ci case-insensitive,
        // sehingga CHECK memperlakukan 'INTERNAL' = 'internal'. Ini perilaku
        // kolasi v1.5 (bukan deviasi migration) dan diuji eksplisit.
        $this->assertGreaterThan(0, (int) DB::table('stored_files')->insertGetId($this->row([
            'classification' => 'INTERNAL',
            'storage_path' => 'private/kapital.pdf',
        ])));
    }

    public function test_duplicate_disk_and_storage_path_is_rejected(): void
    {
        DB::table('stored_files')->insert($this->row(['disk' => 'private', 'storage_path' => 'private/sama.pdf']));

        // Kombinasi disk + storage_path sama ditolak unique uq_stored_files_path.
        $this->assertInsertRejected('stored_files', $this->row(['disk' => 'private', 'storage_path' => 'private/sama.pdf']));

        // Path sama di disk berbeda tetap boleh.
        $this->assertGreaterThan(0, (int) DB::table('stored_files')->insertGetId($this->row(['disk' => 'public', 'storage_path' => 'private/sama.pdf'])));

        // Disk sama dengan path berbeda tetap boleh.
        $this->assertGreaterThan(0, (int) DB::table('stored_files')->insertGetId($this->row(['disk' => 'private', 'storage_path' => 'private/beda.pdf'])));
    }

    public function test_uploaded_by_must_reference_existing_user_and_can_be_null(): void
    {
        $this->assertInsertRejected('stored_files', $this->row(['uploaded_by' => 999999]));

        $this->assertGreaterThan(0, (int) DB::table('stored_files')->insertGetId($this->row([
            'uploaded_by' => null,
            'storage_path' => 'private/tanpa-pengunggah.pdf',
        ])));

        $userId = (int) DB::table('users')->insertGetId(['username' => 'pengunggah-fk', 'password' => 'hash-fixture']);

        $fileId = (int) DB::table('stored_files')->insertGetId($this->row([
            'uploaded_by' => $userId,
            'storage_path' => 'private/dengan-pengunggah.pdf',
        ]));

        $this->assertSame($userId, (int) DB::table('stored_files')->where('id', $fileId)->value('uploaded_by'));
    }

    public function test_deleting_uploader_sets_uploaded_by_null(): void
    {
        $userId = (int) DB::table('users')->insertGetId(['username' => 'pengunggah-hapus', 'password' => 'hash-fixture']);

        $fileId = (int) DB::table('stored_files')->insertGetId($this->row(['uploaded_by' => $userId]));

        DB::table('users')->where('id', $userId)->delete();

        $row = DB::table('stored_files')->where('id', $fileId)->first();

        $this->assertNotNull($row, 'Baris stored_files tidak boleh ikut terhapus.');
        $this->assertNull($row->uploaded_by, 'ON DELETE SET NULL harus mengosongkan uploaded_by.');
    }

    public function test_sha256_hash_stores_binary_32_bytes(): void
    {
        $hash = str_repeat("\xAB", 32);

        $id = (int) DB::table('stored_files')->insertGetId($this->row(['sha256_hash' => $hash]));

        $stored = (string) DB::table('stored_files')->where('id', $id)->value('sha256_hash');

        $this->assertSame(32, strlen($stored), 'sha256_hash harus tersimpan tepat 32 byte (BINARY(32)).');
        $this->assertSame($hash, $stored);
    }

    public function test_file_foreign_keys_reject_missing_stored_files_ids(): void
    {
        $chain = $this->regionChain('RW-FK-MISSING');
        $positionId = $this->insertPosition($chain['rw']);

        // Id yatim ditolak ketiga FK Phase 1A.3b.
        $this->assertInsertRejected('rws', ['code' => 'RW-FK-A', 'name' => 'RW FK A', 'logo_file_id' => 999999]);
        $this->assertInsertRejected('resident_documents', [
            'resident_id' => $chain['resident'],
            'document_type' => 'ktp',
            'file_id' => 999999,
        ]);
        $this->assertInsertRejected('officer_terms', [
            'position_id' => $positionId,
            'display_name' => 'Foto Yatim',
            'term_start' => '2026-01-01',
            'photo_file_id' => 999999,
        ]);

        // Id stored_files nyata (dan NULL untuk kolom nullable) diterima.
        $this->assertGreaterThan(0, (int) DB::table('rws')->insertGetId([
            'code' => 'RW-FK-B',
            'name' => 'RW FK B',
            'logo_file_id' => $this->insertFile('private/logo-fk.png', 'image/png'),
        ]));
        $this->assertGreaterThan(0, (int) DB::table('rws')->insertGetId([
            'code' => 'RW-FK-C',
            'name' => 'RW FK C',
            'logo_file_id' => null,
        ]));
        $this->assertGreaterThan(0, (int) DB::table('resident_documents')->insertGetId([
            'resident_id' => $chain['resident'],
            'document_type' => 'ktp',
            'file_id' => $this->insertFile('private/dokumen-fk.pdf', 'application/pdf'),
        ]));
        $this->assertGreaterThan(0, (int) DB::table('officer_terms')->insertGetId([
            'position_id' => $positionId,
            'display_name' => 'Pengurus Berfoto',
            'term_start' => '2026-01-01',
            'photo_file_id' => $this->insertFile('private/foto-fk.png', 'image/png'),
        ]));
    }

    public function test_set_null_foreign_keys_clear_references_when_stored_file_is_hard_deleted(): void
    {
        $chain = $this->regionChain('RW-FK-SETNULL');
        $positionId = $this->insertPosition($chain['rw']);

        $logoFileId = $this->insertFile('private/logo-setnull.png', 'image/png');
        $photoFileId = $this->insertFile('private/foto-setnull.png', 'image/png');

        $rwId = (int) DB::table('rws')->insertGetId([
            'code' => 'RW-SETNULL',
            'name' => 'RW Set Null',
            'logo_file_id' => $logoFileId,
        ]);
        $termId = (int) DB::table('officer_terms')->insertGetId([
            'position_id' => $positionId,
            'display_name' => 'Pengurus Berfoto',
            'term_start' => '2026-01-01',
            'photo_file_id' => $photoFileId,
        ]);

        // Hard delete lewat forceDelete() memicu ON DELETE SET NULL.
        StoredFile::withTrashed()->findOrFail($logoFileId)->forceDelete();
        StoredFile::withTrashed()->findOrFail($photoFileId)->forceDelete();

        $this->assertNull(DB::table('rws')->where('id', $rwId)->value('logo_file_id'));
        $this->assertNull(DB::table('officer_terms')->where('id', $termId)->value('photo_file_id'));
        $this->assertSame(0, StoredFile::withTrashed()->whereIn('id', [$logoFileId, $photoFileId])->count());
    }

    public function test_restrict_foreign_key_blocks_hard_delete_of_referenced_stored_file(): void
    {
        $chain = $this->regionChain('RW-FK-RESTRICT');

        $fileId = $this->insertFile('private/dokumen-restrict.pdf', 'application/pdf');

        $documentId = (int) DB::table('resident_documents')->insertGetId([
            'resident_id' => $chain['resident'],
            'document_type' => 'ktp',
            'file_id' => $fileId,
        ]);

        // RESTRICT: hard delete stored_files ditolak selama direferensikan dokumen.
        $rejected = false;

        try {
            StoredFile::withTrashed()->findOrFail($fileId)->forceDelete();
        } catch (QueryException) {
            $rejected = true;
        }

        $this->assertTrue($rejected, 'forceDelete stored_files seharusnya ditolak FK RESTRICT.');

        // Baris masih ada; setelah referensi dokumen dilepas, hard delete berhasil.
        $this->assertNotNull(StoredFile::withTrashed()->find($fileId));

        DB::table('resident_documents')->where('id', $documentId)->delete();

        StoredFile::withTrashed()->findOrFail($fileId)->forceDelete();

        $this->assertNull(StoredFile::withTrashed()->find($fileId));
    }

    public function test_soft_deleted_stored_file_keeps_references_and_remains_valid_fk_target(): void
    {
        $chain = $this->regionChain('RW-FK-SOFT');
        $positionId = $this->insertPosition($chain['rw']);

        $fileId = $this->insertFile('private/dokumen-soft.pdf', 'application/pdf');

        $rwId = (int) DB::table('rws')->insertGetId([
            'code' => 'RW-SOFT',
            'name' => 'RW Soft Delete',
            'logo_file_id' => $fileId,
        ]);
        $documentId = (int) DB::table('resident_documents')->insertGetId([
            'resident_id' => $chain['resident'],
            'document_type' => 'ktp',
            'file_id' => $fileId,
        ]);
        $termId = (int) DB::table('officer_terms')->insertGetId([
            'position_id' => $positionId,
            'display_name' => 'Pengurus Soft Delete',
            'term_start' => '2026-01-01',
            'photo_file_id' => $fileId,
        ]);

        // Soft delete TIDAK memicu aksi ON DELETE FK: ketiga referensi tetap ada.
        StoredFile::findOrFail($fileId)->delete();

        $this->assertSoftDeleted('stored_files', ['id' => $fileId]);
        $this->assertSame($fileId, (int) DB::table('rws')->where('id', $rwId)->value('logo_file_id'));
        $this->assertSame($fileId, (int) DB::table('resident_documents')->where('id', $documentId)->value('file_id'));
        $this->assertSame($fileId, (int) DB::table('officer_terms')->where('id', $termId)->value('photo_file_id'));

        // Baris fisik masih menjadi target FK yang valid: referensi baru boleh ditambahkan.
        $this->assertGreaterThan(0, (int) DB::table('resident_documents')->insertGetId([
            'resident_id' => $chain['resident'],
            'document_type' => 'akta',
            'file_id' => $fileId,
        ]));

        // restore() mengembalikan file ke query normal tanpa menyentuh referensi.
        $restored = StoredFile::withTrashed()->findOrFail($fileId);

        $this->assertTrue($restored->restore());

        $this->assertNotNull(StoredFile::find($fileId));
        $this->assertSame($fileId, (int) DB::table('rws')->where('id', $rwId)->value('logo_file_id'));
    }

    /**
     * @param  array<string, mixed>  $overrides
     * @return array<string, mixed>
     */
    private function row(array $overrides = []): array
    {
        return array_merge([
            'disk' => 'private',
            'storage_path' => 'private/uji.pdf',
            'original_filename' => 'uji.pdf',
            'generated_filename' => 'uji-0001.pdf',
            'mime_type' => 'application/pdf',
            'size_bytes' => 1024,
        ], $overrides);
    }

    /**
     * Rantai wilayah minimal (rws → rts → households → residents) untuk uji FK.
     *
     * @return array<string, int>
     */
    private function regionChain(string $code): array
    {
        $rwId = (int) DB::table('rws')->insertGetId(['code' => $code, 'name' => 'RW '.$code]);
        $rtId = (int) DB::table('rts')->insertGetId(['rw_id' => $rwId, 'rt_number' => '001']);
        $householdId = (int) DB::table('households')->insertGetId(['rw_id' => $rwId, 'rt_id' => $rtId]);
        $residentId = (int) DB::table('residents')->insertGetId([
            'rw_id' => $rwId,
            'household_id' => $householdId,
            'full_name' => 'Warga Uji FK',
        ]);

        return ['rw' => $rwId, 'rt' => $rtId, 'household' => $householdId, 'resident' => $residentId];
    }

    private function insertPosition(int $rwId): int
    {
        return (int) DB::table('organization_positions')->insertGetId([
            'rw_id' => $rwId,
            'scope_type' => 'rw',
            'position_name' => 'Jabatan Uji FK',
        ]);
    }

    private function insertFile(string $storagePath, string $mimeType = 'application/octet-stream'): int
    {
        return (int) DB::table('stored_files')->insertGetId($this->row([
            'storage_path' => $storagePath,
            'mime_type' => $mimeType,
        ]));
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
}
