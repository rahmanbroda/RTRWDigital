<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\Support\InspectsMySqlSchema;
use Tests\TestCase;

/**
 * Phase 1A.5a — verifikasi STRUKTUR database tabel `dues` (tabel pertama
 * grup 06 `dues_payments_credit`): kolom & metadata lengkap (tipe, unsigned,
 * nullability, default, AUTO_INCREMENT), primary key, unique/index baseline,
 * ketiga FK + ON DELETE RESTRICT, CHECK `chk_dues_status`, engine/collation,
 * dan kebijakan timestamp §4 (created_at/updated_at TIMESTAMP nullable tanpa
 * default database — dikelola Eloquent).
 *
 * Inspeksi memakai metadata information_schema (bukan hanya
 * Schema::hasTable()). Berjalan di MySQL (rt_rw_digital_test) lewat
 * RefreshDatabase + preflight safety guard (TestDatabaseSafetyGuard berjalan
 * SEBELUM RefreshDatabase).
 */
class DuesSchemaTest extends TestCase
{
    use InspectsMySqlSchema;
    use RefreshDatabase;

    public function test_dues_tests_run_against_mysql_test_database(): void
    {
        $this->assertSame('mysql', DB::connection()->getDriverName());
        $this->assertSame('rt_rw_digital_test', DB::connection()->getDatabaseName());
        $this->assertSame('rt_rw_digital_test', (string) DB::selectOne('SELECT DATABASE() AS db')->db);
    }

    public function test_dues_table_exists_and_previous_phase_tables_are_still_available(): void
    {
        $this->assertTrue(Schema::hasTable('dues'), 'Tabel dues harus tersedia mulai Phase 1A.5a.');

        // Tabel fase sebelumnya (1A.1–1A.4d + 1A.3e) harus tetap tersedia
        // dan tidak berubah strukturnya karena fase ini (aditif, non-destruktif).
        foreach ([
            'rws', 'rts', 'houses', 'households', 'residents', 'resident_events', 'resident_documents',
            'roles', 'users', 'user_roles', 'kk_claims', 'organization_positions', 'officer_terms',
            'stored_files', 'settings', 'audit_logs', 'notifications',
            'cash_accounts', 'cash_categories',
            'due_types', 'due_type_rt_targets', 'due_type_household_targets', 'due_type_cash_accounts',
            'cash_transfers', 'cash_entries', 'cash_transfer_logs',
            'cash_period_closings', 'cash_reports', 'cash_report_lines',
        ] as $table) {
            $this->assertTrue(Schema::hasTable($table), "Tabel {$table} fase sebelumnya harus tetap tersedia.");
        }
    }

    public function test_group_six_tables_beyond_dues_are_available(): void
    {
        // Phase 1A.5b: `payments` dan `payment_logs` sudah tersedia.
        $this->assertTrue(Schema::hasTable('payments'), 'Tabel payments harus tersedia mulai Phase 1A.5b.');
        $this->assertTrue(Schema::hasTable('payment_logs'), 'Tabel payment_logs harus tersedia mulai Phase 1A.5b.');

        // Phase 1A.5c-1A.5d melengkapi tiga tabel grup 06 lainnya.
        foreach (['payment_allocations', 'household_credit_ledger', 'credit_allocations'] as $table) {
            $this->assertTrue(Schema::hasTable($table), "Tabel {$table} harus tersedia setelah Phase 1A.5d.");
        }
    }

    public function test_column_list_matches_schema_v15_exactly_and_in_order(): void
    {
        $expected = [
            'id',
            'rw_id',
            'due_type_id',
            'household_id',
            'period_key',
            'period_start',
            'period_end',
            'issued_at',
            'due_date',
            'amount',
            'status',
            'notes',
            'generated_at',
            'created_at',
            'updated_at',
        ];

        $this->assertSame($expected, $this->columnNames('dues'), 'Kolom tabel dues tidak sesuai baseline.');
    }

    /**
     * Metadata LENGKAP seluruh kolom tabel dues (15 kolom).
     *
     * Format entri: kolom => [column_type, nullable, default].
     */
    public function test_full_column_metadata_matches_specification(): void
    {
        $expected = [
            'id' => ['bigint unsigned', false, null],
            'rw_id' => ['bigint unsigned', false, null],
            'due_type_id' => ['bigint unsigned', false, null],
            'household_id' => ['bigint unsigned', false, null],
            'period_key' => ['varchar(30)', false, null],
            'period_start' => ['date', true, null],
            'period_end' => ['date', true, null],
            'issued_at' => ['date', false, null],
            'due_date' => ['date', true, null],
            // Baseline: BIGINT UNSIGNED (nominal rupiah).
            'amount' => ['bigint unsigned', false, null],
            'status' => ['varchar(20)', false, 'unpaid'],
            'notes' => ['text', true, null],
            'generated_at' => ['datetime', true, null],
            // Kebijakan §4: TIMESTAMP nullable TANPA default database.
            'created_at' => ['timestamp', true, null],
            'updated_at' => ['timestamp', true, null],
        ];

        $actual = $this->columnsByTable('dues');

        $this->assertSame(array_keys($expected), array_keys($actual), 'Daftar/urutan kolom dues tidak sesuai baseline.');

        foreach ($expected as $column => [$columnType, $nullable, $default]) {
            $meta = $actual[$column];

            $this->assertSame($columnType, strtolower((string) $meta->column_type), "dues.{$column}: column_type harus {$columnType}.");
            $expectedDataType = preg_split('/[\s(]/', $columnType)[0];
            $this->assertSame($expectedDataType, strtolower((string) $meta->data_type), "dues.{$column}: data_type harus {$expectedDataType}.");
            $this->assertSame($nullable ? 'YES' : 'NO', (string) $meta->is_nullable, "dues.{$column}: nullability tidak sesuai.");

            $actualDefault = $meta->column_default === null ? null : trim((string) $meta->column_default, "'");
            $this->assertSame($default, $actualDefault, "dues.{$column}: default tidak sesuai.");

            $extra = strtolower((string) $meta->extra);
            if ($column === 'id') {
                $this->assertStringContainsString('auto_increment', $extra, 'dues.id harus AUTO_INCREMENT.');
            } else {
                $this->assertStringNotContainsString('auto_increment', $extra, "dues.{$column} tidak boleh AUTO_INCREMENT.");
            }
        }
    }

    public function test_primary_key_is_single_bigint_unsigned_auto_increment_id(): void
    {
        $column = $this->columnsByTable('dues')['id'];

        $this->assertSame('bigint unsigned', strtolower((string) $column->column_type), 'dues.id harus BIGINT UNSIGNED.');
        $this->assertSame('NO', (string) $column->is_nullable, 'dues.id harus NOT NULL.');
        $this->assertStringContainsString('auto_increment', strtolower((string) $column->extra), 'dues.id harus AUTO_INCREMENT.');

        $pk = $this->normalizeRows(DB::select(
            "SELECT column_name FROM information_schema.key_column_usage WHERE table_schema = DATABASE() AND table_name = ? AND constraint_name = 'PRIMARY'",
            ['dues']
        ));

        $this->assertCount(1, $pk, 'dues harus memiliki primary key tunggal.');
        $this->assertSame('id', (string) $pk[0]->column_name);
    }

    public function test_unique_index_matches_schema_baseline(): void
    {
        // Hanya satu unique pada baseline (urutan map mengikuti ORDER BY
        // index_name pada helper indexesByTable).
        $this->assertSame(
            ['uq_dues_type_household_period' => ['due_type_id', 'household_id', 'period_key']],
            $this->indexesByTable('dues', true),
            'Unique index dues tidak sesuai baseline.'
        );
    }

    public function test_secondary_indexes_match_schema_baseline(): void
    {
        $actual = $this->indexesByTable('dues', false);

        // Tiga index eksplisit baseline (nama & urutan kolom persis).
        $this->assertArrayHasKey('idx_dues_rw_status_due', $actual, 'Index idx_dues_rw_status_due tidak ditemukan.');
        $this->assertSame(['rw_id', 'status', 'due_date'], $actual['idx_dues_rw_status_due'], 'Kolom index idx_dues_rw_status_due tidak sesuai baseline.');

        $this->assertArrayHasKey('idx_dues_household_status', $actual, 'Index idx_dues_household_status tidak ditemukan.');
        $this->assertSame(['household_id', 'status'], $actual['idx_dues_household_status'], 'Kolom index idx_dues_household_status tidak sesuai baseline.');

        $this->assertArrayHasKey('idx_dues_rt_period', $actual, 'Index idx_dues_rt_period tidak ditemukan.');
        $this->assertSame(['rw_id', 'period_start'], $actual['idx_dues_rt_period'], 'Kolom index idx_dues_rt_period tidak sesuai baseline.');

        // Index non-unique lain harus index pendukung FK (kolom pertama salah
        // satu kolom FK) — mis. index otomatis MySQL untuk fk_dues_type.
        $fkColumns = ['rw_id', 'due_type_id', 'household_id'];
        $explicit = ['idx_dues_rw_status_due', 'idx_dues_household_status', 'idx_dues_rt_period'];

        foreach ($actual as $name => $columns) {
            if (in_array($name, $explicit, true)) {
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
            'fk_dues_rw' => ['rw_id', 'rws', 'id', 'RESTRICT'],
            'fk_dues_type' => ['due_type_id', 'due_types', 'id', 'RESTRICT'],
            'fk_dues_household' => ['household_id', 'households', 'id', 'RESTRICT'],
        ];

        foreach ($expected as $name => [$column, $refTable, $refColumn, $deleteRule]) {
            $row = $this->findForeignKey($name);

            $this->assertNotNull($row, "Foreign key {$name} tidak ditemukan.");
            $this->assertSame('dues', (string) $row->table_name, $name);
            $this->assertSame($column, (string) $row->column_name, $name);
            $this->assertSame($refTable, (string) $row->referenced_table_name, $name);
            $this->assertSame($refColumn, (string) $row->referenced_column_name, $name);
            $this->assertSame($deleteRule, (string) $row->delete_rule, "Aturan ON DELETE {$name} harus {$deleteRule}.");
        }

        $fks = $this->normalizeRows(DB::select(
            'SELECT DISTINCT constraint_name FROM information_schema.key_column_usage WHERE table_schema = DATABASE() AND table_name = ? AND referenced_table_name IS NOT NULL',
            ['dues']
        ));
        $fkNames = array_map(static fn (object $row): string => (string) $row->constraint_name, $fks);

        $this->assertEqualsCanonicalizing(array_keys($expected), $fkNames, 'dues harus tepat memiliki tiga FK baseline (tanpa FK tambahan).');
    }

    public function test_check_constraint_exists_with_baseline_expression(): void
    {
        $rows = $this->normalizeRows(DB::select(
            'SELECT tc.constraint_name, cc.check_clause
               FROM information_schema.table_constraints tc
               JOIN information_schema.check_constraints cc
                 ON cc.constraint_schema = tc.constraint_schema AND cc.constraint_name = tc.constraint_name
              WHERE tc.table_schema = DATABASE() AND tc.constraint_type = ? AND tc.table_name = ?',
            ['CHECK', 'dues']
        ));

        $byName = [];
        foreach ($rows as $row) {
            // Normalisasi ekspresi MySQL: buang backtick, backslash escape,
            // introducer charset `_utf8mb4`, lowercased, spasi diringkas.
            $clause = str_replace(['`', '\\', '_utf8mb4'], '', (string) $row->check_clause);
            $byName[(string) $row->constraint_name] = strtolower(preg_replace('/\s+/', ' ', $clause));
        }

        $this->assertArrayHasKey('chk_dues_status', $byName, 'CHECK chk_dues_status tidak ditemukan.');
        $clause = $byName['chk_dues_status'];

        foreach (['unpaid', 'partial', 'paid', 'cancelled', 'credited'] as $value) {
            $this->assertStringContainsString("'{$value}'", $clause, "chk_dues_status harus memuat nilai {$value}.");
        }

        $this->assertCount(1, $byName, 'dues tidak boleh memiliki CHECK constraint tambahan di luar baseline.');
    }

    public function test_timestamps_follow_migration_strategy_section_four(): void
    {
        $columns = $this->columnsByTable('dues');

        foreach (['created_at', 'updated_at'] as $column) {
            $this->assertArrayHasKey($column, $columns, "dues harus memiliki kolom {$column}.");

            $meta = $columns[$column];
            $this->assertSame('timestamp', strtolower((string) $meta->column_type), "dues.{$column} harus TIMESTAMP (§4).");
            $this->assertSame('YES', (string) $meta->is_nullable, "dues.{$column} harus nullable (kebijakan §4).");
            $this->assertNull($meta->column_default, "dues.{$column} tidak boleh punya default database (kebijakan §4).");
            $this->assertStringNotContainsString('on update', strtolower((string) $meta->extra), "dues.{$column} tidak boleh ON UPDATE CURRENT_TIMESTAMP.");
        }
    }

    public function test_table_uses_innodb_and_utf8mb4_unicode_ci(): void
    {
        $raw = DB::selectOne('SELECT engine, table_collation FROM information_schema.tables WHERE table_schema = DATABASE() AND table_name = ?', ['dues']);
        $row = $raw === null ? null : $this->normalizeRow($raw);

        $this->assertNotNull($row, 'Metadata tabel dues tidak ditemukan.');
        $this->assertSame('InnoDB', (string) $row->engine, 'dues harus InnoDB.');
        $this->assertSame('utf8mb4_unicode_ci', (string) $row->table_collation, 'dues harus utf8mb4_unicode_ci.');
    }
}
