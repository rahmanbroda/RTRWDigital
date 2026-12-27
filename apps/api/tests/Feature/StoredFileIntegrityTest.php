<?php

namespace Tests\Feature;

use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * Phase 1A.3a — uji integritas DATA tabel `stored_files`: default DDL, CHECK
 * classification, unique `(disk, storage_path)`, FK `uploaded_by` (menolak user
 * tidak valid; ON DELETE SET NULL), serta penyimpanan `sha256_hash` BINARY(32).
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
            $this->assertInsertRejected($this->row([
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
        $this->assertInsertRejected($this->row(['disk' => 'private', 'storage_path' => 'private/sama.pdf']));

        // Path sama di disk berbeda tetap boleh.
        $this->assertGreaterThan(0, (int) DB::table('stored_files')->insertGetId($this->row(['disk' => 'public', 'storage_path' => 'private/sama.pdf'])));

        // Disk sama dengan path berbeda tetap boleh.
        $this->assertGreaterThan(0, (int) DB::table('stored_files')->insertGetId($this->row(['disk' => 'private', 'storage_path' => 'private/beda.pdf'])));
    }

    public function test_uploaded_by_must_reference_existing_user_and_can_be_null(): void
    {
        $this->assertInsertRejected($this->row(['uploaded_by' => 999999]));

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
     * @param  array<string, mixed>  $data
     */
    private function assertInsertRejected(array $data): void
    {
        $rejected = false;

        try {
            DB::table('stored_files')->insert($data);
        } catch (QueryException) {
            $rejected = true;
        }

        $this->assertTrue($rejected, 'Insert ke tabel stored_files seharusnya ditolak database.');
    }
}
