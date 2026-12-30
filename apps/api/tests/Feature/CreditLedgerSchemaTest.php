<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\Support\InspectsMySqlSchema;
use Tests\TestCase;

/**
 * Phase 1A.5d - verifikasi STRUKTUR database tabel `household_credit_ledger`
 * dan `credit_allocations` sesuai schema_mysql_v1.5.sql: kolom & metadata
 * lengkap, primary key, unique/index baseline, FK & ON DELETE rule,
 * CHECK constraint, engine/collation, serta kebijakan timestamp (hanya
 * `created_at` TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP, tanpa `updated_at`).
 *
 * Berjalan di MySQL (rt_rw_digital_test) lewat RefreshDatabase + preflight
 * safety guard.
 */
class CreditLedgerSchemaTest extends TestCase
{
    use InspectsMySqlSchema;
    use RefreshDatabase;

    public function test_credit_ledger_tests_run_against_mysql_test_database(): void
    {
        $this->assertSame('mysql', DB::connection()->getDriverName());
        $this->assertSame('rt_rw_digital_test', DB::connection()->getDatabaseName());
        $this->assertSame('rt_rw_digital_test', (string) DB::selectOne('SELECT DATABASE() AS db')->db);
    }

    public function test_credit_tables_exist_and_complete_group_six(): void
    {
        $this->assertTrue(Schema::hasTable('household_credit_ledger'), 'Tabel household_credit_ledger harus tersedia mulai Phase 1A.5d.');
        $this->assertTrue(Schema::hasTable('credit_allocations'), 'Tabel credit_allocations harus tersedia mulai Phase 1A.5d.');

        foreach (['dues', 'payments', 'payment_logs', 'payment_allocations'] as $table) {
            $this->assertTrue(Schema::hasTable($table), "Tabel {$table} harus tetap tersedia.");
        }
    }

    public function test_column_list_household_credit_ledger_matches_schema_v15(): void
    {
        $expected = [
            'id',
            'household_id',
            'payment_id',
            'cash_account_id',
            'cash_entry_id',
            'entry_type',
            'amount',
            'entry_date',
            'reference_type',
            'reference_id',
            'description',
            'created_by',
            'created_at',
        ];

        $this->assertSame($expected, $this->columnNames('household_credit_ledger'), 'Kolom tabel household_credit_ledger tidak sesuai baseline.');
    }

    public function test_column_list_credit_allocations_matches_schema_v15(): void
    {
        $expected = [
            'id',
            'credit_ledger_id',
            'due_id',
            'amount',
            'created_at',
        ];

        $this->assertSame($expected, $this->columnNames('credit_allocations'), 'Kolom tabel credit_allocations tidak sesuai baseline.');
    }

    public function test_full_column_metadata_household_credit_ledger_matches_specification(): void
    {
        $expected = [
            'id' => ['bigint unsigned', false, null],
            'household_id' => ['bigint unsigned', false, null],
            'payment_id' => ['bigint unsigned', true, null],
            'cash_account_id' => ['bigint unsigned', true, null],
            'cash_entry_id' => ['bigint unsigned', true, null],
            'entry_type' => ['varchar(20)', false, null],
            'amount' => ['bigint unsigned', false, null],
            'entry_date' => ['date', false, null],
            'reference_type' => ['varchar(40)', true, null],
            'reference_id' => ['bigint unsigned', true, null],
            'description' => ['text', true, null],
            'created_by' => ['bigint unsigned', true, null],
            // Baseline: TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP, tanpa updated_at.
            'created_at' => ['timestamp', true, 'CURRENT_TIMESTAMP'],
        ];

        $this->assertFullColumnMetadata('household_credit_ledger', $expected);
    }

    public function test_full_column_metadata_credit_allocations_matches_specification(): void
    {
        $expected = [
            'id' => ['bigint unsigned', false, null],
            'credit_ledger_id' => ['bigint unsigned', false, null],
            'due_id' => ['bigint unsigned', false, null],
            'amount' => ['bigint unsigned', false, null],
            'created_at' => ['timestamp', true, 'CURRENT_TIMESTAMP'],
        ];

        $this->assertFullColumnMetadata('credit_allocations', $expected);
    }

    /**
     * @param  array<string, array{0: string, 1: bool, 2: ?string}>  $expected
     */
    private function assertFullColumnMetadata(string $table, array $expected): void
    {
        $actual = $this->columnsByTable($table);

        $this->assertSame(array_keys($expected), array_keys($actual), "Daftar/urutan kolom {$table} tidak sesuai baseline.");

        foreach ($expected as $column => [$columnType, $nullable, $default]) {
            $meta = $actual[$column];

            $this->assertSame($columnType, strtolower((string) $meta->column_type), "{$table}.{$column}: column_type harus {$columnType}.");
            $expectedDataType = preg_split('/[\s(]/', $columnType)[0];
            $this->assertSame($expectedDataType, strtolower((string) $meta->data_type), "{$table}.{$column}: data_type harus {$expectedDataType}.");
            $this->assertSame($nullable ? 'YES' : 'NO', (string) $meta->is_nullable, "{$table}.{$column}: nullability tidak sesuai.");

            $actualDefault = $meta->column_default === null ? null : trim((string) $meta->column_default, "'");
            $this->assertSame($default, $actualDefault, "{$table}.{$column}: default tidak sesuai.");

            $extra = strtolower((string) $meta->extra);
            if ($column === 'id') {
                $this->assertStringContainsString('auto_increment', $extra, "{$table}.id harus AUTO_INCREMENT.");
            } else {
                $this->assertStringNotContainsString('auto_increment', $extra, "{$table}.{$column} tidak boleh AUTO_INCREMENT.");
            }
        }
    }

    public function test_primary_keys_are_single_bigint_unsigned_auto_increment_id(): void
    {
        foreach (['household_credit_ledger', 'credit_allocations'] as $table) {
            $column = $this->columnsByTable($table)['id'];

            $this->assertSame('bigint unsigned', strtolower((string) $column->column_type), "{$table}.id harus BIGINT UNSIGNED.");
            $this->assertSame('NO', (string) $column->is_nullable, "{$table}.id harus NOT NULL.");
            $this->assertStringContainsString('auto_increment', strtolower((string) $column->extra), "{$table}.id harus AUTO_INCREMENT.");

            $pk = $this->normalizeRows(DB::select(
                "SELECT column_name FROM information_schema.key_column_usage WHERE table_schema = DATABASE() AND table_name = ? AND constraint_name = 'PRIMARY'",
                [$table]
            ));

            $this->assertCount(1, $pk, "{$table} harus memiliki primary key tunggal.");
            $this->assertSame('id', (string) $pk[0]->column_name, "{$table} primary key harus id.");
        }
    }

    public function test_unique_indexes_household_credit_ledger_match_baseline(): void
    {
        $this->assertSame(
            ['uq_credit_cash_entry' => ['cash_entry_id']],
            $this->indexesByTable('household_credit_ledger', true),
            'Unique index household_credit_ledger tidak sesuai baseline.'
        );
    }

    public function test_unique_indexes_credit_allocations_match_baseline(): void
    {
        $this->assertSame(
            ['uq_credit_allocation_ledger_due' => ['credit_ledger_id', 'due_id']],
            $this->indexesByTable('credit_allocations', true),
            'Unique index credit_allocations tidak sesuai baseline.'
        );
    }

    public function test_secondary_indexes_match_schema_baseline(): void
    {
        $ledger = $this->indexesByTable('household_credit_ledger', false);

        $this->assertArrayHasKey('idx_credit_household_date', $ledger, 'Index idx_credit_household_date tidak ditemukan.');
        $this->assertSame(['household_id', 'entry_date'], $ledger['idx_credit_household_date'], 'Kolom idx_credit_household_date tidak sesuai baseline.');

        $this->assertArrayHasKey('idx_credit_payment', $ledger, 'Index idx_credit_payment tidak ditemukan.');
        $this->assertSame(['payment_id'], $ledger['idx_credit_payment'], 'Kolom idx_credit_payment tidak sesuai baseline.');

        $ledgerFkColumns = ['household_id', 'payment_id', 'cash_account_id', 'cash_entry_id', 'created_by'];
        foreach ($ledger as $name => $columns) {
            if (in_array($name, ['idx_credit_household_date', 'idx_credit_payment'], true)) {
                continue;
            }

            $this->assertContains($columns[0], $ledgerFkColumns, "Index {$name} harus index pendukung FK (kolom pertama harus salah satu kolom FK).");
        }

        $allocations = $this->indexesByTable('credit_allocations', false);

        $this->assertArrayHasKey('idx_credit_allocations_due', $allocations, 'Index idx_credit_allocations_due tidak ditemukan.');
        $this->assertSame(['due_id'], $allocations['idx_credit_allocations_due'], 'Kolom idx_credit_allocations_due tidak sesuai baseline.');

        $allocationFkColumns = ['credit_ledger_id', 'due_id'];
        foreach ($allocations as $name => $columns) {
            if ($name === 'idx_credit_allocations_due') {
                continue;
            }

            $this->assertContains($columns[0], $allocationFkColumns, "Index {$name} harus index pendukung FK (kolom pertama harus salah satu kolom FK).");
        }
    }

    public function test_foreign_keys_household_credit_ledger_match_baseline(): void
    {
        $expected = [
            'fk_credit_household' => ['household_id', 'households', 'id', 'RESTRICT'],
            'fk_credit_payment' => ['payment_id', 'payments', 'id', 'RESTRICT'],
            'fk_credit_cash_account' => ['cash_account_id', 'cash_accounts', 'id', 'RESTRICT'],
            'fk_credit_cash_entry' => ['cash_entry_id', 'cash_entries', 'id', 'RESTRICT'],
            'fk_credit_creator' => ['created_by', 'users', 'id', 'SET NULL'],
        ];

        $this->assertForeignKeys('household_credit_ledger', $expected);
    }

    public function test_foreign_keys_credit_allocations_match_baseline(): void
    {
        $expected = [
            'fk_credit_allocations_ledger' => ['credit_ledger_id', 'household_credit_ledger', 'id', 'RESTRICT'],
            'fk_credit_allocations_due' => ['due_id', 'dues', 'id', 'RESTRICT'],
        ];

        $this->assertForeignKeys('credit_allocations', $expected);
    }

    /**
     * @param  array<string, array{0: string, 1: string, 2: string, 3: string}>  $expected
     */
    private function assertForeignKeys(string $table, array $expected): void
    {
        foreach ($expected as $name => [$column, $refTable, $refColumn, $deleteRule]) {
            $row = $this->findForeignKey($name);

            $this->assertNotNull($row, "Foreign key {$name} tidak ditemukan.");
            $this->assertSame($table, (string) $row->table_name, $name);
            $this->assertSame($column, (string) $row->column_name, $name);
            $this->assertSame($refTable, (string) $row->referenced_table_name, $name);
            $this->assertSame($refColumn, (string) $row->referenced_column_name, $name);
            $this->assertSame($deleteRule, (string) $row->delete_rule, "Aturan ON DELETE {$name} harus {$deleteRule}.");
        }

        $fks = $this->normalizeRows(DB::select(
            'SELECT DISTINCT constraint_name FROM information_schema.key_column_usage WHERE table_schema = DATABASE() AND table_name = ? AND referenced_table_name IS NOT NULL',
            [$table]
        ));
        $fkNames = array_map(static fn (object $row): string => (string) $row->constraint_name, $fks);

        $this->assertEqualsCanonicalizing(array_keys($expected), $fkNames, "{$table} harus tepat memiliki FK baseline (tanpa FK tambahan).");
    }

    public function test_check_constraint_household_credit_ledger_entry_type(): void
    {
        $rows = $this->normalizeRows(DB::select(
            'SELECT tc.constraint_name, cc.check_clause
               FROM information_schema.table_constraints tc
               JOIN information_schema.check_constraints cc
                 ON cc.constraint_schema = tc.constraint_schema AND cc.constraint_name = tc.constraint_name
              WHERE tc.table_schema = DATABASE() AND tc.constraint_type = ? AND tc.table_name = ?',
            ['CHECK', 'household_credit_ledger']
        ));

        $byName = [];
        foreach ($rows as $row) {
            $clause = str_replace(['`', '\\', '_utf8mb4'], '', (string) $row->check_clause);
            $byName[(string) $row->constraint_name] = strtolower(preg_replace('/\s+/', ' ', $clause));
        }

        $this->assertArrayHasKey('chk_credit_entry_type', $byName, 'CHECK chk_credit_entry_type tidak ditemukan.');
        $clause = $byName['chk_credit_entry_type'];

        foreach (['credit', 'use', 'refund', 'adjustment_credit', 'adjustment_debit'] as $value) {
            $this->assertStringContainsString("'{$value}'", $clause, "chk_credit_entry_type harus memuat nilai {$value}.");
        }

        $this->assertCount(1, $byName, 'household_credit_ledger tidak boleh memiliki CHECK constraint tambahan di luar baseline.');
    }

    public function test_credit_allocations_has_no_check_constraint(): void
    {
        $rows = $this->normalizeRows(DB::select(
            'SELECT tc.constraint_name FROM information_schema.table_constraints tc WHERE tc.table_schema = DATABASE() AND tc.constraint_type = ? AND tc.table_name = ?',
            ['CHECK', 'credit_allocations']
        ));

        $this->assertCount(0, $rows, 'credit_allocations tidak memiliki CHECK constraint di baseline v1.5.');
    }

    public function test_timestamps_follow_migration_strategy_section_four(): void
    {
        foreach (['household_credit_ledger', 'credit_allocations'] as $table) {
            $columns = $this->columnsByTable($table);

            $this->assertArrayHasKey('created_at', $columns, "{$table} harus memiliki created_at.");
            $this->assertArrayNotHasKey('updated_at', $columns, "{$table} tidak boleh memiliki updated_at (baseline hanya created_at).");

            $meta = $columns['created_at'];
            $this->assertSame('timestamp', strtolower((string) $meta->column_type), "{$table}.created_at harus TIMESTAMP.");
            $this->assertSame('YES', (string) $meta->is_nullable, "{$table}.created_at harus nullable sesuai baseline.");
            $this->assertSame('CURRENT_TIMESTAMP', $meta->column_default, "{$table}.created_at harus default CURRENT_TIMESTAMP.");
            $this->assertStringNotContainsString('on update', strtolower((string) $meta->extra), "{$table}.created_at tidak boleh ON UPDATE CURRENT_TIMESTAMP.");
        }
    }

    public function test_tables_use_innodb_and_utf8mb4_unicode_ci(): void
    {
        foreach (['household_credit_ledger', 'credit_allocations'] as $table) {
            $raw = DB::selectOne('SELECT engine, table_collation FROM information_schema.tables WHERE table_schema = DATABASE() AND table_name = ?', [$table]);
            $row = $raw === null ? null : $this->normalizeRow($raw);

            $this->assertNotNull($row, "Metadata tabel {$table} tidak ditemukan.");
            $this->assertSame('InnoDB', (string) $row->engine, "{$table} harus InnoDB.");
            $this->assertSame('utf8mb4_unicode_ci', (string) $row->table_collation, "{$table} harus utf8mb4_unicode_ci.");
        }
    }
}
