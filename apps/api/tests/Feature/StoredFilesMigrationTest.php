<?php

namespace Tests\Feature;

use Illuminate\Database\Schema\Blueprint;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use RuntimeException;
use Tests\Support\InspectsMySqlSchema;
use Tests\TestCase;

/**
 * Phase 1A.3b — verifikasi perilaku migration
 * `2026_12_27_300002_add_stored_files_foreign_keys_to_existing_tables`:
 * fail-closed saat ada referensi yatim, kepemilikan index pendukung
 * deterministik, dan rollback yang melepas FK + index milik migration saja.
 *
 * Berjalan di MySQL (rt_rw_digital_test) lewat RefreshDatabase + preflight
 * safety guard. DDL MySQL melakukan implicit commit, sehingga setiap test
 * memulihkan state skema kanonik di akhirnya.
 */
class StoredFilesMigrationTest extends TestCase
{
    use InspectsMySqlSchema;
    use RefreshDatabase;

    public function test_migration_fails_closed_on_orphan_references(): void
    {
        $migration = $this->fileForeignKeyMigration();

        // Simulasikan kondisi sebelum migration: lepas tiga FK + index milik migration.
        $migration->down();

        $filesBefore = (int) DB::table('stored_files')->count();

        // Data referensi yatim: nilai FK non-NULL tanpa baris pasangan di stored_files.
        $rwId = (int) DB::table('rws')->insertGetId([
            'code' => 'RW-MIG-ORPHAN',
            'name' => 'RW Orphan',
            'logo_file_id' => 990001,
        ]);
        $rtId = (int) DB::table('rts')->insertGetId(['rw_id' => $rwId, 'rt_number' => '001']);
        $householdId = (int) DB::table('households')->insertGetId(['rw_id' => $rwId, 'rt_id' => $rtId]);
        $residentId = (int) DB::table('residents')->insertGetId([
            'rw_id' => $rwId,
            'household_id' => $householdId,
            'full_name' => 'Warga Orphan',
        ]);
        $documentId = (int) DB::table('resident_documents')->insertGetId([
            'resident_id' => $residentId,
            'document_type' => 'ktp',
            'file_id' => 990002,
        ]);
        $positionId = (int) DB::table('organization_positions')->insertGetId([
            'rw_id' => $rwId,
            'scope_type' => 'rw',
            'position_name' => 'Jabatan Orphan',
        ]);
        $termId = (int) DB::table('officer_terms')->insertGetId([
            'position_id' => $positionId,
            'display_name' => 'Pengurus Orphan',
            'term_start' => '2026-01-01',
            'photo_file_id' => 990003,
        ]);

        $exception = null;

        try {
            $migration->up();
        } catch (RuntimeException $e) {
            $exception = $e;
        }

        $this->assertNotNull($exception, 'Migration harus gagal (fail-closed) saat ada referensi yatim.');

        $message = (string) $exception->getMessage();

        // Pesan exception menunjukkan tabel, kolom, dan jumlah orphan.
        $this->assertStringContainsString('rws.logo_file_id: 1 record', $message);
        $this->assertStringContainsString('resident_documents.file_id: 1 record', $message);
        $this->assertStringContainsString('officer_terms.photo_file_id: 1 record', $message);

        // Tidak ada FK yang terpasang sebagian.
        foreach (['fk_rws_logo_file', 'fk_resident_documents_file', 'fk_officer_terms_photo'] as $name) {
            $this->assertNull($this->findForeignKey($name), "FK {$name} tidak boleh terpasang setelah kegagalan fail-closed.");
        }

        // Data existing tidak diubah atau dibersihkan otomatis.
        $this->assertSame(990001, (int) DB::table('rws')->where('id', $rwId)->value('logo_file_id'));
        $this->assertSame(990002, (int) DB::table('resident_documents')->where('id', $documentId)->value('file_id'));
        $this->assertSame(990003, (int) DB::table('officer_terms')->where('id', $termId)->value('photo_file_id'));
        $this->assertSame($filesBefore, (int) DB::table('stored_files')->count(), 'Migration tidak boleh membuat/menghapus baris stored_files otomatis.');

        // Pulihkan state kanonik untuk test berikutnya: bersihkan data uji, pasang kembali FK.
        DB::table('officer_terms')->where('id', $termId)->delete();
        DB::table('organization_positions')->where('id', $positionId)->delete();
        DB::table('resident_documents')->where('id', $documentId)->delete();
        DB::table('residents')->where('id', $residentId)->delete();
        DB::table('households')->where('id', $householdId)->delete();
        DB::table('rts')->where('id', $rtId)->delete();
        DB::table('rws')->where('id', $rwId)->delete();

        $migration->up();

        foreach (['fk_rws_logo_file', 'fk_resident_documents_file', 'fk_officer_terms_photo'] as $name) {
            $this->assertNotNull($this->findForeignKey($name), "FK {$name} harus terpasang setelah up() berhasil.");
        }
    }

    public function test_rollback_drops_only_migration_owned_indexes(): void
    {
        $migration = $this->fileForeignKeyMigration();

        // Index tambahan yang BUKAN milik migration ini.
        Schema::table('rws', function (Blueprint $table) {
            $table->index(['logo_file_id', 'is_active'], 'idx_rws_logo_active_custom');
        });
        Schema::table('resident_documents', function (Blueprint $table) {
            $table->index('file_id', 'idx_rd_file_custom');
        });
        Schema::table('officer_terms', function (Blueprint $table) {
            $table->index('photo_file_id', 'idx_ot_photo_custom');
        });

        $migration->down();

        // FK terlepas.
        foreach (['fk_rws_logo_file', 'fk_resident_documents_file', 'fk_officer_terms_photo'] as $name) {
            $this->assertNull($this->findForeignKey($name), "FK {$name} harus dilepas oleh down().");
        }

        // Index milik migration dilepas.
        $owned = [
            'rws' => 'idx_rws_logo_file_id',
            'resident_documents' => 'idx_resident_documents_file_id',
            'officer_terms' => 'idx_officer_terms_photo_file_id',
        ];

        foreach ($owned as $table => $index) {
            $this->assertFalse($this->hasIndexNamed($table, $index), "Index {$index} harus dilepas oleh down().");
        }

        // Index yang bukan milik migration dipertahankan.
        $this->assertTrue($this->hasIndexNamed('rws', 'idx_rws_logo_active_custom'));
        $this->assertTrue($this->hasIndexNamed('resident_documents', 'idx_rd_file_custom'));
        $this->assertTrue($this->hasIndexNamed('officer_terms', 'idx_ot_photo_custom'));

        // Pulihkan state kanonik: lepas index tambahan, pasang kembali FK + index milik migration.
        Schema::table('rws', function (Blueprint $table) {
            $table->dropIndex('idx_rws_logo_active_custom');
        });
        Schema::table('resident_documents', function (Blueprint $table) {
            $table->dropIndex('idx_rd_file_custom');
        });
        Schema::table('officer_terms', function (Blueprint $table) {
            $table->dropIndex('idx_ot_photo_custom');
        });

        $migration->up();

        foreach (['fk_rws_logo_file', 'fk_resident_documents_file', 'fk_officer_terms_photo'] as $name) {
            $this->assertNotNull($this->findForeignKey($name));
        }

        foreach ($owned as $table => $index) {
            $this->assertTrue($this->hasIndexNamed($table, $index), "Index {$index} harus terpasang kembali setelah up().");
        }
    }

    public function test_up_reuses_existing_supporting_index_without_creating_duplicate(): void
    {
        $migration = $this->fileForeignKeyMigration();

        $migration->down();

        // Index pendukung yang sudah ada sebelum FK dipasang.
        Schema::table('resident_documents', function (Blueprint $table) {
            $table->index('file_id', 'idx_rd_file_preexisting');
        });

        $migration->up();

        $row = $this->findForeignKey('fk_resident_documents_file');

        $this->assertNotNull($row, 'FK harus terpasang memakai index pendukung yang sudah ada.');

        // Tidak ada index duplikat: tepat satu index non-PRIMARY dengan file_id sebagai kolom pertama.
        $names = array_map(
            static fn (object $row): string => (string) $row->index_name,
            $this->normalizeRows(DB::select(
                "SELECT DISTINCT index_name FROM information_schema.statistics WHERE table_schema = DATABASE() AND table_name = 'resident_documents' AND column_name = 'file_id' AND seq_in_index = 1 AND index_name <> 'PRIMARY'"
            ))
        );

        $this->assertSame(['idx_rd_file_preexisting'], $names);

        // Pulihkan state kanonik: lepas FK dulu (down) agar index pendukung
        // tidak lagi "needed in a foreign key constraint", baru ganti index.
        $migration->down();

        Schema::table('resident_documents', function (Blueprint $table) {
            $table->dropIndex('idx_rd_file_preexisting');
        });

        $migration->up();

        $this->assertTrue($this->hasIndexNamed('resident_documents', 'idx_resident_documents_file_id'));
    }

    /**
     * Instance migration Phase 1A.3b (anonim) untuk diuji langsung.
     */
    private function fileForeignKeyMigration(): object
    {
        return require database_path('migrations/2026_12_27_300002_add_stored_files_foreign_keys_to_existing_tables.php');
    }

    private function hasIndexNamed(string $tableName, string $indexName): bool
    {
        $rows = DB::select(
            'SELECT index_name FROM information_schema.statistics WHERE table_schema = DATABASE() AND table_name = ? AND index_name = ?',
            [$tableName, $indexName]
        );

        return $rows !== [];
    }
}
