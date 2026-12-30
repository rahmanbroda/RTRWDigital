<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\Support\InspectsMySqlSchema;
use Tests\TestCase;

/**
 * Phase 1A.4d — verifikasi STRUKTUR database tabel `cash_period_closings`,
 * `cash_reports`, dan `cash_report_lines`: kolom & metadata lengkap (tipe,
 * panjang, unsigned, nullability, default), primary key, unique/index
 * baseline, FK beserta ON DELETE rule, CHECK constraint baseline,
 * engine/collation, dan kebijakan timestamp §4 (cash_period_closings dan
 * cash_reports: created_at/updated_at TIMESTAMP nullable tanpa default
 * database; cash_report_lines: tidak memiliki kolom timestamp pada
 * baseline).
 *
 * Inspeksi memakai metadata information_schema (bukan hanya Schema::hasTable()).
 * Berjalan di MySQL (rt_rw_digital_test) lewat RefreshDatabase + preflight
 * safety guard (TestDatabaseSafetyGuard berjalan SEBELUM RefreshDatabase).
 */
class CashPeriodReportsSchemaTest extends TestCase
{
    use InspectsMySqlSchema;
    use RefreshDatabase;

    public function test_cash_period_report_tests_run_against_mysql_test_database(): void
    {
        $this->assertSame('mysql', DB::connection()->getDriverName());
        $this->assertSame('rt_rw_digital_test', DB::connection()->getDatabaseName());
        $this->assertSame('rt_rw_digital_test', (string) DB::selectOne('SELECT DATABASE() AS db')->db);
    }

    public function test_cash_period_report_tables_exist_and_later_phase_tables_are_not_created(): void
    {
        $this->assertTrue(Schema::hasTable('cash_period_closings'), 'Tabel cash_period_closings harus tersedia.');
        $this->assertTrue(Schema::hasTable('cash_reports'), 'Tabel cash_reports harus tersedia.');
        $this->assertTrue(Schema::hasTable('cash_report_lines'), 'Tabel cash_report_lines harus tersedia.');

        // Phase 1A.5a menambahkan tabel dues (grup 06); lima tabel grup 06
        // lainnya belum tersedia pada subfase ini.
        $this->assertTrue(Schema::hasTable('dues'), 'Tabel dues harus tersedia mulai Phase 1A.5a.');
        $this->assertFalse(Schema::hasTable('payments'), 'Tabel payments belum tersedia pada Phase 1A.5a (direncanakan Phase 1A.5b).');
        $this->assertFalse(Schema::hasTable('payment_allocations'), 'Tabel payment_allocations belum tersedia pada Phase 1A.5a (direncanakan Phase 1A.5c).');
        $this->assertFalse(Schema::hasTable('payment_logs'), 'Tabel payment_logs belum tersedia pada Phase 1A.5a (direncanakan Phase 1A.5b).');
        $this->assertFalse(Schema::hasTable('household_credit_ledger'), 'Tabel household_credit_ledger belum tersedia pada Phase 1A.5a (direncanakan Phase 1A.5d).');
        $this->assertFalse(Schema::hasTable('credit_allocations'), 'Tabel credit_allocations belum tersedia pada Phase 1A.5a (direncanakan Phase 1A.5d).');
    }

    public function test_previous_phase_cash_tables_are_still_available(): void
    {
        // Tabel fase sebelumnya (1A.4a–1A.4c) harus tetap tersedia dan tidak
        // berubah strukturnya karena fase ini (aditif, non-destruktif).
        foreach ([
            'cash_accounts',
            'cash_categories',
            'due_types',
            'due_type_rt_targets',
            'due_type_household_targets',
            'due_type_cash_accounts',
            'cash_transfers',
            'cash_entries',
            'cash_transfer_logs',
        ] as $table) {
            $this->assertTrue(Schema::hasTable($table), "Tabel {$table} fase sebelumnya harus tetap tersedia.");
        }
    }

    public function test_cash_period_closings_column_list_matches_schema_v15_exactly_and_in_order(): void
    {
        $expected = [
            'id',
            'cash_account_id',
            'period_year',
            'period_month',
            'opening_balance',
            'total_income',
            'total_expense',
            'closing_balance',
            'status',
            'closed_by',
            'closed_at',
            'reopened_by',
            'reopened_at',
            'reopen_reason',
            'created_at',
            'updated_at',
        ];

        $this->assertSame($expected, $this->columnNames('cash_period_closings'), 'Kolom tabel cash_period_closings tidak sesuai baseline.');
    }

    public function test_cash_reports_column_list_matches_schema_v15_exactly_and_in_order(): void
    {
        $expected = [
            'id',
            'cash_account_id',
            'period_start',
            'period_end',
            'report_status',
            'opening_balance',
            'total_income',
            'total_expense',
            'closing_balance',
            'published_at',
            'published_by',
            'pdf_file_id',
            'notes',
            'created_at',
            'updated_at',
        ];

        $this->assertSame($expected, $this->columnNames('cash_reports'), 'Kolom tabel cash_reports tidak sesuai baseline.');
    }

    public function test_cash_report_lines_column_list_matches_schema_v15_exactly_and_in_order(): void
    {
        $expected = [
            'id',
            'cash_report_id',
            'category_id',
            'entry_type',
            'line_label',
            'amount',
            'sort_order',
        ];

        $this->assertSame($expected, $this->columnNames('cash_report_lines'), 'Kolom tabel cash_report_lines tidak sesuai baseline.');
    }

    /**
     * Metadata LENGKAP seluruh kolom tabel cash_period_closings (16 kolom).
     *
     * Format entri: kolom => [column_type, nullable, default].
     */
    public function test_cash_period_closings_full_column_metadata_matches_specification(): void
    {
        $expected = [
            'id' => ['bigint unsigned', false, null],
            'cash_account_id' => ['bigint unsigned', false, null],
            'period_year' => ['smallint unsigned', false, null],
            'period_month' => ['tinyint unsigned', false, null],
            // Baseline: opening/closing_balance BIGINT bersign; total_income/
            // total_expense BIGINT UNSIGNED.
            'opening_balance' => ['bigint', false, '0'],
            'total_income' => ['bigint unsigned', false, '0'],
            'total_expense' => ['bigint unsigned', false, '0'],
            'closing_balance' => ['bigint', false, '0'],
            'status' => ['varchar(20)', false, 'open'],
            'closed_by' => ['bigint unsigned', true, null],
            'closed_at' => ['datetime', true, null],
            'reopened_by' => ['bigint unsigned', true, null],
            'reopened_at' => ['datetime', true, null],
            'reopen_reason' => ['text', true, null],
            // Kebijakan timestamp §4: TIMESTAMP nullable TANPA default database.
            'created_at' => ['timestamp', true, null],
            'updated_at' => ['timestamp', true, null],
        ];

        $this->assertColumnMetadata('cash_period_closings', $expected);
    }

    /**
     * Metadata LENGKAP seluruh kolom tabel cash_reports (15 kolom).
     *
     * Format entri: kolom => [column_type, nullable, default].
     */
    public function test_cash_reports_full_column_metadata_matches_specification(): void
    {
        $expected = [
            'id' => ['bigint unsigned', false, null],
            'cash_account_id' => ['bigint unsigned', false, null],
            'period_start' => ['date', false, null],
            'period_end' => ['date', false, null],
            'report_status' => ['varchar(20)', false, 'draft'],
            // Baseline: keempat kolom saldo BIGINT bersign, default 0.
            'opening_balance' => ['bigint', false, '0'],
            'total_income' => ['bigint', false, '0'],
            'total_expense' => ['bigint', false, '0'],
            'closing_balance' => ['bigint', false, '0'],
            'published_at' => ['datetime', true, null],
            'published_by' => ['bigint unsigned', true, null],
            'pdf_file_id' => ['bigint unsigned', true, null],
            'notes' => ['text', true, null],
            // Kebijakan timestamp §4: TIMESTAMP nullable TANPA default database.
            'created_at' => ['timestamp', true, null],
            'updated_at' => ['timestamp', true, null],
        ];

        $this->assertColumnMetadata('cash_reports', $expected);
    }

    /**
     * Metadata LENGKAP seluruh kolom tabel cash_report_lines (7 kolom).
     *
     * Format entri: kolom => [column_type, nullable, default].
     */
    public function test_cash_report_lines_full_column_metadata_matches_specification(): void
    {
        $expected = [
            'id' => ['bigint unsigned', false, null],
            'cash_report_id' => ['bigint unsigned', false, null],
            'category_id' => ['bigint unsigned', true, null],
            // Baseline: NOT NULL TANPA default database.
            'entry_type' => ['varchar(20)', false, null],
            'line_label' => ['varchar(160)', false, null],
            // Baseline: BIGINT bersign TANPA default database.
            'amount' => ['bigint', false, null],
            'sort_order' => ['smallint', false, '0'],
        ];

        $this->assertColumnMetadata('cash_report_lines', $expected);
    }

    /**
     * Helper bersama assert metadata kolom lengkap (column_type, data_type,
     * nullability, default, AUTO_INCREMENT hanya pada id) — mengikuti pola
     * CashTransfersEntriesSchemaTest.
     *
     * @param  array<string, array{int, bool, string|null}>  $expected
     */
    private function assertColumnMetadata(string $table, array $expected): void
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

    /**
     * Kebijakan timestamp (MIGRATION_STRATEGY §4): cash_period_closings dan
     * cash_reports memakai created_at/updated_at TIMESTAMP nullable TANPA
     * default database (Eloquent yang mengelola); cash_report_lines tidak
     * memiliki kolom timestamp pada baseline.
     */
    public function test_timestamps_follow_migration_strategy_policy(): void
    {
        foreach (['cash_period_closings', 'cash_reports'] as $table) {
            $columns = $this->columnsByTable($table);

            foreach (['created_at', 'updated_at'] as $column) {
                $meta = $columns[$column];

                $this->assertSame('timestamp', strtolower((string) $meta->column_type), "{$table}.{$column} harus TIMESTAMP.");
                $this->assertSame('YES', (string) $meta->is_nullable, "{$table}.{$column} harus nullable (kebijakan §4).");
                $this->assertNull($meta->column_default, "{$table}.{$column} tidak boleh punya default database (kebijakan §4).");
                $this->assertStringNotContainsString('on update', strtolower((string) $meta->extra), "{$table}.{$column} tidak boleh ON UPDATE CURRENT_TIMESTAMP.");
            }
        }

        // cash_report_lines: baseline tanpa created_at/updated_at.
        $lines = $this->columnsByTable('cash_report_lines');

        $this->assertArrayNotHasKey('created_at', $lines, 'cash_report_lines tidak boleh memiliki kolom created_at (baseline).');
        $this->assertArrayNotHasKey('updated_at', $lines, 'cash_report_lines tidak boleh memiliki kolom updated_at (baseline).');
    }

    public function test_primary_keys_are_single_bigint_unsigned_auto_increment_id(): void
    {
        foreach (['cash_period_closings', 'cash_reports', 'cash_report_lines'] as $table) {
            $column = $this->columnsByTable($table)['id'];

            $this->assertSame('bigint unsigned', strtolower((string) $column->column_type), "{$table}.id harus BIGINT UNSIGNED.");
            $this->assertSame('NO', (string) $column->is_nullable, "{$table}.id harus NOT NULL.");
            $this->assertStringContainsString('auto_increment', strtolower((string) $column->extra), "{$table}.id harus AUTO_INCREMENT.");

            $pk = $this->normalizeRows(DB::select(
                "SELECT column_name FROM information_schema.key_column_usage WHERE table_schema = DATABASE() AND table_name = ? AND constraint_name = 'PRIMARY'",
                [$table]
            ));

            $this->assertCount(1, $pk, "{$table} harus memiliki primary key tunggal.");
            $this->assertSame('id', (string) $pk[0]->column_name);
        }
    }

    public function test_cash_period_closings_indexes_match_schema(): void
    {
        // Hanya satu unique pada baseline (urutan map mengikuti ORDER BY
        // index_name pada helper indexesByTable).
        $this->assertSame(
            ['uq_cash_closing_account_period' => ['cash_account_id', 'period_year', 'period_month']],
            $this->indexesByTable('cash_period_closings', unique: true),
            'Unique index cash_period_closings tidak sesuai baseline.'
        );

        // Tidak ada index sekunder eksplisit pada baseline; index non-unique
        // yang muncul harus index pendukung FK (kolom pertama = kolom FK).
        $fkColumns = ['cash_account_id', 'closed_by', 'reopened_by'];
        $actual = $this->indexesByTable('cash_period_closings', unique: false);

        foreach ($actual as $name => $columns) {
            $this->assertContains(
                $columns[0],
                $fkColumns,
                "Index {$name} harus index pendukung FK (kolom pertama harus salah satu kolom FK)."
            );
        }
    }

    public function test_cash_reports_indexes_match_schema(): void
    {
        $this->assertSame(
            ['uq_cash_reports_account_period' => ['cash_account_id', 'period_start', 'period_end']],
            $this->indexesByTable('cash_reports', unique: true),
            'Unique index cash_reports tidak sesuai baseline.'
        );

        $fkColumns = ['cash_account_id', 'published_by', 'pdf_file_id'];
        $actual = $this->indexesByTable('cash_reports', unique: false);

        $this->assertArrayHasKey('idx_cash_reports_status', $actual, 'Index idx_cash_reports_status tidak ditemukan.');
        $this->assertSame(['report_status', 'published_at'], $actual['idx_cash_reports_status'], 'Kolom index idx_cash_reports_status tidak sesuai baseline.');

        foreach ($actual as $name => $columns) {
            if ($name === 'idx_cash_reports_status') {
                continue;
            }

            $this->assertContains(
                $columns[0],
                $fkColumns,
                "Index tambahan {$name} harus index pendukung FK (kolom pertama harus salah satu kolom FK)."
            );
        }
    }

    public function test_cash_report_lines_indexes_match_schema(): void
    {
        // Tidak ada unique index pada baseline.
        $this->assertSame(
            [],
            $this->indexesByTable('cash_report_lines', unique: true),
            'cash_report_lines tidak memiliki unique index pada baseline.'
        );

        $fkColumns = ['cash_report_id', 'category_id'];
        $actual = $this->indexesByTable('cash_report_lines', unique: false);

        $this->assertArrayHasKey('idx_cash_report_lines_report', $actual, 'Index idx_cash_report_lines_report tidak ditemukan.');
        $this->assertSame(['cash_report_id', 'sort_order'], $actual['idx_cash_report_lines_report'], 'Kolom index idx_cash_report_lines_report tidak sesuai baseline.');

        foreach ($actual as $name => $columns) {
            if ($name === 'idx_cash_report_lines_report') {
                continue;
            }

            $this->assertContains(
                $columns[0],
                $fkColumns,
                "Index tambahan {$name} harus index pendukung FK (kolom pertama harus cash_report_id atau category_id)."
            );
        }
    }

    public function test_cash_period_closings_foreign_keys_match_schema_with_expected_delete_rules(): void
    {
        $expected = [
            'fk_cash_closing_account' => ['cash_account_id', 'cash_accounts', 'id', 'RESTRICT'],
            'fk_cash_closing_closed_by' => ['closed_by', 'users', 'id', 'SET NULL'],
            'fk_cash_closing_reopened_by' => ['reopened_by', 'users', 'id', 'SET NULL'],
        ];

        foreach ($expected as $name => [$column, $refTable, $refColumn, $deleteRule]) {
            $row = $this->findForeignKey($name);

            $this->assertNotNull($row, "Foreign key {$name} tidak ditemukan.");
            $this->assertSame('cash_period_closings', (string) $row->table_name, $name);
            $this->assertSame($column, (string) $row->column_name, $name);
            $this->assertSame($refTable, (string) $row->referenced_table_name, $name);
            $this->assertSame($refColumn, (string) $row->referenced_column_name, $name);
            $this->assertSame($deleteRule, (string) $row->delete_rule, "Aturan ON DELETE {$name} harus {$deleteRule}.");
        }

        $fks = $this->normalizeRows(DB::select(
            'SELECT DISTINCT constraint_name FROM information_schema.key_column_usage WHERE table_schema = DATABASE() AND table_name = ? AND referenced_table_name IS NOT NULL',
            ['cash_period_closings']
        ));
        $fkNames = array_map(static fn (object $row): string => (string) $row->constraint_name, $fks);

        $this->assertEqualsCanonicalizing(array_keys($expected), $fkNames, 'cash_period_closings harus tepat memiliki tiga FK baseline.');
    }

    public function test_cash_reports_foreign_keys_match_schema_with_expected_delete_rules(): void
    {
        $expected = [
            'fk_cash_reports_account' => ['cash_account_id', 'cash_accounts', 'id', 'RESTRICT'],
            'fk_cash_reports_publisher' => ['published_by', 'users', 'id', 'SET NULL'],
            'fk_cash_reports_pdf' => ['pdf_file_id', 'stored_files', 'id', 'SET NULL'],
        ];

        foreach ($expected as $name => [$column, $refTable, $refColumn, $deleteRule]) {
            $row = $this->findForeignKey($name);

            $this->assertNotNull($row, "Foreign key {$name} tidak ditemukan.");
            $this->assertSame('cash_reports', (string) $row->table_name, $name);
            $this->assertSame($column, (string) $row->column_name, $name);
            $this->assertSame($refTable, (string) $row->referenced_table_name, $name);
            $this->assertSame($refColumn, (string) $row->referenced_column_name, $name);
            $this->assertSame($deleteRule, (string) $row->delete_rule, "Aturan ON DELETE {$name} harus {$deleteRule}.");
        }

        $fks = $this->normalizeRows(DB::select(
            'SELECT DISTINCT constraint_name FROM information_schema.key_column_usage WHERE table_schema = DATABASE() AND table_name = ? AND referenced_table_name IS NOT NULL',
            ['cash_reports']
        ));
        $fkNames = array_map(static fn (object $row): string => (string) $row->constraint_name, $fks);

        $this->assertEqualsCanonicalizing(array_keys($expected), $fkNames, 'cash_reports harus tepat memiliki tiga FK baseline (pdf_file_id terhubung ke stored_files).');
    }

    public function test_cash_report_lines_foreign_keys_match_schema_with_expected_delete_rules(): void
    {
        $expected = [
            'fk_cash_report_lines_report' => ['cash_report_id', 'cash_reports', 'id', 'RESTRICT'],
            'fk_cash_report_lines_category' => ['category_id', 'cash_categories', 'id', 'SET NULL'],
        ];

        foreach ($expected as $name => [$column, $refTable, $refColumn, $deleteRule]) {
            $row = $this->findForeignKey($name);

            $this->assertNotNull($row, "Foreign key {$name} tidak ditemukan.");
            $this->assertSame('cash_report_lines', (string) $row->table_name, $name);
            $this->assertSame($column, (string) $row->column_name, $name);
            $this->assertSame($refTable, (string) $row->referenced_table_name, $name);
            $this->assertSame($refColumn, (string) $row->referenced_column_name, $name);
            $this->assertSame($deleteRule, (string) $row->delete_rule, "Aturan ON DELETE {$name} harus {$deleteRule}.");
        }

        $fks = $this->normalizeRows(DB::select(
            'SELECT DISTINCT constraint_name FROM information_schema.key_column_usage WHERE table_schema = DATABASE() AND table_name = ? AND referenced_table_name IS NOT NULL',
            ['cash_report_lines']
        ));
        $fkNames = array_map(static fn (object $row): string => (string) $row->constraint_name, $fks);

        $this->assertEqualsCanonicalizing(array_keys($expected), $fkNames, 'cash_report_lines harus tepat memiliki dua FK baseline.');
    }

    public function test_check_constraints_exist_on_correct_tables_with_baseline_expressions(): void
    {
        $rows = $this->normalizeRows(DB::select(
            'SELECT tc.table_name, tc.constraint_name, cc.check_clause
               FROM information_schema.table_constraints tc
               JOIN information_schema.check_constraints cc
                 ON cc.constraint_schema = tc.constraint_schema AND cc.constraint_name = tc.constraint_name
              WHERE tc.table_schema = DATABASE() AND tc.constraint_type = ? AND tc.table_name IN (?, ?, ?)',
            ['CHECK', 'cash_period_closings', 'cash_reports', 'cash_report_lines']
        ));

        $byTable = [];
        foreach ($rows as $row) {
            // Normalisasi ekspresi MySQL: buang backtick, backslash escape,
            // introducer charset `_utf8mb4`, lowercased, spasi diringkas.
            $clause = str_replace(['`', '\\', '_utf8mb4'], '', (string) $row->check_clause);
            $byTable[(string) $row->table_name][(string) $row->constraint_name] = strtolower(preg_replace('/\s+/', ' ', $clause));
        }

        // chk_cash_closing_month terpasang pada cash_period_closings.
        $this->assertArrayHasKey('chk_cash_closing_month', $byTable['cash_period_closings'] ?? [], 'CHECK chk_cash_closing_month tidak ditemukan pada cash_period_closings.');
        $monthClause = $byTable['cash_period_closings']['chk_cash_closing_month'];
        $this->assertStringContainsString('period_month', $monthClause, 'chk_cash_closing_month harus menyebut period_month.');
        $this->assertStringContainsString('between 1 and 12', $monthClause, 'chk_cash_closing_month harus memuat BETWEEN 1 AND 12.');

        // chk_cash_closing_status: tiga status baseline.
        $this->assertArrayHasKey('chk_cash_closing_status', $byTable['cash_period_closings'] ?? [], 'CHECK chk_cash_closing_status tidak ditemukan pada cash_period_closings.');
        $closingStatusClause = $byTable['cash_period_closings']['chk_cash_closing_status'];
        foreach (['open', 'closed', 'reopened'] as $value) {
            $this->assertStringContainsString("'{$value}'", $closingStatusClause, "chk_cash_closing_status harus memuat nilai {$value}.");
        }

        // chk_cash_report_dates terpasang pada cash_reports.
        $this->assertArrayHasKey('chk_cash_report_dates', $byTable['cash_reports'] ?? [], 'CHECK chk_cash_report_dates tidak ditemukan pada cash_reports.');
        $datesClause = $byTable['cash_reports']['chk_cash_report_dates'];
        $this->assertStringContainsString('period_end', $datesClause, 'chk_cash_report_dates harus menyebut period_end.');
        $this->assertStringContainsString('period_start', $datesClause, 'chk_cash_report_dates harus menyebut period_start.');
        $this->assertStringContainsString('>=', $datesClause, 'chk_cash_report_dates harus memakai operator >=.');

        // chk_cash_report_status: tiga status baseline.
        $this->assertArrayHasKey('chk_cash_report_status', $byTable['cash_reports'] ?? [], 'CHECK chk_cash_report_status tidak ditemukan pada cash_reports.');
        $reportStatusClause = $byTable['cash_reports']['chk_cash_report_status'];
        foreach (['draft', 'published', 'archived'] as $value) {
            $this->assertStringContainsString("'{$value}'", $reportStatusClause, "chk_cash_report_status harus memuat nilai {$value}.");
        }

        // cash_report_lines tidak memiliki CHECK constraint pada baseline.
        $this->assertArrayNotHasKey('cash_report_lines', $byTable, 'cash_report_lines tidak boleh memiliki CHECK constraint (tidak ada di baseline).');
    }

    public function test_no_additional_check_constraints_beyond_baseline(): void
    {
        $rows = $this->normalizeRows(DB::select(
            'SELECT table_name, constraint_name FROM information_schema.table_constraints WHERE table_schema = DATABASE() AND constraint_type = ? AND table_name IN (?, ?, ?)',
            ['CHECK', 'cash_period_closings', 'cash_reports', 'cash_report_lines']
        ));

        $byTable = [];
        foreach ($rows as $row) {
            $byTable[(string) $row->table_name][] = (string) $row->constraint_name;
        }

        $this->assertEqualsCanonicalizing(
            ['chk_cash_closing_month', 'chk_cash_closing_status'],
            $byTable['cash_period_closings'] ?? [],
            'cash_period_closings tidak boleh memiliki CHECK constraint tambahan di luar baseline.'
        );
        $this->assertEqualsCanonicalizing(
            ['chk_cash_report_dates', 'chk_cash_report_status'],
            $byTable['cash_reports'] ?? [],
            'cash_reports tidak boleh memiliki CHECK constraint tambahan di luar baseline.'
        );
        $this->assertSame([], $byTable['cash_report_lines'] ?? [], 'cash_report_lines tidak boleh memiliki CHECK constraint tambahan di luar baseline.');
    }

    public function test_tables_use_innodb_and_utf8mb4_unicode_ci(): void
    {
        foreach (['cash_period_closings', 'cash_reports', 'cash_report_lines'] as $table) {
            $raw = DB::selectOne('SELECT engine, table_collation FROM information_schema.tables WHERE table_schema = DATABASE() AND table_name = ?', [$table]);
            $row = $raw === null ? null : $this->normalizeRow($raw);

            $this->assertNotNull($row, "Metadata tabel {$table} tidak ditemukan.");
            $this->assertSame('InnoDB', (string) $row->engine, "{$table} harus InnoDB.");
            $this->assertSame('utf8mb4_unicode_ci', (string) $row->table_collation, "{$table} harus utf8mb4_unicode_ci.");
        }
    }
}
