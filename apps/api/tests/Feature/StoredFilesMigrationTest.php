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
 * fail-closed saat ada referensi yatim, fail-closed saat nama index yang
 * dicadangkan sudah dipakai index lain, kepemilikan index pendukung
 * deterministik, dan rollback yang melepas FK + index milik migration saja.
 *
 * Berjalan di MySQL (rt_rw_digital_test) lewat RefreshDatabase + preflight
 * safety guard. DDL MySQL melakukan implicit commit, sehingga setiap test
 * menjamin pemulihan state skema kanonik di blok `finally`: hanya record dan
 * index yang dibuat test terkait yang dibersihkan, FK dilepas lebih dulu
 * sebelum index pendukung dihapus, lalu FK + index wajib migration dipasang
 * kembali lewat up().
 */
class StoredFilesMigrationTest extends TestCase
{
    use InspectsMySqlSchema;
    use RefreshDatabase;

    /**
     * Cermin konstanta RELATIONS di file migration: nama constraint FK +
     * index eksplisit milik migration per tabel.
     */
    private const FILE_FK_RELATIONS = [
        ['table' => 'rws', 'constraint' => 'fk_rws_logo_file', 'index' => 'idx_rws_logo_file_id'],
        ['table' => 'resident_documents', 'constraint' => 'fk_resident_documents_file', 'index' => 'idx_resident_documents_file_id'],
        ['table' => 'officer_terms', 'constraint' => 'fk_officer_terms_photo', 'index' => 'idx_officer_terms_photo_file_id'],
    ];

    public function test_migration_fails_closed_on_orphan_references(): void
    {
        $migration = $this->fileForeignKeyMigration();

        // ID record uji — deklarasikan sebelum try agar finally dapat
        // membersihkan HANYA record yang dibuat test ini.
        $rwId = $rtId = $householdId = $residentId = $documentId = $positionId = $termId = null;

        try {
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

            // Pulihkan state kanonik untuk kelanjutan test: bersihkan data uji,
            // pasang kembali FK + index milik migration.
            $this->deleteOrphanTestRecords($rwId, $rtId, $householdId, $residentId, $documentId, $positionId, $termId);

            $migration->up();

            foreach (['fk_rws_logo_file', 'fk_resident_documents_file', 'fk_officer_terms_photo'] as $name) {
                $this->assertNotNull($this->findForeignKey($name), "FK {$name} harus terpasang setelah up() berhasil.");
            }
        } finally {
            // Jamin pemulihan skema kanonik meski assertion/test gagal di tengah:
            // hapus HANYA record milik test ini, pasang kembali FK + index wajib
            // migration. Tidak menyentuh tabel/data lain.
            $this->deleteOrphanTestRecords($rwId, $rtId, $householdId, $residentId, $documentId, $positionId, $termId);
            $this->restoreCanonicalFileForeignKeyState($migration);
        }
    }

    public function test_rollback_drops_only_migration_owned_indexes(): void
    {
        $migration = $this->fileForeignKeyMigration();

        // Index tambahan yang dibuat test ini (BUKAN milik migration).
        $testIndexes = [
            ['table' => 'rws', 'index' => 'idx_rws_logo_active_custom'],
            ['table' => 'resident_documents', 'index' => 'idx_rd_file_custom'],
            ['table' => 'officer_terms', 'index' => 'idx_ot_photo_custom'],
        ];

        try {
            // Index yang bukan milik migration dibuat SEBELUM down() agar
            // rollback benar-benar diuji terhadap index yang sudah ada.
            Schema::table('rws', function (Blueprint $table): void {
                $table->index(['logo_file_id', 'is_active'], 'idx_rws_logo_active_custom');
            });
            Schema::table('resident_documents', function (Blueprint $table): void {
                $table->index('file_id', 'idx_rd_file_custom');
            });
            Schema::table('officer_terms', function (Blueprint $table): void {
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

            // Pulihkan state kanonik: lepas index tambahan test, pasang kembali
            // FK + index milik migration.
            foreach ($testIndexes as $testIndex) {
                Schema::table($testIndex['table'], function (Blueprint $table) use ($testIndex): void {
                    $table->dropIndex($testIndex['index']);
                });
            }

            $migration->up();

            foreach (['fk_rws_logo_file', 'fk_resident_documents_file', 'fk_officer_terms_photo'] as $name) {
                $this->assertNotNull($this->findForeignKey($name));
            }

            foreach ($owned as $table => $index) {
                $this->assertTrue($this->hasIndexNamed($table, $index), "Index {$index} harus terpasang kembali setelah up().");
            }
        } finally {
            // Jamin pemulihan skema kanonik meski assertion/test gagal di tengah:
            // hanya index + FK Phase 1A.3b yang disentuh.
            $this->restoreCanonicalFileForeignKeyState($migration, $testIndexes);
        }
    }

    public function test_up_reuses_existing_supporting_index_without_creating_duplicate(): void
    {
        $migration = $this->fileForeignKeyMigration();

        // Index pendukung buatan test dengan nama non-eksplisit migration.
        $testIndexes = [
            ['table' => 'resident_documents', 'index' => 'idx_rd_file_preexisting'],
        ];

        try {
            $migration->down();

            // Index pendukung yang sudah ada sebelum FK dipasang.
            Schema::table('resident_documents', function (Blueprint $table): void {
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

            Schema::table('resident_documents', function (Blueprint $table): void {
                $table->dropIndex('idx_rd_file_preexisting');
            });

            $migration->up();

            $this->assertTrue($this->hasIndexNamed('resident_documents', 'idx_resident_documents_file_id'));
        } finally {
            // Jamin pemulihan skema kanonik meski assertion/test gagal di tengah.
            $this->restoreCanonicalFileForeignKeyState($migration, $testIndexes);
        }
    }

    public function test_up_fails_closed_when_reserved_index_name_is_taken(): void
    {
        $migration = $this->fileForeignKeyMigration();

        // Index pendukung buatan test dengan nama non-eksplisit migration
        // (dipakai kembali saat konflik nama index diselesaikan).
        $testIndexes = [
            ['table' => 'resident_documents', 'index' => 'idx_rd_file_custom'],
        ];

        try {
            // Simulasikan kondisi sebelum migration: lepas FK + index milik migration.
            $migration->down();

            // Index dengan nama eksplisit milik migration sudah ada SEBELUM up()
            // — bukan dibuat oleh migration ini → konflik nama harus gagal closed.
            Schema::table('resident_documents', function (Blueprint $table): void {
                $table->index('file_id', 'idx_resident_documents_file_id');
            });

            $exception = null;

            try {
                $migration->up();
            } catch (RuntimeException $e) {
                $exception = $e;
            }

            $this->assertNotNull($exception, 'Migration harus gagal (fail-closed) saat nama index yang dicadangkan sudah dipakai index yang sudah ada.');

            // Pesan exception menjelaskan tabel dan nama index yang konflik.
            $this->assertStringContainsString('resident_documents', $exception->getMessage());
            $this->assertStringContainsString('idx_resident_documents_file_id', $exception->getMessage());

            // Konflik terdeteksi sebelum DDL: tidak ada FK terpasang sebagian.
            foreach (['fk_rws_logo_file', 'fk_resident_documents_file', 'fk_officer_terms_photo'] as $name) {
                $this->assertNull($this->findForeignKey($name), "FK {$name} tidak boleh terpasang setelah konflik nama index.");
            }

            // Index yang sudah ada tidak dihapus atau diubah oleh migration.
            $this->assertTrue($this->hasIndexNamed('resident_documents', 'idx_resident_documents_file_id'));
            $this->assertSame(
                ['file_id'],
                $this->indexesByTable('resident_documents', false)['idx_resident_documents_file_id'],
                'Index yang konflik tidak boleh diubah kolomnya oleh migration.'
            );

            // Index pendukung dengan nama lain tetap dapat digunakan: ganti nama
            // index konflik ke nama lain, up() memakainya tanpa duplikat.
            Schema::table('resident_documents', function (Blueprint $table): void {
                $table->dropIndex('idx_resident_documents_file_id');
                $table->index('file_id', 'idx_rd_file_custom');
            });

            $migration->up();

            $this->assertNotNull($this->findForeignKey('fk_resident_documents_file'));
            $this->assertTrue($this->hasIndexNamed('resident_documents', 'idx_rd_file_custom'));
            $this->assertFalse($this->hasIndexNamed('resident_documents', 'idx_resident_documents_file_id'));

            // Rollback mempertahankan index yang bukan dibuat oleh migration.
            $migration->down();

            $this->assertNull($this->findForeignKey('fk_resident_documents_file'));
            $this->assertTrue($this->hasIndexNamed('resident_documents', 'idx_rd_file_custom'));
        } finally {
            // Jamin pemulihan skema kanonik meski assertion/test gagal di tengah:
            // index test dilepas, FK + index wajib migration dipasang kembali.
            $this->restoreCanonicalFileForeignKeyState($migration, $testIndexes);
        }
    }

    /**
     * Hapus HANYA record yang dibuat test fail-closed (urutan aman FK:
     * child → parent). ID null berarti record belum dibuat → dilewati.
     */
    private function deleteOrphanTestRecords(?int $rwId, ?int $rtId, ?int $householdId, ?int $residentId, ?int $documentId, ?int $positionId, ?int $termId): void
    {
        if ($termId !== null) {
            DB::table('officer_terms')->where('id', $termId)->delete();
        }

        if ($positionId !== null) {
            DB::table('organization_positions')->where('id', $positionId)->delete();
        }

        if ($documentId !== null) {
            DB::table('resident_documents')->where('id', $documentId)->delete();
        }

        if ($residentId !== null) {
            DB::table('residents')->where('id', $residentId)->delete();
        }

        if ($householdId !== null) {
            DB::table('households')->where('id', $householdId)->delete();
        }

        if ($rtId !== null) {
            DB::table('rts')->where('id', $rtId)->delete();
        }

        if ($rwId !== null) {
            DB::table('rws')->where('id', $rwId)->delete();
        }
    }

    /**
     * Pulihkan state skema kanonik Phase 1A.3b (idempoten):
     *  1. lepas FK yang masih terpasang (FK dulu agar index pendukung bebas
     *     dihapus/diganti);
     *  2. lepas index milik migration + index yang dibuat test terkait;
     *  3. pasang kembali FK + index wajib migration lewat up().
     *
     * Hanya menyentuh tiga tabel FK Phase 1A.3b — tidak ada tabel/data lain
     * yang diubah, dan berjalan di database test (safety guard TestCase aktif).
     *
     * @param  object  $migration  instance migration Phase 1A.3b
     * @param  list<array{table: string, index: string}>  $testIndexes  index buatan test terkait
     */
    private function restoreCanonicalFileForeignKeyState(object $migration, array $testIndexes = []): void
    {
        foreach (self::FILE_FK_RELATIONS as $relation) {
            // 1. Lepas FK Phase 1A.3b yang masih terpasang.
            if ($this->findForeignKey($relation['constraint']) !== null) {
                Schema::table($relation['table'], function (Blueprint $table) use ($relation): void {
                    $table->dropForeign($relation['constraint']);
                });
            }
        }

        foreach (self::FILE_FK_RELATIONS as $relation) {
            // 2a. Lepas index milik migration yang masih ada.
            if ($this->hasIndexNamed($relation['table'], $relation['index'])) {
                Schema::table($relation['table'], function (Blueprint $table) use ($relation): void {
                    $table->dropIndex($relation['index']);
                });
            }
        }

        foreach ($testIndexes as $testIndex) {
            // 2b. Lepas index yang dibuat test terkait.
            if ($this->hasIndexNamed($testIndex['table'], $testIndex['index'])) {
                Schema::table($testIndex['table'], function (Blueprint $table) use ($testIndex): void {
                    $table->dropIndex($testIndex['index']);
                });
            }
        }

        // 3. Pasang kembali FK + index wajib migration (up() menjalankan
        //    preflight fail-closed: konflik nama index + referensi yatim).
        $migration->up();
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
