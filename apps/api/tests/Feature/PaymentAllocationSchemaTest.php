<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\Support\InspectsMySqlSchema;
use Tests\TestCase;

/**
 * Phase 1A.5c - verifikasi STRUKTUR database tabel `payment_allocations`
 * sesuai schema_mysql_v1.5.sql: kolom & metadata lengkap (tipe, unsigned,
 * nullability, default, AUTO_INCREMENT), primary key, unique/index baseline,
 * FK beserta ON DELETE rule, ketiadaan CHECK, engine/collation, dan
 * ketiadaan created_at/updated_at (baseline tidak memilikinya).
 *
 * Berjalan di MySQL (rt_rw_digital_test) lewat RefreshDatabase + preflight
 * safety guard.
 */
class PaymentAllocationSchemaTest extends TestCase
{
    use InspectsMySqlSchema;
    use RefreshDatabase;

    public function test_payment_allocation_tests_run_against_mysql_test_database(): void
    {
        $this->assertSame('mysql', DB::connection()->getDriverName());
        $this->assertSame('rt_rw_digital_test', DB::connection()->getDatabaseName());
        $this->assertSame('rt_rw_digital_test', (string) DB::selectOne('SELECT DATABASE() AS db')->db);
    }

    public function test_payment_allocations_table_exists_with_group_six_tables(): void
    {
        $this->assertTrue(Schema::hasTable('payment_allocations'), 'Tabel payment_allocations harus tersedia mulai Phase 1A.5c.');

        foreach (['dues', 'payments', 'payment_logs', 'household_credit_ledger', 'credit_allocations'] as $table) {
            $this->assertTrue(Schema::hasTable($table), "Tabel {$table} harus tersedia setelah Phase 1A.5d.");
        }
    }

    public function test_column_list_matches_schema_v15_exactly_and_in_order(): void
    {
        $expected = [
            'id',
            'payment_id',
            'due_id',
            'amount',
            'allocation_order',
            'allocated_at',
            'reversed_at',
            'reversal_reason',
            'created_by',
        ];

        $this->assertSame($expected, $this->columnNames('payment_allocations'), 'Kolom tabel payment_allocations tidak sesuai baseline.');
        $this->assertNotContains('created_at', $expected, 'Baseline payment_allocations tidak memiliki created_at.');
        $this->assertNotContains('updated_at', $expected, 'Baseline payment_allocations tidak memiliki updated_at.');
    }

    /**
     * Metadata LENGKAP seluruh kolom tabel payment_allocations (9 kolom).
     *
     * Format entri: kolom => [column_type, nullable, default].
     */
    public function test_full_column_metadata_matches_specification(): void
    {
        $expected = [
            'id' => ['bigint unsigned', false, null],
            'payment_id' => ['bigint unsigned', false, null],
            'due_id' => ['bigint unsigned', false, null],
            'amount' => ['bigint unsigned', false, null],
            'allocation_order' => ['smallint unsigned', false, null],
            // Baseline v1.5: DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP.
            'allocated_at' => ['datetime', false, 'CURRENT_TIMESTAMP'],
            'reversed_at' => ['datetime', true, null],
            'reversal_reason' => ['text', true, null],
            'created_by' => ['bigint unsigned', true, null],
        ];

        $actual = $this->columnsByTable('payment_allocations');

        $this->assertSame(array_keys($expected), array_keys($actual), 'Daftar/urutan kolom payment_allocations tidak sesuai baseline.');

        foreach ($expected as $column => [$columnType, $nullable, $default]) {
            $meta = $actual[$column];

            $this->assertSame($columnType, strtolower((string) $meta->column_type), "payment_allocations.{$column}: column_type harus {$columnType}.");
            $expectedDataType = preg_split('/[\s(]/', $columnType)[0];
            $this->assertSame($expectedDataType, strtolower((string) $meta->data_type), "payment_allocations.{$column}: data_type harus {$expectedDataType}.");
            $this->assertSame($nullable ? 'YES' : 'NO', (string) $meta->is_nullable, "payment_allocations.{$column}: nullability tidak sesuai.");

            $actualDefault = $meta->column_default === null ? null : trim((string) $meta->column_default, "'");
            $this->assertSame($default, $actualDefault, "payment_allocations.{$column}: default tidak sesuai.");

            $extra = strtolower((string) $meta->extra);
            if ($column === 'id') {
                $this->assertStringContainsString('auto_increment', $extra, 'payment_allocations.id harus AUTO_INCREMENT.');
            } else {
                $this->assertStringNotContainsString('auto_increment', $extra, "payment_allocations.{$column} tidak boleh AUTO_INCREMENT.");
            }
        }
    }

    public function test_primary_key_is_single_bigint_unsigned_auto_increment_id(): void
    {
        $column = $this->columnsByTable('payment_allocations')['id'];

        $this->assertSame('bigint unsigned', strtolower((string) $column->column_type), 'payment_allocations.id harus BIGINT UNSIGNED.');
        $this->assertSame('NO', (string) $column->is_nullable, 'payment_allocations.id harus NOT NULL.');
        $this->assertStringContainsString('auto_increment', strtolower((string) $column->extra), 'payment_allocations.id harus AUTO_INCREMENT.');

        $pk = $this->normalizeRows(DB::select(
            "SELECT column_name FROM information_schema.key_column_usage WHERE table_schema = DATABASE() AND table_name = ? AND constraint_name = 'PRIMARY'",
            ['payment_allocations']
        ));

        $this->assertCount(1, $pk, 'payment_allocations harus memiliki primary key tunggal.');
        $this->assertSame('id', (string) $pk[0]->column_name);
    }

    public function test_unique_indexes_match_schema_baseline(): void
    {
        $expected = [
            'uq_payment_allocation_order' => ['payment_id', 'allocation_order'],
            'uq_payment_due_allocation' => ['payment_id', 'due_id'],
        ];

        $this->assertSame($expected, $this->indexesByTable('payment_allocations', true), 'Unique index payment_allocations tidak sesuai baseline.');
    }

    public function test_secondary_indexes_match_schema_baseline(): void
    {
        $actual = $this->indexesByTable('payment_allocations', false);

        $this->assertArrayHasKey('idx_payment_allocations_due', $actual, 'Index idx_payment_allocations_due tidak ditemukan.');
        $this->assertSame(['due_id', 'reversed_at'], $actual['idx_payment_allocations_due'], 'Kolom index idx_payment_allocations_due tidak sesuai baseline.');

        // Index non-unique lain harus index pendukung FK (mis. index otomatis
        // MySQL untuk fk_payment_allocations_creator).
        $fkColumns = ['payment_id', 'due_id', 'created_by'];

        foreach ($actual as $name => $columns) {
            if ($name === 'idx_payment_allocations_due') {
                continue;
            }

            $this->assertContains(
                $columns[0],
                $fkColumns,
                "Index {$name} harus index pendukung FK (kolom pertama harus salah satu kolom FK)."
            );
        }
    }

    public function test_foreign_keys_match_schema_with_expected_delete_rules(): void
    {
        $expected = [
            'fk_payment_allocations_payment' => ['payment_id', 'payments', 'id', 'RESTRICT'],
            'fk_payment_allocations_due' => ['due_id', 'dues', 'id', 'RESTRICT'],
            'fk_payment_allocations_creator' => ['created_by', 'users', 'id', 'SET NULL'],
        ];

        foreach ($expected as $name => [$column, $refTable, $refColumn, $deleteRule]) {
            $row = $this->findForeignKey($name);

            $this->assertNotNull($row, "Foreign key {$name} tidak ditemukan.");
            $this->assertSame('payment_allocations', (string) $row->table_name, $name);
            $this->assertSame($column, (string) $row->column_name, $name);
            $this->assertSame($refTable, (string) $row->referenced_table_name, $name);
            $this->assertSame($refColumn, (string) $row->referenced_column_name, $name);
            $this->assertSame($deleteRule, (string) $row->delete_rule, "Aturan ON DELETE {$name} harus {$deleteRule}.");
        }

        $fks = $this->normalizeRows(DB::select(
            'SELECT DISTINCT constraint_name FROM information_schema.key_column_usage WHERE table_schema = DATABASE() AND table_name = ? AND referenced_table_name IS NOT NULL',
            ['payment_allocations']
        ));
        $fkNames = array_map(static fn (object $row): string => (string) $row->constraint_name, $fks);

        $this->assertEqualsCanonicalizing(array_keys($expected), $fkNames, 'payment_allocations harus tepat memiliki tiga FK baseline (tanpa FK tambahan).');
    }

    public function test_no_check_constraint_on_payment_allocations(): void
    {
        $rows = $this->normalizeRows(DB::select(
            'SELECT tc.constraint_name FROM information_schema.table_constraints tc WHERE tc.table_schema = DATABASE() AND tc.constraint_type = ? AND tc.table_name = ?',
            ['CHECK', 'payment_allocations']
        ));

        $this->assertCount(0, $rows, 'payment_allocations tidak memiliki CHECK constraint di baseline v1.5.');
    }

    public function test_timestamp_columns_payment_allocations(): void
    {
        $columns = $this->columnsByTable('payment_allocations');

        $this->assertArrayNotHasKey('created_at', $columns, 'payment_allocations tidak memiliki created_at di baseline.');
        $this->assertArrayNotHasKey('updated_at', $columns, 'payment_allocations tidak memiliki updated_at di baseline.');

        $allocatedAt = $columns['allocated_at'];
        $this->assertSame('datetime', strtolower((string) $allocatedAt->column_type), 'payment_allocations.allocated_at harus DATETIME.');
        $this->assertSame('NO', (string) $allocatedAt->is_nullable, 'payment_allocations.allocated_at harus NOT NULL.');
        $this->assertSame('CURRENT_TIMESTAMP', $allocatedAt->column_default, 'payment_allocations.allocated_at harus default CURRENT_TIMESTAMP.');
    }

    public function test_table_uses_innodb_and_utf8mb4_unicode_ci(): void
    {
        $raw = DB::selectOne('SELECT engine, table_collation FROM information_schema.tables WHERE table_schema = DATABASE() AND table_name = ?', ['payment_allocations']);
        $row = $raw === null ? null : $this->normalizeRow($raw);

        $this->assertNotNull($row, 'Metadata tabel payment_allocations tidak ditemukan.');
        $this->assertSame('InnoDB', (string) $row->engine, 'payment_allocations harus InnoDB.');
        $this->assertSame('utf8mb4_unicode_ci', (string) $row->table_collation, 'payment_allocations harus utf8mb4_unicode_ci.');
    }
}
