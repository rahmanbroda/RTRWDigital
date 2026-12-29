<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\Support\InspectsMySqlSchema;
use Tests\TestCase;

/**
 * Phase 1A.3a/1A.3b — verifikasi STRUKTUR database tabel `stored_files`: kolom &
 * metadata lengkap (tipe, nullability, default), primary key, unique, index,
 * FK internal `uploaded_by`, CHECK classification, serta tiga FK file yang
 * dipasang pada Phase 1A.3b (`fk_rws_logo_file`, `fk_resident_documents_file`,
 * `fk_officer_terms_photo`) beserta index pendukungnya. Berjalan di MySQL
 * (rt_rw_digital_test) lewat RefreshDatabase + preflight safety guard.
 */
class StoredFilesSchemaTest extends TestCase
{
    use InspectsMySqlSchema;
    use RefreshDatabase;

    public function test_stored_files_tests_run_against_mysql_test_database(): void
    {
        $this->assertSame('mysql', DB::connection()->getDriverName());
        $this->assertSame('rt_rw_digital_test', DB::connection()->getDatabaseName());
        $this->assertSame('rt_rw_digital_test', (string) DB::selectOne('SELECT DATABASE() AS db')->db);
    }

    public function test_stored_files_and_later_group_three_tables_exist(): void
    {
        $this->assertTrue(Schema::hasTable('stored_files'), 'Tabel stored_files harus tersedia.');

        // Tabel lain di grup 03: `settings` dibuat Phase 1A.3c, `audit_logs`
        // dibuat Phase 1A.3d, dan `notifications` dibuat Phase 1A.3e
        // (keputusan U-06 disetujui) — assertion "belum dibuat" diperbarui
        // menjadi tersedia.
        $this->assertTrue(Schema::hasTable('settings'), 'Tabel settings harus tersedia mulai Phase 1A.3c.');
        $this->assertTrue(Schema::hasTable('audit_logs'), 'Tabel audit_logs harus tersedia mulai Phase 1A.3d.');
        $this->assertTrue(Schema::hasTable('notifications'), 'Tabel notifications harus tersedia mulai Phase 1A.3e.');
    }

    public function test_column_list_matches_schema_v15_exactly_and_in_order(): void
    {
        $expected = [
            'id',
            'disk',
            'storage_path',
            'original_filename',
            'generated_filename',
            'mime_type',
            'extension',
            'size_bytes',
            'sha256_hash',
            'classification',
            'uploaded_by',
            'uploaded_at',
            'deleted_at',
        ];

        $this->assertSame($expected, $this->columnNames('stored_files'), 'Kolom tabel stored_files tidak sesuai schema v1.5.');
    }

    public function test_table_has_no_created_at_or_updated_at_columns(): void
    {
        $this->assertFalse(Schema::hasColumn('stored_files', 'created_at'), 'stored_files tidak boleh memiliki created_at (baseline v1.5).');
        $this->assertFalse(Schema::hasColumn('stored_files', 'updated_at'), 'stored_files tidak boleh memiliki updated_at (baseline v1.5).');
    }

    /**
     * Metadata LENGKAP seluruh kolom tabel stored_files.
     *
     * Keputusan pemilik produk Phase 1A.3a: kolom waktu mengikuti baseline
     * secara persis — `uploaded_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP
     * dan `deleted_at` DATETIME NULL tanpa default. Ini pengecualian
     * terdokumentasi terhadap konvensi umum MIGRATION_STRATEGY §4.
     *
     * Format entri: kolom => [column_type, nullable, default].
     */
    public function test_full_column_metadata_matches_schema_v15(): void
    {
        $expected = [
            'id' => ['bigint unsigned', false, null],
            'disk' => ['varchar(40)', false, 'private'],
            'storage_path' => ['varchar(500)', false, null],
            'original_filename' => ['varchar(255)', false, null],
            'generated_filename' => ['varchar(255)', false, null],
            'mime_type' => ['varchar(120)', false, null],
            'extension' => ['varchar(20)', true, null],
            'size_bytes' => ['bigint unsigned', false, null],
            'sha256_hash' => ['binary(32)', true, null],
            'classification' => ['varchar(30)', false, 'internal'],
            'uploaded_by' => ['bigint unsigned', true, null],
            'uploaded_at' => ['datetime', false, 'CURRENT_TIMESTAMP'],
            'deleted_at' => ['datetime', true, null],
        ];

        $actual = $this->columnsByTable('stored_files');

        $this->assertSame(array_keys($expected), array_keys($actual), 'Daftar/urutan kolom stored_files tidak sesuai schema v1.5.');

        foreach ($expected as $column => [$columnType, $nullable, $default]) {
            $meta = $actual[$column];

            $this->assertSame($columnType, strtolower((string) $meta->column_type), "stored_files.{$column}: column_type harus {$columnType}.");
            $expectedDataType = preg_split('/[\s(]/', $columnType)[0];
            $this->assertSame($expectedDataType, strtolower((string) $meta->data_type), "stored_files.{$column}: data_type harus {$expectedDataType}.");
            $this->assertSame($nullable ? 'YES' : 'NO', (string) $meta->is_nullable, "stored_files.{$column}: nullability tidak sesuai.");

            $actualDefault = $meta->column_default === null ? null : trim((string) $meta->column_default, "'");
            $this->assertSame($default, $actualDefault, "stored_files.{$column}: default tidak sesuai.");

            $extra = strtolower((string) $meta->extra);
            if ($column === 'id') {
                $this->assertStringContainsString('auto_increment', $extra, 'stored_files.id harus AUTO_INCREMENT.');
            } else {
                $this->assertStringNotContainsString('auto_increment', $extra, "stored_files.{$column} tidak boleh AUTO_INCREMENT.");
            }
        }
    }

    public function test_uploaded_at_is_datetime_not_null_default_current_timestamp_without_on_update(): void
    {
        $meta = $this->columnsByTable('stored_files')['uploaded_at'];

        $this->assertSame('datetime', strtolower((string) $meta->column_type), 'uploaded_at harus DATETIME.');
        $this->assertSame('NO', (string) $meta->is_nullable, 'uploaded_at harus NOT NULL.');
        $this->assertSame('CURRENT_TIMESTAMP', trim((string) $meta->column_default, "'"), 'uploaded_at default harus CURRENT_TIMESTAMP.');

        $extra = strtolower((string) $meta->extra);
        $this->assertStringContainsString('default_generated', $extra, 'uploaded_at harus DEFAULT_GENERATED (ekspresi CURRENT_TIMESTAMP).');
        $this->assertStringNotContainsString('on update', $extra, 'uploaded_at tidak boleh ON UPDATE CURRENT_TIMESTAMP.');

        $deletedAt = $this->columnsByTable('stored_files')['deleted_at'];
        $this->assertSame('datetime', strtolower((string) $deletedAt->column_type), 'deleted_at harus DATETIME.');
        $this->assertSame('YES', (string) $deletedAt->is_nullable, 'deleted_at harus nullable.');
        $this->assertNull($deletedAt->column_default, 'deleted_at tidak boleh punya default.');
    }

    public function test_primary_key_is_bigint_unsigned_auto_increment(): void
    {
        $column = $this->columnsByTable('stored_files')['id'];

        $this->assertSame('bigint unsigned', strtolower((string) $column->column_type), 'stored_files.id harus BIGINT UNSIGNED.');
        $this->assertSame('NO', (string) $column->is_nullable, 'stored_files.id harus NOT NULL.');
        $this->assertStringContainsString('auto_increment', strtolower((string) $column->extra), 'stored_files.id harus AUTO_INCREMENT.');

        $pk = $this->normalizeRows(DB::select(
            "SELECT column_name FROM information_schema.key_column_usage WHERE table_schema = DATABASE() AND table_name = ? AND constraint_name = 'PRIMARY'",
            ['stored_files']
        ));

        $this->assertCount(1, $pk, 'stored_files harus memiliki primary key tunggal.');
        $this->assertSame('id', (string) $pk[0]->column_name);
    }

    public function test_unique_indexes_match_schema(): void
    {
        $this->assertSame(
            ['uq_stored_files_path' => ['disk', 'storage_path']],
            $this->indexesByTable('stored_files', unique: true),
            'Unique index tabel stored_files tidak sesuai schema v1.5.'
        );
    }

    public function test_secondary_indexes_match_schema(): void
    {
        $expected = [
            'idx_stored_files_classification' => ['classification', 'uploaded_at'],
            'idx_stored_files_uploader' => ['uploaded_by'],
        ];

        $actual = $this->indexesByTable('stored_files', unique: false);

        foreach ($expected as $name => $columns) {
            $this->assertArrayHasKey($name, $actual, "Index {$name} tidak ditemukan di tabel stored_files.");
            $this->assertSame($columns, $actual[$name], "Kolom index {$name} tidak sesuai schema v1.5.");
        }
    }

    public function test_uploader_foreign_key_matches_schema_with_set_null(): void
    {
        $row = $this->findForeignKey('fk_stored_files_uploader');

        $this->assertNotNull($row, 'Foreign key fk_stored_files_uploader tidak ditemukan.');
        $this->assertSame('stored_files', (string) $row->table_name);
        $this->assertSame('uploaded_by', (string) $row->column_name);
        $this->assertSame('users', (string) $row->referenced_table_name);
        $this->assertSame('id', (string) $row->referenced_column_name);
        $this->assertSame('SET NULL', (string) $row->delete_rule, 'Aturan ON DELETE fk_stored_files_uploader harus SET NULL.');
    }

    public function test_check_constraint_classification_exists_and_lists_allowed_values(): void
    {
        $raw = DB::selectOne(
            'SELECT tc.table_name, cc.check_clause
               FROM information_schema.table_constraints tc
               JOIN information_schema.check_constraints cc
                 ON cc.constraint_schema = tc.constraint_schema AND cc.constraint_name = tc.constraint_name
              WHERE tc.table_schema = DATABASE() AND tc.constraint_type = ? AND tc.constraint_name = ?',
            ['CHECK', 'chk_stored_files_classification']
        );
        $row = $raw === null ? null : $this->normalizeRow($raw);

        $this->assertNotNull($row, 'CHECK constraint chk_stored_files_classification tidak ditemukan.');
        $this->assertSame('stored_files', (string) $row->table_name);

        $clause = strtolower((string) $row->check_clause);
        $this->assertStringContainsString('classification', $clause);
        foreach (['public', 'internal', 'personal', 'sensitive'] as $value) {
            $this->assertStringContainsString($value, $clause, "CHECK classification harus memuat nilai {$value}.");
        }
    }

    public function test_file_foreign_keys_are_installed_with_expected_rules_and_supporting_indexes(): void
    {
        $expected = [
            'fk_rws_logo_file' => ['rws', 'logo_file_id', 'stored_files', 'id', 'SET NULL'],
            'fk_resident_documents_file' => ['resident_documents', 'file_id', 'stored_files', 'id', 'RESTRICT'],
            'fk_officer_terms_photo' => ['officer_terms', 'photo_file_id', 'stored_files', 'id', 'SET NULL'],
        ];

        foreach ($expected as $name => [$table, $column, $refTable, $refColumn, $deleteRule]) {
            $row = $this->findForeignKey($name);

            $this->assertNotNull($row, "Foreign key {$name} tidak ditemukan.");
            $this->assertSame($table, (string) $row->table_name, $name);
            $this->assertSame($column, (string) $row->column_name, $name);
            $this->assertSame($refTable, (string) $row->referenced_table_name, $name);
            $this->assertSame($refColumn, (string) $row->referenced_column_name, $name);
            $this->assertSame($deleteRule, (string) $row->delete_rule, "Aturan ON DELETE {$name} harus {$deleteRule}.");

            // Index pendukung wajib ada dengan kolom FK sebagai kolom pertamanya
            // (seq_in_index = 1). Nama index TIDAK diasumsikan sama dengan nama
            // constraint — MySQL 8 bebas memberi nama index pendukungnya.
            $supportingIndexes = $this->normalizeRows(DB::select(
                'SELECT DISTINCT index_name FROM information_schema.statistics WHERE table_schema = DATABASE() AND table_name = ? AND column_name = ? AND seq_in_index = 1 AND index_name <> ?',
                [$table, $column, 'PRIMARY']
            ));

            $this->assertNotEmpty($supportingIndexes, "Index pendukung {$name} tidak ditemukan pada kolom {$table}.{$column} (posisi pertama).");
        }

        // Tiga kolom lama tidak diubah oleh Phase 1A.3b (tipe & nullability baseline).
        $logo = $this->columnsByTable('rws')['logo_file_id'];
        $this->assertSame('bigint unsigned', strtolower((string) $logo->column_type));
        $this->assertSame('YES', (string) $logo->is_nullable);

        $file = $this->columnsByTable('resident_documents')['file_id'];
        $this->assertSame('bigint unsigned', strtolower((string) $file->column_type));
        $this->assertSame('NO', (string) $file->is_nullable, 'resident_documents.file_id harus tetap NOT NULL.');

        $photo = $this->columnsByTable('officer_terms')['photo_file_id'];
        $this->assertSame('bigint unsigned', strtolower((string) $photo->column_type));
        $this->assertSame('YES', (string) $photo->is_nullable, 'officer_terms.photo_file_id harus tetap nullable.');
    }

    public function test_table_uses_innodb_and_utf8mb4_unicode_ci(): void
    {
        $raw = DB::selectOne('SELECT engine, table_collation FROM information_schema.tables WHERE table_schema = DATABASE() AND table_name = ?', ['stored_files']);
        $row = $raw === null ? null : $this->normalizeRow($raw);

        $this->assertNotNull($row, 'Metadata tabel stored_files tidak ditemukan.');
        $this->assertSame('InnoDB', (string) $row->engine, 'stored_files harus InnoDB.');
        $this->assertSame('utf8mb4_unicode_ci', (string) $row->table_collation, 'stored_files harus utf8mb4_unicode_ci.');
    }

    public function test_upstream_tables_remain_intact(): void
    {
        foreach (['rws', 'rts', 'houses', 'households', 'residents', 'resident_events', 'resident_documents', 'roles', 'users', 'user_roles', 'kk_claims', 'organization_positions', 'officer_terms'] as $table) {
            $this->assertTrue(Schema::hasTable($table), "Tabel {$table} dari fase sebelumnya harus tetap ada.");
        }
    }
}
