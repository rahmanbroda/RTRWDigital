<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\Support\InspectsMySqlSchema;
use Tests\TestCase;

/**
 * Phase 1A.3c — verifikasi STRUKTUR database tabel `settings`: kolom &
 * metadata lengkap (tipe, nullability, default), primary key, unique
 * `uq_settings_key`, FK `fk_settings_updated_by`, index pendukung FK, tidak ada
 * CHECK tambahan, engine/collation, serta timestamp nullable tanpa default DB
 * (keputusan MIGRATION_STRATEGY §4, disengaja berbeda dari DDL v1.5).
 *
 * Berjalan di MySQL (rt_rw_digital_test) lewat RefreshDatabase + preflight
 * safety guard.
 */
class SettingsSchemaTest extends TestCase
{
    use InspectsMySqlSchema;
    use RefreshDatabase;

    public function test_settings_tests_run_against_mysql_test_database(): void
    {
        $this->assertSame('mysql', DB::connection()->getDriverName());
        $this->assertSame('rt_rw_digital_test', DB::connection()->getDatabaseName());
        $this->assertSame('rt_rw_digital_test', (string) DB::selectOne('SELECT DATABASE() AS db')->db);
    }

    public function test_settings_and_notifications_tables_exist(): void
    {
        $this->assertTrue(Schema::hasTable('settings'), 'Tabel settings harus tersedia.');

        // Phase 1A.3d membuat `audit_logs`; Phase 1A.3e membuat
        // `notifications` (keputusan U-06 disetujui) — assertion "belum
        // dibuat" diperbarui menjadi tersedia.
        $this->assertTrue(Schema::hasTable('audit_logs'), 'Tabel audit_logs harus tersedia mulai Phase 1A.3d.');
        $this->assertTrue(Schema::hasTable('notifications'), 'Tabel notifications harus tersedia mulai Phase 1A.3e.');
    }

    public function test_column_list_matches_schema_v15_exactly_and_in_order(): void
    {
        $expected = [
            'id',
            'setting_key',
            'setting_value',
            'value_type',
            'is_secret',
            'updated_by',
            'created_at',
            'updated_at',
        ];

        $this->assertSame($expected, $this->columnNames('settings'), 'Kolom tabel settings tidak sesuai baseline.');
    }

    /**
     * Metadata LENGKAP seluruh kolom tabel settings.
     *
     * Kebijakan timestamp (MIGRATION_STRATEGY §4): `created_at`/`updated_at`
     * memakai timestamps standar Laravel — TIMESTAMP nullable tanpa default DB —
     * sehingga Eloquent yang mengisi; bukan DEFAULT CURRENT_TIMESTAMP seperti
     * teks DDL v1.5. Perbedaan ini disengaja dan baseline SQL tidak diubah.
     *
     * Format entri: kolom => [column_type, nullable, default].
     */
    public function test_full_column_metadata_matches_specification(): void
    {
        $expected = [
            'id' => ['bigint unsigned', false, null],
            'setting_key' => ['varchar(120)', false, null],
            'setting_value' => ['text', true, null],
            'value_type' => ['varchar(20)', false, 'string'],
            'is_secret' => ['tinyint(1)', false, '0'],
            'updated_by' => ['bigint unsigned', true, null],
            'created_at' => ['timestamp', true, null],
            'updated_at' => ['timestamp', true, null],
        ];

        $actual = $this->columnsByTable('settings');

        $this->assertSame(array_keys($expected), array_keys($actual), 'Daftar/urutan kolom settings tidak sesuai baseline.');

        foreach ($expected as $column => [$columnType, $nullable, $default]) {
            $meta = $actual[$column];

            $this->assertSame($columnType, strtolower((string) $meta->column_type), "settings.{$column}: column_type harus {$columnType}.");
            $expectedDataType = preg_split('/[\s(]/', $columnType)[0];
            $this->assertSame($expectedDataType, strtolower((string) $meta->data_type), "settings.{$column}: data_type harus {$expectedDataType}.");
            $this->assertSame($nullable ? 'YES' : 'NO', (string) $meta->is_nullable, "settings.{$column}: nullability tidak sesuai.");

            $actualDefault = $meta->column_default === null ? null : trim((string) $meta->column_default, "'");
            $this->assertSame($default, $actualDefault, "settings.{$column}: default tidak sesuai.");

            $extra = strtolower((string) $meta->extra);
            if ($column === 'id') {
                $this->assertStringContainsString('auto_increment', $extra, 'settings.id harus AUTO_INCREMENT.');
            } else {
                $this->assertStringNotContainsString('auto_increment', $extra, "settings.{$column} tidak boleh AUTO_INCREMENT.");
            }
        }
    }

    public function test_timestamps_are_nullable_timestamp_without_database_default(): void
    {
        $columns = $this->columnsByTable('settings');

        foreach (['created_at', 'updated_at'] as $column) {
            $meta = $columns[$column];

            $this->assertSame('timestamp', strtolower((string) $meta->column_type), "settings.{$column} harus TIMESTAMP.");
            $this->assertSame('timestamp', strtolower((string) $meta->data_type), "settings.{$column} data_type harus timestamp.");
            $this->assertSame('YES', (string) $meta->is_nullable, "settings.{$column} harus nullable.");
            $this->assertNull($meta->column_default, "settings.{$column} tidak boleh punya default database (kebijakan MIGRATION_STRATEGY §4).");

            $extra = strtolower((string) $meta->extra);
            $this->assertStringNotContainsString('default_generated', $extra, "settings.{$column} tidak boleh memakai default DB.");
            $this->assertStringNotContainsString('on update', $extra, "settings.{$column} tidak boleh ON UPDATE CURRENT_TIMESTAMP.");
        }
    }

    public function test_primary_key_is_bigint_unsigned_auto_increment(): void
    {
        $column = $this->columnsByTable('settings')['id'];

        $this->assertSame('bigint unsigned', strtolower((string) $column->column_type), 'settings.id harus BIGINT UNSIGNED.');
        $this->assertSame('NO', (string) $column->is_nullable, 'settings.id harus NOT NULL.');
        $this->assertStringContainsString('auto_increment', strtolower((string) $column->extra), 'settings.id harus AUTO_INCREMENT.');

        $pk = $this->normalizeRows(DB::select(
            "SELECT column_name FROM information_schema.key_column_usage WHERE table_schema = DATABASE() AND table_name = ? AND constraint_name = 'PRIMARY'",
            ['settings']
        ));

        $this->assertCount(1, $pk, 'settings harus memiliki primary key tunggal.');
        $this->assertSame('id', (string) $pk[0]->column_name);
    }

    public function test_unique_constraint_uq_settings_key_is_correct(): void
    {
        $this->assertSame(
            ['uq_settings_key' => ['setting_key']],
            $this->indexesByTable('settings', unique: true),
            'Unique index tabel settings harus tepat uq_settings_key (setting_key).'
        );
    }

    public function test_updated_by_foreign_key_matches_schema_with_set_null(): void
    {
        $row = $this->findForeignKey('fk_settings_updated_by');

        $this->assertNotNull($row, 'Foreign key fk_settings_updated_by tidak ditemukan.');
        $this->assertSame('settings', (string) $row->table_name);
        $this->assertSame('updated_by', (string) $row->column_name);
        $this->assertSame('users', (string) $row->referenced_table_name);
        $this->assertSame('id', (string) $row->referenced_column_name);
        $this->assertSame('SET NULL', (string) $row->delete_rule, 'Aturan ON DELETE fk_settings_updated_by harus SET NULL.');
    }

    public function test_foreign_key_has_supporting_index_as_first_column(): void
    {
        $supportingIndexes = $this->normalizeRows(DB::select(
            'SELECT DISTINCT index_name FROM information_schema.statistics WHERE table_schema = DATABASE() AND table_name = ? AND column_name = ? AND seq_in_index = 1 AND index_name <> ?',
            ['settings', 'updated_by', 'PRIMARY']
        ));

        $this->assertNotEmpty($supportingIndexes, 'Index pendukung fk_settings_updated_by tidak ditemukan pada settings.updated_by (posisi pertama).');

        // Tidak ada index sekunder tambahan di luar index pendukung FK baseline.
        $secondary = $this->indexesByTable('settings', unique: false);
        $this->assertCount(1, $secondary, 'settings tidak boleh memiliki index sekunder tambahan di luar index pendukung FK.');
        $this->assertSame(['updated_by'], array_values($secondary)[0]);
    }

    public function test_table_has_no_check_constraints(): void
    {
        $rows = $this->normalizeRows(DB::select(
            'SELECT constraint_name FROM information_schema.table_constraints WHERE table_schema = DATABASE() AND table_name = ? AND constraint_type = ?',
            ['settings', 'CHECK']
        ));

        $this->assertSame([], $rows, 'Tabel settings tidak boleh memiliki CHECK constraint tambahan.');
    }

    public function test_table_uses_innodb_and_utf8mb4_unicode_ci(): void
    {
        $raw = DB::selectOne('SELECT engine, table_collation FROM information_schema.tables WHERE table_schema = DATABASE() AND table_name = ?', ['settings']);
        $row = $raw === null ? null : $this->normalizeRow($raw);

        $this->assertNotNull($row, 'Metadata tabel settings tidak ditemukan.');
        $this->assertSame('InnoDB', (string) $row->engine, 'settings harus InnoDB.');
        $this->assertSame('utf8mb4_unicode_ci', (string) $row->table_collation, 'settings harus utf8mb4_unicode_ci.');
    }
}
