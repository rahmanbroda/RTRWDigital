<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\Support\InspectsMySqlSchema;
use Tests\TestCase;

/**
 * Phase 1D - WRG-04: verifikasi struktur tabel impor `data_import_batches` dan
 * `data_import_rows` terhadap schema_mysql_v1.5.sql.
 */
class DataImportSchemaTest extends TestCase
{
    use InspectsMySqlSchema;
    use RefreshDatabase;

    private const TABLES = [
        'data_import_batches',
        'data_import_rows',
    ];

    public function test_import_tables_and_columns_match_schema_v15(): void
    {
        foreach (self::TABLES as $table) {
            $this->assertTrue(Schema::hasTable($table), "Tabel {$table} harus tersedia.");
        }

        $expected = [
            'data_import_batches' => [
                'id', 'rw_id', 'rt_id', 'import_type', 'source_filename',
                'total_rows', 'valid_rows', 'invalid_rows', 'imported_rows',
                'status', 'created_by', 'created_at', 'completed_at',
            ],
            'data_import_rows' => [
                'id', 'batch_id', 'row_number', 'row_payload', 'validation_status',
                'validation_errors', 'imported_entity_type', 'imported_entity_id', 'imported_at',
            ],
        ];

        foreach ($expected as $table => $columns) {
            $this->assertSame($columns, $this->columnNames($table), "Kolom tabel {$table} tidak sesuai schema v1.5.");
        }
    }

    public function test_indexes_foreign_keys_and_check_constraints_match_schema_v15(): void
    {
        $unique = $this->indexesByTable('data_import_rows', true);
        $this->assertSame(['uq_import_batch_row' => ['batch_id', 'row_number']], $unique);

        $this->assertArrayHasKey('idx_import_batches_scope', $this->indexesByTable('data_import_batches', false));
        $this->assertSame(
            ['rw_id', 'rt_id', 'status', 'created_at'],
            $this->indexesByTable('data_import_batches', false)['idx_import_batches_scope'],
        );

        $secondary = $this->indexesByTable('data_import_rows', false);
        $this->assertArrayHasKey('idx_import_rows_status', $secondary);
        $this->assertSame(['batch_id', 'validation_status'], $secondary['idx_import_rows_status']);

        $foreignKeys = [
            'fk_import_batches_rw' => ['data_import_batches', 'rw_id', 'rws', 'id', 'RESTRICT'],
            'fk_import_batches_rt' => ['data_import_batches', 'rt_id', 'rts', 'id', 'RESTRICT'],
            'fk_import_batches_creator' => ['data_import_batches', 'created_by', 'users', 'id', 'RESTRICT'],
            'fk_import_rows_batch' => ['data_import_rows', 'batch_id', 'data_import_batches', 'id', 'RESTRICT'],
        ];

        foreach ($foreignKeys as $name => [$table, $column, $refTable, $refColumn, $deleteRule]) {
            $row = $this->findForeignKey($name);
            $this->assertNotNull($row, "Foreign key {$name} tidak ditemukan.");
            $this->assertSame($table, (string) $row->table_name, $name);
            $this->assertSame($column, (string) $row->column_name, $name);
            $this->assertSame($refTable, (string) $row->referenced_table_name, $name);
            $this->assertSame($refColumn, (string) $row->referenced_column_name, $name);
            $this->assertSame($deleteRule, (string) $row->delete_rule, $name);
        }

        foreach ([
            'chk_import_batch_status' => ['data_import_batches', 'status'],
            'chk_import_row_status' => ['data_import_rows', 'validation_status'],
        ] as $name => [$table, $column]) {
            $raw = DB::selectOne(
                'SELECT tc.table_name, cc.check_clause
                   FROM information_schema.table_constraints tc
                   JOIN information_schema.check_constraints cc
                     ON cc.constraint_schema = tc.constraint_schema AND cc.constraint_name = tc.constraint_name
                  WHERE tc.table_schema = DATABASE() AND tc.constraint_type = ? AND tc.constraint_name = ?',
                ['CHECK', $name]
            );
            $row = $raw === null ? null : $this->normalizeRow($raw);
            $this->assertNotNull($row, "CHECK constraint {$name} tidak ditemukan.");
            $this->assertSame($table, (string) $row->table_name, $name);
            $this->assertStringContainsString($column, strtolower((string) $row->check_clause), $name);
        }
    }

    public function test_defaults_storage_engine_and_check_enforcement(): void
    {
        $batches = $this->columnsByTable('data_import_batches');
        $this->assertSame('0', trim((string) $batches['total_rows']->column_default, "'"));
        $this->assertSame('0', trim((string) $batches['valid_rows']->column_default, "'"));
        $this->assertSame('0', trim((string) $batches['invalid_rows']->column_default, "'"));
        $this->assertSame('0', trim((string) $batches['imported_rows']->column_default, "'"));
        $this->assertSame('uploaded', trim((string) $batches['status']->column_default, "'"));

        $rows = $this->columnsByTable('data_import_rows');
        $this->assertSame('pending', trim((string) $rows['validation_status']->column_default, "'"));

        foreach (self::TABLES as $table) {
            $row = $this->normalizeRow(DB::selectOne(
                'SELECT engine, table_collation FROM information_schema.tables WHERE table_schema = DATABASE() AND table_name = ?',
                [$table]
            ));
            $this->assertSame('InnoDB', (string) $row->engine);
            $this->assertSame('utf8mb4_unicode_ci', (string) $row->table_collation);
        }
    }

    private function normalizeRow(object $row): object
    {
        $normalized = new \stdClass;
        foreach (array_change_key_case((array) $row, CASE_LOWER) as $key => $value) {
            $normalized->{$key} = $value;
        }

        return $normalized;
    }
}
