<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\Support\InspectsMySqlSchema;
use Tests\TestCase;

/**
 * Phase 1A.3d — verifikasi STRUKTUR database tabel `audit_logs`: kolom &
 * metadata lengkap (tipe, nullability, default), primary key, tiga index
 * eksplisit baseline, tiga FK (ON DELETE SET NULL) beserta index pendukungnya,
 * tanpa CHECK/UNIQUE tambahan, tanpa FK pada `entity_id`, engine/collation,
 * serta `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP tanpa
 * ON UPDATE dan tanpa kolom `updated_at`.
 *
 * Berjalan di MySQL (rt_rw_digital_test) lewat RefreshDatabase + preflight
 * safety guard.
 */
class AuditLogsSchemaTest extends TestCase
{
    use InspectsMySqlSchema;
    use RefreshDatabase;

    public function test_audit_logs_tests_run_against_mysql_test_database(): void
    {
        $this->assertSame('mysql', DB::connection()->getDriverName());
        $this->assertSame('rt_rw_digital_test', DB::connection()->getDatabaseName());
        $this->assertSame('rt_rw_digital_test', (string) DB::selectOne('SELECT DATABASE() AS db')->db);
    }

    public function test_audit_logs_and_notifications_tables_exist(): void
    {
        $this->assertTrue(Schema::hasTable('audit_logs'), 'Tabel audit_logs harus tersedia.');

        // Phase 1A.3e sudah membuat `notifications` (keputusan U-06 disetujui);
        // assertion "belum dibuat" diperbarui menjadi tersedia.
        $this->assertTrue(Schema::hasTable('notifications'), 'Tabel notifications harus tersedia mulai Phase 1A.3e.');
    }

    public function test_column_list_matches_schema_v15_exactly_and_in_order(): void
    {
        $expected = [
            'id',
            'rw_id',
            'rt_id',
            'user_id',
            'action',
            'entity_type',
            'entity_id',
            'before_data',
            'after_data',
            'ip_address',
            'user_agent',
            'request_id',
            'created_at',
        ];

        $this->assertSame($expected, $this->columnNames('audit_logs'), 'Kolom tabel audit_logs tidak sesuai baseline.');
    }

    /**
     * Metadata LENGKAP seluruh kolom tabel audit_logs.
     *
     * Format entri: kolom => [column_type, nullable, default].
     */
    public function test_full_column_metadata_matches_specification(): void
    {
        $expected = [
            'id' => ['bigint unsigned', false, null],
            'rw_id' => ['bigint unsigned', true, null],
            'rt_id' => ['bigint unsigned', true, null],
            'user_id' => ['bigint unsigned', true, null],
            'action' => ['varchar(80)', false, null],
            'entity_type' => ['varchar(100)', false, null],
            'entity_id' => ['bigint unsigned', true, null],
            'before_data' => ['json', true, null],
            'after_data' => ['json', true, null],
            'ip_address' => ['varbinary(16)', true, null],
            'user_agent' => ['varchar(500)', true, null],
            'request_id' => ['varchar(100)', true, null],
            'created_at' => ['timestamp', false, 'CURRENT_TIMESTAMP'],
        ];

        $actual = $this->columnsByTable('audit_logs');

        $this->assertSame(array_keys($expected), array_keys($actual), 'Daftar/urutan kolom audit_logs tidak sesuai baseline.');

        foreach ($expected as $column => [$columnType, $nullable, $default]) {
            $meta = $actual[$column];

            $this->assertSame($columnType, strtolower((string) $meta->column_type), "audit_logs.{$column}: column_type harus {$columnType}.");
            $expectedDataType = preg_split('/[\s(]/', $columnType)[0];
            $this->assertSame($expectedDataType, strtolower((string) $meta->data_type), "audit_logs.{$column}: data_type harus {$expectedDataType}.");
            $this->assertSame($nullable ? 'YES' : 'NO', (string) $meta->is_nullable, "audit_logs.{$column}: nullability tidak sesuai.");

            $actualDefault = $meta->column_default === null ? null : trim((string) $meta->column_default, "'");
            $this->assertSame($default, $actualDefault, "audit_logs.{$column}: default tidak sesuai.");

            $extra = strtolower((string) $meta->extra);
            if ($column === 'id') {
                $this->assertStringContainsString('auto_increment', $extra, 'audit_logs.id harus AUTO_INCREMENT.');
            } else {
                $this->assertStringNotContainsString('auto_increment', $extra, "audit_logs.{$column} tidak boleh AUTO_INCREMENT.");
            }
        }
    }

    public function test_ip_address_is_varbinary_16_not_binary_blob_varchar_or_text(): void
    {
        $meta = $this->columnsByTable('audit_logs')['ip_address'];
        $columnType = strtolower((string) $meta->column_type);

        $this->assertSame('varbinary(16)', $columnType, 'audit_logs.ip_address harus VARBINARY(16).');
        $this->assertSame('varbinary', strtolower((string) $meta->data_type), 'audit_logs.ip_address data_type harus varbinary.');
        $this->assertSame('YES', (string) $meta->is_nullable, 'audit_logs.ip_address harus nullable.');

        $this->assertNotSame('binary(16)', $columnType, 'ip_address bukan BINARY(16).');
        $this->assertNotSame('blob', $columnType, 'ip_address bukan BLOB.');
        $this->assertStringNotContainsString('varchar', $columnType, 'ip_address bukan VARCHAR.');
        $this->assertStringNotContainsString('text', $columnType, 'ip_address bukan TEXT.');
    }

    public function test_created_at_is_timestamp_not_null_default_current_timestamp_without_on_update(): void
    {
        $meta = $this->columnsByTable('audit_logs')['created_at'];

        $this->assertSame('timestamp', strtolower((string) $meta->column_type), 'audit_logs.created_at harus TIMESTAMP.');
        $this->assertSame('timestamp', strtolower((string) $meta->data_type), 'audit_logs.created_at data_type harus timestamp.');
        $this->assertSame('NO', (string) $meta->is_nullable, 'audit_logs.created_at harus NOT NULL.');
        $this->assertSame('CURRENT_TIMESTAMP', trim((string) $meta->column_default, "'"), 'audit_logs.created_at default harus CURRENT_TIMESTAMP.');

        $extra = strtolower((string) $meta->extra);
        $this->assertStringContainsString('default_generated', $extra, 'audit_logs.created_at harus DEFAULT_GENERATED.');
        $this->assertStringNotContainsString('on update', $extra, 'audit_logs.created_at tidak boleh ON UPDATE CURRENT_TIMESTAMP.');

        // Tidak ada kolom updated_at (baseline audit_logs tidak memilikinya).
        $this->assertFalse(Schema::hasColumn('audit_logs', 'updated_at'), 'audit_logs tidak boleh memiliki updated_at.');
    }

    public function test_primary_key_is_bigint_unsigned_auto_increment(): void
    {
        $column = $this->columnsByTable('audit_logs')['id'];

        $this->assertSame('bigint unsigned', strtolower((string) $column->column_type), 'audit_logs.id harus BIGINT UNSIGNED.');
        $this->assertSame('NO', (string) $column->is_nullable, 'audit_logs.id harus NOT NULL.');
        $this->assertStringContainsString('auto_increment', strtolower((string) $column->extra), 'audit_logs.id harus AUTO_INCREMENT.');

        $pk = $this->normalizeRows(DB::select(
            "SELECT column_name FROM information_schema.key_column_usage WHERE table_schema = DATABASE() AND table_name = ? AND constraint_name = 'PRIMARY'",
            ['audit_logs']
        ));

        $this->assertCount(1, $pk, 'audit_logs harus memiliki primary key tunggal.');
        $this->assertSame('id', (string) $pk[0]->column_name);
    }

    public function test_secondary_indexes_match_schema(): void
    {
        $expected = [
            'idx_audit_user_time' => ['user_id', 'created_at'],
            'idx_audit_entity' => ['entity_type', 'entity_id', 'created_at'],
            'idx_audit_scope_time' => ['rw_id', 'rt_id', 'created_at'],
        ];

        $actual = $this->indexesByTable('audit_logs', unique: false);

        foreach ($expected as $name => $columns) {
            $this->assertArrayHasKey($name, $actual, "Index {$name} tidak ditemukan di tabel audit_logs.");
            $this->assertSame($columns, $actual[$name], "Kolom index {$name} tidak sesuai baseline.");
        }
    }

    public function test_no_unique_constraints_exist(): void
    {
        $this->assertSame([], $this->indexesByTable('audit_logs', unique: true), 'audit_logs tidak boleh memiliki UNIQUE index tambahan.');
    }

    public function test_foreign_keys_match_schema_with_set_null(): void
    {
        $expected = [
            'fk_audit_rw' => ['rw_id', 'rws', 'id', 'SET NULL'],
            'fk_audit_rt' => ['rt_id', 'rts', 'id', 'SET NULL'],
            'fk_audit_user' => ['user_id', 'users', 'id', 'SET NULL'],
        ];

        foreach ($expected as $name => [$column, $refTable, $refColumn, $deleteRule]) {
            $row = $this->findForeignKey($name);

            $this->assertNotNull($row, "Foreign key {$name} tidak ditemukan.");
            $this->assertSame('audit_logs', (string) $row->table_name, $name);
            $this->assertSame($column, (string) $row->column_name, $name);
            $this->assertSame($refTable, (string) $row->referenced_table_name, $name);
            $this->assertSame($refColumn, (string) $row->referenced_column_name, $name);
            $this->assertSame($deleteRule, (string) $row->delete_rule, "Aturan ON DELETE {$name} harus {$deleteRule}.");
        }
    }

    public function test_foreign_key_columns_have_supporting_indexes_by_first_column(): void
    {
        // Index pendukung dicek berdasarkan posisi kolom pertama (seq_in_index = 1),
        // TANPA mengasumsikan nama index otomatis buatan MySQL.
        foreach (['rw_id', 'rt_id', 'user_id'] as $column) {
            $supportingIndexes = $this->normalizeRows(DB::select(
                'SELECT DISTINCT index_name FROM information_schema.statistics WHERE table_schema = DATABASE() AND table_name = ? AND column_name = ? AND seq_in_index = 1 AND index_name <> ?',
                ['audit_logs', $column, 'PRIMARY']
            ));

            $this->assertNotEmpty($supportingIndexes, "Index pendukung tidak ditemukan pada kolom audit_logs.{$column} (posisi pertama).");
        }
    }

    public function test_no_check_constraints_and_no_foreign_key_on_entity_id(): void
    {
        // Tidak ada CHECK constraint tambahan.
        $checks = $this->normalizeRows(DB::select(
            'SELECT constraint_name FROM information_schema.table_constraints WHERE table_schema = DATABASE() AND table_name = ? AND constraint_type = ?',
            ['audit_logs', 'CHECK']
        ));
        $this->assertSame([], $checks, 'audit_logs tidak boleh memiliki CHECK constraint tambahan.');

        // Hanya tiga FK baseline; tidak ada FK pada entity_id.
        $fks = $this->normalizeRows(DB::select(
            'SELECT DISTINCT constraint_name, column_name FROM information_schema.key_column_usage WHERE table_schema = DATABASE() AND table_name = ? AND referenced_table_name IS NOT NULL',
            ['audit_logs']
        ));

        $fkColumns = array_map(static fn (object $row): string => (string) $row->column_name, $fks);

        $this->assertEqualsCanonicalizing(['rw_id', 'rt_id', 'user_id'], $fkColumns, 'audit_logs harus tepat memiliki FK pada rw_id, rt_id, user_id.');
        $this->assertNotContains('entity_id', $fkColumns, 'Tidak boleh ada FK pada audit_logs.entity_id.');
    }

    public function test_table_uses_innodb_and_utf8mb4_unicode_ci(): void
    {
        $raw = DB::selectOne('SELECT engine, table_collation FROM information_schema.tables WHERE table_schema = DATABASE() AND table_name = ?', ['audit_logs']);
        $row = $raw === null ? null : $this->normalizeRow($raw);

        $this->assertNotNull($row, 'Metadata tabel audit_logs tidak ditemukan.');
        $this->assertSame('InnoDB', (string) $row->engine, 'audit_logs harus InnoDB.');
        $this->assertSame('utf8mb4_unicode_ci', (string) $row->table_collation, 'audit_logs harus utf8mb4_unicode_ci.');
    }
}
