<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\Support\InspectsMySqlSchema;
use Tests\TestCase;

/**
 * Phase 1A.4b — verifikasi STRUKTUR database empat tabel due_types
 * (`due_types`, `due_type_rt_targets`, `due_type_household_targets`,
 * `due_type_cash_accounts`): kolom & metadata lengkap (tipe, panjang,
 * unsigned, nullability, default), primary key, unique/index baseline, FK
 * beserta nama dan delete rule, CHECK constraint baseline, engine/collation,
 * dan kebijakan timestamp MIGRATION_STRATEGY §4 (due_types:
 * `$table->timestamps()` → TIMESTAMP nullable tanpa default database; tiga
 * tabel target: tanpa updated_at, created_at TIMESTAMP NULL DEFAULT
 * CURRENT_TIMESTAMP).
 *
 * Inspeksi memakai metadata information_schema (bukan hanya Schema::hasTable()).
 * Berjalan di MySQL (rt_rw_digital_test) lewat RefreshDatabase + preflight
 * safety guard (TestDatabaseSafetyGuard berjalan SEBELUM RefreshDatabase).
 */
class DueTypesSchemaTest extends TestCase
{
    use InspectsMySqlSchema;
    use RefreshDatabase;

    public function test_due_type_tests_run_against_mysql_test_database(): void
    {
        $this->assertSame('mysql', DB::connection()->getDriverName());
        $this->assertSame('rt_rw_digital_test', DB::connection()->getDatabaseName());
        $this->assertSame('rt_rw_digital_test', (string) DB::selectOne('SELECT DATABASE() AS db')->db);
    }

    public function test_due_type_tables_exist_and_later_phase_tables_are_not_created(): void
    {
        $this->assertTrue(Schema::hasTable('due_types'), 'Tabel due_types harus tersedia.');
        $this->assertTrue(Schema::hasTable('due_type_rt_targets'), 'Tabel due_type_rt_targets harus tersedia.');
        $this->assertTrue(Schema::hasTable('due_type_household_targets'), 'Tabel due_type_household_targets harus tersedia.');
        $this->assertTrue(Schema::hasTable('due_type_cash_accounts'), 'Tabel due_type_cash_accounts harus tersedia.');

        // Phase 1A.4c menambahkan tiga tabel cash transfers & entries;
        // assertion "belum dibuat" untuk tabel-tabel tersebut diperbarui
        // menjadi tersedia. Phase 1A.4d menambahkan tiga tabel cash period
        // closings & reports. Phase 1A.5a menambahkan tabel dues (grup 06);
        // lima tabel grup 06 lainnya belum tersedia pada subfase ini.
        $this->assertTrue(Schema::hasTable('cash_transfers'), 'Tabel cash_transfers harus tersedia mulai Phase 1A.4c.');
        $this->assertTrue(Schema::hasTable('cash_entries'), 'Tabel cash_entries harus tersedia mulai Phase 1A.4c.');
        $this->assertTrue(Schema::hasTable('cash_transfer_logs'), 'Tabel cash_transfer_logs harus tersedia mulai Phase 1A.4c.');
        $this->assertTrue(Schema::hasTable('cash_period_closings'), 'Tabel cash_period_closings harus tersedia mulai Phase 1A.4d.');
        $this->assertTrue(Schema::hasTable('cash_reports'), 'Tabel cash_reports harus tersedia mulai Phase 1A.4d.');
        $this->assertTrue(Schema::hasTable('cash_report_lines'), 'Tabel cash_report_lines harus tersedia mulai Phase 1A.4d.');
        $this->assertTrue(Schema::hasTable('dues'), 'Tabel dues harus tersedia mulai Phase 1A.5a.');
        $this->assertFalse(Schema::hasTable('payments'), 'Tabel payments belum tersedia pada Phase 1A.5a (direncanakan Phase 1A.5b).');
        $this->assertFalse(Schema::hasTable('payment_allocations'), 'Tabel payment_allocations belum tersedia pada Phase 1A.5a (direncanakan Phase 1A.5c).');
        $this->assertFalse(Schema::hasTable('payment_logs'), 'Tabel payment_logs belum tersedia pada Phase 1A.5a (direncanakan Phase 1A.5b).');
        $this->assertFalse(Schema::hasTable('household_credit_ledger'), 'Tabel household_credit_ledger belum tersedia pada Phase 1A.5a (direncanakan Phase 1A.5d).');
        $this->assertFalse(Schema::hasTable('credit_allocations'), 'Tabel credit_allocations belum tersedia pada Phase 1A.5a (direncanakan Phase 1A.5d).');
    }

    public function test_due_types_column_list_matches_schema_v15_exactly_and_in_order(): void
    {
        $expected = [
            'id',
            'rw_id',
            'code',
            'name',
            'description',
            'billing_type',
            'frequency',
            'amount',
            'due_day',
            'starts_on',
            'ends_on',
            'target_mode',
            'max_advance_months',
            'is_active',
            'created_by',
            'created_at',
            'updated_at',
        ];

        $this->assertSame($expected, $this->columnNames('due_types'), 'Kolom tabel due_types tidak sesuai baseline.');
    }

    public function test_due_type_rt_targets_column_list_matches_schema_v15_exactly_and_in_order(): void
    {
        $expected = [
            'id',
            'due_type_id',
            'rt_id',
            'created_at',
        ];

        $this->assertSame($expected, $this->columnNames('due_type_rt_targets'), 'Kolom tabel due_type_rt_targets tidak sesuai baseline.');
    }

    public function test_due_type_household_targets_column_list_matches_schema_v15_exactly_and_in_order(): void
    {
        $expected = [
            'id',
            'due_type_id',
            'household_id',
            'created_at',
        ];

        $this->assertSame($expected, $this->columnNames('due_type_household_targets'), 'Kolom tabel due_type_household_targets tidak sesuai baseline.');
    }

    public function test_due_type_cash_accounts_column_list_matches_schema_v15_exactly_and_in_order(): void
    {
        $expected = [
            'id',
            'due_type_id',
            'cash_account_id',
            'is_default',
            'created_at',
        ];

        $this->assertSame($expected, $this->columnNames('due_type_cash_accounts'), 'Kolom tabel due_type_cash_accounts tidak sesuai baseline.');
    }

    /**
     * Metadata LENGKAP seluruh 17 kolom tabel due_types.
     *
     * Format entri: kolom => [column_type, nullable, default].
     */
    public function test_due_types_full_column_metadata_matches_specification(): void
    {
        $expected = [
            'id' => ['bigint unsigned', false, null],
            'rw_id' => ['bigint unsigned', false, null],
            'code' => ['varchar(30)', false, null],
            'name' => ['varchar(120)', false, null],
            'description' => ['text', true, null],
            'billing_type' => ['varchar(15)', false, 'recurring'],
            'frequency' => ['varchar(20)', false, 'monthly'],
            'amount' => ['bigint unsigned', false, null],
            'due_day' => ['tinyint unsigned', true, null],
            'starts_on' => ['date', false, null],
            'ends_on' => ['date', true, null],
            'target_mode' => ['varchar(20)', false, 'all_active'],
            'max_advance_months' => ['tinyint unsigned', false, '3'],
            'is_active' => ['tinyint(1)', false, '1'],
            'created_by' => ['bigint unsigned', true, null],
            // Kebijakan timestamp §4: TIMESTAMP nullable TANPA default database.
            'created_at' => ['timestamp', true, null],
            'updated_at' => ['timestamp', true, null],
        ];

        $actual = $this->columnsByTable('due_types');

        $this->assertSame(array_keys($expected), array_keys($actual), 'Daftar/urutan kolom due_types tidak sesuai baseline.');

        foreach ($expected as $column => [$columnType, $nullable, $default]) {
            $meta = $actual[$column];

            $this->assertSame($columnType, strtolower((string) $meta->column_type), "due_types.{$column}: column_type harus {$columnType}.");
            $expectedDataType = preg_split('/[\s(]/', $columnType)[0];
            $this->assertSame($expectedDataType, strtolower((string) $meta->data_type), "due_types.{$column}: data_type harus {$expectedDataType}.");
            $this->assertSame($nullable ? 'YES' : 'NO', (string) $meta->is_nullable, "due_types.{$column}: nullability tidak sesuai.");

            $actualDefault = $meta->column_default === null ? null : trim((string) $meta->column_default, "'");
            $this->assertSame($default, $actualDefault, "due_types.{$column}: default tidak sesuai.");

            $extra = strtolower((string) $meta->extra);
            if ($column === 'id') {
                $this->assertStringContainsString('auto_increment', $extra, 'due_types.id harus AUTO_INCREMENT.');
            } else {
                $this->assertStringNotContainsString('auto_increment', $extra, "due_types.{$column} tidak boleh AUTO_INCREMENT.");
            }
        }
    }

    /**
     * Metadata LENGKAP seluruh 4 kolom tabel due_type_rt_targets.
     */
    public function test_due_type_rt_targets_full_column_metadata_matches_specification(): void
    {
        $expected = [
            'id' => ['bigint unsigned', false, null],
            'due_type_id' => ['bigint unsigned', false, null],
            'rt_id' => ['bigint unsigned', false, null],
            // Kebijakan timestamp tabel target: created_at nullable DEFAULT
            // CURRENT_TIMESTAMP (sesuai DDL baseline), tanpa updated_at.
            'created_at' => ['timestamp', true, 'CURRENT_TIMESTAMP'],
        ];

        $actual = $this->columnsByTable('due_type_rt_targets');

        $this->assertSame(array_keys($expected), array_keys($actual), 'Daftar/urutan kolom due_type_rt_targets tidak sesuai baseline.');

        foreach ($expected as $column => [$columnType, $nullable, $default]) {
            $meta = $actual[$column];

            $this->assertSame($columnType, strtolower((string) $meta->column_type), "due_type_rt_targets.{$column}: column_type harus {$columnType}.");
            $expectedDataType = preg_split('/[\s(]/', $columnType)[0];
            $this->assertSame($expectedDataType, strtolower((string) $meta->data_type), "due_type_rt_targets.{$column}: data_type harus {$expectedDataType}.");
            $this->assertSame($nullable ? 'YES' : 'NO', (string) $meta->is_nullable, "due_type_rt_targets.{$column}: nullability tidak sesuai.");

            $actualDefault = $meta->column_default === null ? null : trim((string) $meta->column_default, "'");
            $this->assertSame($default, $actualDefault, "due_type_rt_targets.{$column}: default tidak sesuai.");

            $extra = strtolower((string) $meta->extra);
            if ($column === 'id') {
                $this->assertStringContainsString('auto_increment', $extra, 'due_type_rt_targets.id harus AUTO_INCREMENT.');
            } else {
                $this->assertStringNotContainsString('auto_increment', $extra, "due_type_rt_targets.{$column} tidak boleh AUTO_INCREMENT.");
            }
        }
    }

    /**
     * Metadata LENGKAP seluruh 4 kolom tabel due_type_household_targets.
     */
    public function test_due_type_household_targets_full_column_metadata_matches_specification(): void
    {
        $expected = [
            'id' => ['bigint unsigned', false, null],
            'due_type_id' => ['bigint unsigned', false, null],
            'household_id' => ['bigint unsigned', false, null],
            // Kebijakan timestamp tabel target: created_at nullable DEFAULT
            // CURRENT_TIMESTAMP (sesuai DDL baseline), tanpa updated_at.
            'created_at' => ['timestamp', true, 'CURRENT_TIMESTAMP'],
        ];

        $actual = $this->columnsByTable('due_type_household_targets');

        $this->assertSame(array_keys($expected), array_keys($actual), 'Daftar/urutan kolom due_type_household_targets tidak sesuai baseline.');

        foreach ($expected as $column => [$columnType, $nullable, $default]) {
            $meta = $actual[$column];

            $this->assertSame($columnType, strtolower((string) $meta->column_type), "due_type_household_targets.{$column}: column_type harus {$columnType}.");
            $expectedDataType = preg_split('/[\s(]/', $columnType)[0];
            $this->assertSame($expectedDataType, strtolower((string) $meta->data_type), "due_type_household_targets.{$column}: data_type harus {$expectedDataType}.");
            $this->assertSame($nullable ? 'YES' : 'NO', (string) $meta->is_nullable, "due_type_household_targets.{$column}: nullability tidak sesuai.");

            $actualDefault = $meta->column_default === null ? null : trim((string) $meta->column_default, "'");
            $this->assertSame($default, $actualDefault, "due_type_household_targets.{$column}: default tidak sesuai.");

            $extra = strtolower((string) $meta->extra);
            if ($column === 'id') {
                $this->assertStringContainsString('auto_increment', $extra, 'due_type_household_targets.id harus AUTO_INCREMENT.');
            } else {
                $this->assertStringNotContainsString('auto_increment', $extra, "due_type_household_targets.{$column} tidak boleh AUTO_INCREMENT.");
            }
        }
    }

    /**
     * Metadata LENGKAP seluruh 5 kolom tabel due_type_cash_accounts.
     */
    public function test_due_type_cash_accounts_full_column_metadata_matches_specification(): void
    {
        $expected = [
            'id' => ['bigint unsigned', false, null],
            'due_type_id' => ['bigint unsigned', false, null],
            'cash_account_id' => ['bigint unsigned', false, null],
            'is_default' => ['tinyint(1)', false, '0'],
            // Kebijakan timestamp tabel target: created_at nullable DEFAULT
            // CURRENT_TIMESTAMP (sesuai DDL baseline), tanpa updated_at.
            'created_at' => ['timestamp', true, 'CURRENT_TIMESTAMP'],
        ];

        $actual = $this->columnsByTable('due_type_cash_accounts');

        $this->assertSame(array_keys($expected), array_keys($actual), 'Daftar/urutan kolom due_type_cash_accounts tidak sesuai baseline.');

        foreach ($expected as $column => [$columnType, $nullable, $default]) {
            $meta = $actual[$column];

            $this->assertSame($columnType, strtolower((string) $meta->column_type), "due_type_cash_accounts.{$column}: column_type harus {$columnType}.");
            $expectedDataType = preg_split('/[\s(]/', $columnType)[0];
            $this->assertSame($expectedDataType, strtolower((string) $meta->data_type), "due_type_cash_accounts.{$column}: data_type harus {$expectedDataType}.");
            $this->assertSame($nullable ? 'YES' : 'NO', (string) $meta->is_nullable, "due_type_cash_accounts.{$column}: nullability tidak sesuai.");

            $actualDefault = $meta->column_default === null ? null : trim((string) $meta->column_default, "'");
            $this->assertSame($default, $actualDefault, "due_type_cash_accounts.{$column}: default tidak sesuai.");

            $extra = strtolower((string) $meta->extra);
            if ($column === 'id') {
                $this->assertStringContainsString('auto_increment', $extra, 'due_type_cash_accounts.id harus AUTO_INCREMENT.');
            } else {
                $this->assertStringNotContainsString('auto_increment', $extra, "due_type_cash_accounts.{$column} tidak boleh AUTO_INCREMENT.");
            }
        }
    }

    /**
     * Kebijakan timestamp (MIGRATION_STRATEGY §4): due_types memakai
     * `created_at`/`updated_at` TIMESTAMP nullable TANPA default database dan
     * TANPA ON UPDATE CURRENT_TIMESTAMP — Eloquent yang mengelola nilai
     * (keputusan standar Laravel pada Phase 1A; disengaja berbeda dari DDL
     * baseline v1.5, bukan perubahan SQL sumber). Ketiga tabel target tidak
     * memiliki kolom `updated_at`, dan `created_at` TIMESTAMP nullable
     * DEFAULT CURRENT_TIMESTAMP (sesuai baseline) tanpa ON UPDATE
     * CURRENT_TIMESTAMP.
     */
    public function test_timestamps_follow_migration_policy(): void
    {
        $dueTypeColumns = $this->columnsByTable('due_types');

        foreach (['created_at', 'updated_at'] as $column) {
            $meta = $dueTypeColumns[$column];

            $this->assertSame('timestamp', strtolower((string) $meta->column_type), "due_types.{$column} harus TIMESTAMP.");
            $this->assertSame('YES', (string) $meta->is_nullable, "due_types.{$column} harus nullable (kebijakan §4).");
            $this->assertNull($meta->column_default, "due_types.{$column} tidak boleh punya default database (kebijakan §4).");
            $this->assertStringNotContainsString('on update', strtolower((string) $meta->extra), "due_types.{$column} tidak boleh ON UPDATE CURRENT_TIMESTAMP.");
        }

        foreach (['due_type_rt_targets', 'due_type_household_targets', 'due_type_cash_accounts'] as $table) {
            $columns = $this->columnsByTable($table);

            $this->assertArrayNotHasKey('updated_at', $columns, "{$table} tidak boleh memiliki kolom updated_at (baseline).");

            $meta = $columns['created_at'];

            $this->assertSame('timestamp', strtolower((string) $meta->column_type), "{$table}.created_at harus TIMESTAMP.");
            $this->assertSame('YES', (string) $meta->is_nullable, "{$table}.created_at harus nullable (baseline).");
            $this->assertSame('CURRENT_TIMESTAMP', (string) $meta->column_default, "{$table}.created_at harus default CURRENT_TIMESTAMP (baseline).");
            $this->assertStringNotContainsString('on update', strtolower((string) $meta->extra), "{$table}.created_at tidak boleh ON UPDATE CURRENT_TIMESTAMP.");
        }
    }

    public function test_primary_keys_are_single_bigint_unsigned_auto_increment_id(): void
    {
        foreach (['due_types', 'due_type_rt_targets', 'due_type_household_targets', 'due_type_cash_accounts'] as $table) {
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

    public function test_due_types_indexes_match_schema_without_extra_business_indexes(): void
    {
        // Unique baseline persis satu.
        $this->assertSame(
            ['uq_due_types_rw_code' => ['rw_id', 'code']],
            $this->indexesByTable('due_types', unique: true),
            'Unique index due_types tidak sesuai baseline.'
        );

        // Index non-unique: idx_due_types_active wajib ada; index lain yang
        // muncul harus index pendukung FK (kolom pertama = kolom FK), bukan
        // index bisnis tambahan. Nama index otomatis MySQL tidak diasumsikan.
        $fkColumns = ['rw_id', 'created_by'];
        $actual = $this->indexesByTable('due_types', unique: false);

        $this->assertArrayHasKey('idx_due_types_active', $actual, 'Index idx_due_types_active tidak ditemukan.');
        $this->assertSame(['rw_id', 'is_active', 'billing_type'], $actual['idx_due_types_active'], 'Kolom index idx_due_types_active tidak sesuai baseline.');

        foreach ($actual as $name => $columns) {
            if ($name === 'idx_due_types_active') {
                continue;
            }

            $this->assertContains(
                $columns[0],
                $fkColumns,
                "Index tambahan {$name} harus index pendukung FK (kolom pertama harus salah satu dari rw_id/created_by)."
            );
        }
    }

    public function test_due_type_target_tables_indexes_match_schema_without_extra_business_indexes(): void
    {
        $this->assertSame(
            ['uq_due_type_rt_target' => ['due_type_id', 'rt_id']],
            $this->indexesByTable('due_type_rt_targets', unique: true),
            'Unique index due_type_rt_targets tidak sesuai baseline.'
        );
        $this->assertSame(
            ['uq_due_type_household_target' => ['due_type_id', 'household_id']],
            $this->indexesByTable('due_type_household_targets', unique: true),
            'Unique index due_type_household_targets tidak sesuai baseline.'
        );

        // Baseline tanpa index bisnis pada kedua tabel ini; index non-unique
        // yang muncul harus index pendukung FK (kolom pertama = kolom FK) —
        // nama otomatis MySQL tidak diasumsikan.
        foreach ([
            'due_type_rt_targets' => ['due_type_id', 'rt_id'],
            'due_type_household_targets' => ['due_type_id', 'household_id'],
        ] as $table => $fkColumns) {
            $actual = $this->indexesByTable($table, unique: false);

            $this->assertNotEmpty($actual, "Index pendukung FK {$table} tidak ditemukan.");

            foreach ($actual as $name => $columns) {
                $this->assertContains(
                    $columns[0],
                    $fkColumns,
                    "Index {$name} pada {$table} harus index pendukung FK (kolom pertama harus salah satu dari due_type_id/kolom sasaran)."
                );
            }
        }
    }

    public function test_due_type_cash_accounts_indexes_match_schema_without_extra_business_indexes(): void
    {
        // Unique baseline persis satu.
        $this->assertSame(
            ['uq_due_type_cash_account' => ['due_type_id', 'cash_account_id']],
            $this->indexesByTable('due_type_cash_accounts', unique: true),
            'Unique index due_type_cash_accounts tidak sesuai baseline.'
        );

        // Index non-unique: idx_due_type_cash_default wajib ada; index lain
        // yang muncul harus index pendukung FK (kolom pertama = kolom FK).
        // Tidak ada unique constraint pembatas jumlah is_default = 1 karena
        // tidak tercantum dalam baseline.
        $fkColumns = ['due_type_id', 'cash_account_id'];
        $actual = $this->indexesByTable('due_type_cash_accounts', unique: false);

        $this->assertArrayHasKey('idx_due_type_cash_default', $actual, 'Index idx_due_type_cash_default tidak ditemukan.');
        $this->assertSame(['due_type_id', 'is_default'], $actual['idx_due_type_cash_default'], 'Kolom index idx_due_type_cash_default tidak sesuai baseline.');

        foreach ($actual as $name => $columns) {
            if ($name === 'idx_due_type_cash_default') {
                continue;
            }

            $this->assertContains(
                $columns[0],
                $fkColumns,
                "Index tambahan {$name} harus index pendukung FK (kolom pertama harus salah satu dari due_type_id/cash_account_id)."
            );
        }
    }

    public function test_due_types_foreign_keys_match_schema_with_expected_delete_rules(): void
    {
        $expected = [
            'fk_due_types_rw' => ['rw_id', 'rws', 'id', 'RESTRICT'],
            'fk_due_types_creator' => ['created_by', 'users', 'id', 'SET NULL'],
        ];

        foreach ($expected as $name => [$column, $refTable, $refColumn, $deleteRule]) {
            $row = $this->findForeignKey($name);

            $this->assertNotNull($row, "Foreign key {$name} tidak ditemukan.");
            $this->assertSame('due_types', (string) $row->table_name, $name);
            $this->assertSame($column, (string) $row->column_name, $name);
            $this->assertSame($refTable, (string) $row->referenced_table_name, $name);
            $this->assertSame($refColumn, (string) $row->referenced_column_name, $name);
            $this->assertSame($deleteRule, (string) $row->delete_rule, "Aturan ON DELETE {$name} harus {$deleteRule}.");
        }

        // Tidak ada FK baseline tambahan.
        $fks = $this->normalizeRows(DB::select(
            'SELECT DISTINCT constraint_name FROM information_schema.key_column_usage WHERE table_schema = DATABASE() AND table_name = ? AND referenced_table_name IS NOT NULL',
            ['due_types']
        ));
        $fkNames = array_map(static fn (object $row): string => (string) $row->constraint_name, $fks);

        $this->assertEqualsCanonicalizing(array_keys($expected), $fkNames, 'due_types harus tepat memiliki dua FK baseline.');
    }

    public function test_due_type_rt_targets_foreign_keys_match_schema_with_expected_delete_rules(): void
    {
        $expected = [
            'fk_due_type_rt_due_type' => ['due_type_id', 'due_types', 'id', 'RESTRICT'],
            'fk_due_type_rt_rt' => ['rt_id', 'rts', 'id', 'RESTRICT'],
        ];

        foreach ($expected as $name => [$column, $refTable, $refColumn, $deleteRule]) {
            $row = $this->findForeignKey($name);

            $this->assertNotNull($row, "Foreign key {$name} tidak ditemukan.");
            $this->assertSame('due_type_rt_targets', (string) $row->table_name, $name);
            $this->assertSame($column, (string) $row->column_name, $name);
            $this->assertSame($refTable, (string) $row->referenced_table_name, $name);
            $this->assertSame($refColumn, (string) $row->referenced_column_name, $name);
            $this->assertSame($deleteRule, (string) $row->delete_rule, "Aturan ON DELETE {$name} harus {$deleteRule}.");
        }

        // Tidak ada FK baseline tambahan.
        $fks = $this->normalizeRows(DB::select(
            'SELECT DISTINCT constraint_name FROM information_schema.key_column_usage WHERE table_schema = DATABASE() AND table_name = ? AND referenced_table_name IS NOT NULL',
            ['due_type_rt_targets']
        ));
        $fkNames = array_map(static fn (object $row): string => (string) $row->constraint_name, $fks);

        $this->assertEqualsCanonicalizing(array_keys($expected), $fkNames, 'due_type_rt_targets harus tepat memiliki dua FK baseline.');
    }

    public function test_due_type_household_targets_foreign_keys_match_schema_with_expected_delete_rules(): void
    {
        $expected = [
            'fk_due_type_household_due_type' => ['due_type_id', 'due_types', 'id', 'RESTRICT'],
            'fk_due_type_household_household' => ['household_id', 'households', 'id', 'RESTRICT'],
        ];

        foreach ($expected as $name => [$column, $refTable, $refColumn, $deleteRule]) {
            $row = $this->findForeignKey($name);

            $this->assertNotNull($row, "Foreign key {$name} tidak ditemukan.");
            $this->assertSame('due_type_household_targets', (string) $row->table_name, $name);
            $this->assertSame($column, (string) $row->column_name, $name);
            $this->assertSame($refTable, (string) $row->referenced_table_name, $name);
            $this->assertSame($refColumn, (string) $row->referenced_column_name, $name);
            $this->assertSame($deleteRule, (string) $row->delete_rule, "Aturan ON DELETE {$name} harus {$deleteRule}.");
        }

        // Tidak ada FK baseline tambahan.
        $fks = $this->normalizeRows(DB::select(
            'SELECT DISTINCT constraint_name FROM information_schema.key_column_usage WHERE table_schema = DATABASE() AND table_name = ? AND referenced_table_name IS NOT NULL',
            ['due_type_household_targets']
        ));
        $fkNames = array_map(static fn (object $row): string => (string) $row->constraint_name, $fks);

        $this->assertEqualsCanonicalizing(array_keys($expected), $fkNames, 'due_type_household_targets harus tepat memiliki dua FK baseline.');
    }

    public function test_due_type_cash_accounts_foreign_keys_match_schema_with_expected_delete_rules(): void
    {
        $expected = [
            'fk_due_type_cash_due_type' => ['due_type_id', 'due_types', 'id', 'RESTRICT'],
            'fk_due_type_cash_account' => ['cash_account_id', 'cash_accounts', 'id', 'RESTRICT'],
        ];

        foreach ($expected as $name => [$column, $refTable, $refColumn, $deleteRule]) {
            $row = $this->findForeignKey($name);

            $this->assertNotNull($row, "Foreign key {$name} tidak ditemukan.");
            $this->assertSame('due_type_cash_accounts', (string) $row->table_name, $name);
            $this->assertSame($column, (string) $row->column_name, $name);
            $this->assertSame($refTable, (string) $row->referenced_table_name, $name);
            $this->assertSame($refColumn, (string) $row->referenced_column_name, $name);
            $this->assertSame($deleteRule, (string) $row->delete_rule, "Aturan ON DELETE {$name} harus {$deleteRule}.");
        }

        // Tidak ada FK baseline tambahan.
        $fks = $this->normalizeRows(DB::select(
            'SELECT DISTINCT constraint_name FROM information_schema.key_column_usage WHERE table_schema = DATABASE() AND table_name = ? AND referenced_table_name IS NOT NULL',
            ['due_type_cash_accounts']
        ));
        $fkNames = array_map(static fn (object $row): string => (string) $row->constraint_name, $fks);

        $this->assertEqualsCanonicalizing(array_keys($expected), $fkNames, 'due_type_cash_accounts harus tepat memiliki dua FK baseline.');
    }

    public function test_foreign_key_columns_have_supporting_indexes_by_first_column(): void
    {
        // Index pendukung dicek berdasarkan posisi kolom pertama (seq_in_index = 1),
        // TANPA mengasumsikan nama index otomatis buatan MySQL.
        $expected = [
            'due_types' => ['rw_id', 'created_by'],
            'due_type_rt_targets' => ['due_type_id', 'rt_id'],
            'due_type_household_targets' => ['due_type_id', 'household_id'],
            'due_type_cash_accounts' => ['due_type_id', 'cash_account_id'],
        ];

        foreach ($expected as $table => $columns) {
            foreach ($columns as $column) {
                $supportingIndexes = $this->normalizeRows(DB::select(
                    'SELECT DISTINCT index_name FROM information_schema.statistics WHERE table_schema = DATABASE() AND table_name = ? AND column_name = ? AND seq_in_index = 1 AND index_name <> ?',
                    [$table, $column, 'PRIMARY']
                ));

                $this->assertNotEmpty($supportingIndexes, "Index pendukung tidak ditemukan pada kolom {$table}.{$column} (posisi pertama).");
            }
        }
    }

    public function test_check_constraints_exist_on_due_types_with_baseline_expressions(): void
    {
        $rows = $this->normalizeRows(DB::select(
            'SELECT tc.table_name, tc.constraint_name, cc.check_clause
               FROM information_schema.table_constraints tc
               JOIN information_schema.check_constraints cc
                 ON cc.constraint_schema = tc.constraint_schema AND cc.constraint_name = tc.constraint_name
              WHERE tc.table_schema = DATABASE() AND tc.constraint_type = ? AND tc.table_name IN (?, ?, ?, ?)',
            ['CHECK', 'due_types', 'due_type_rt_targets', 'due_type_household_targets', 'due_type_cash_accounts']
        ));

        $byTable = [];
        foreach ($rows as $row) {
            // Normalisasi ekspresi MySQL: buang backtick, backslash escape,
            // introducer charset `_utf8mb4`, lowercased, spasi diringkas.
            $clause = str_replace(['`', '\\', '_utf8mb4'], '', (string) $row->check_clause);
            $byTable[(string) $row->table_name][(string) $row->constraint_name] = strtolower(preg_replace('/\s+/', ' ', $clause));
        }

        // Kelima CHECK baseline terpasang pada due_types.
        foreach (['chk_due_types_billing', 'chk_due_types_frequency', 'chk_due_types_target', 'chk_due_types_due_day', 'chk_due_types_advance'] as $name) {
            $this->assertArrayHasKey($name, $byTable['due_types'] ?? [], "CHECK {$name} tidak ditemukan pada due_types.");
        }

        $billing = $byTable['due_types']['chk_due_types_billing'];
        $this->assertStringContainsString('billing_type', $billing, 'chk_due_types_billing harus menyebut billing_type.');
        foreach (['recurring', 'incidental'] as $value) {
            $this->assertStringContainsString("'{$value}'", $billing, "chk_due_types_billing harus memuat nilai {$value}.");
        }

        $frequency = $byTable['due_types']['chk_due_types_frequency'];
        $this->assertStringContainsString('frequency', $frequency, 'chk_due_types_frequency harus menyebut frequency.');
        foreach (['monthly', 'once'] as $value) {
            $this->assertStringContainsString("'{$value}'", $frequency, "chk_due_types_frequency harus memuat nilai {$value}.");
        }

        $target = $byTable['due_types']['chk_due_types_target'];
        $this->assertStringContainsString('target_mode', $target, 'chk_due_types_target harus menyebut target_mode.');
        foreach (['all_active', 'selected_rts', 'selected_households'] as $value) {
            $this->assertStringContainsString("'{$value}'", $target, "chk_due_types_target harus memuat nilai {$value}.");
        }

        $dueDay = $byTable['due_types']['chk_due_types_due_day'];
        $this->assertStringContainsString('due_day is null', $dueDay, 'chk_due_types_due_day harus memuat due_day IS NULL.');
        $this->assertStringContainsString('due_day between 1 and 31', $dueDay, 'chk_due_types_due_day harus memuat rentang 1-31.');

        $advance = $byTable['due_types']['chk_due_types_advance'];
        $this->assertStringContainsString('max_advance_months <= 3', $advance, 'chk_due_types_advance harus memuat max_advance_months <= 3.');

        // Ketiga tabel target tidak memiliki CHECK constraint baseline.
        foreach (['due_type_rt_targets', 'due_type_household_targets', 'due_type_cash_accounts'] as $table) {
            $this->assertEmpty($byTable[$table] ?? [], "{$table} tidak boleh memiliki CHECK constraint di luar baseline (baseline: tidak ada).");
        }
    }

    public function test_no_additional_check_constraints_beyond_baseline(): void
    {
        $rows = $this->normalizeRows(DB::select(
            'SELECT table_name, constraint_name FROM information_schema.table_constraints WHERE table_schema = DATABASE() AND constraint_type = ? AND table_name IN (?, ?, ?, ?)',
            ['CHECK', 'due_types', 'due_type_rt_targets', 'due_type_household_targets', 'due_type_cash_accounts']
        ));

        $byTable = [];
        foreach ($rows as $row) {
            $byTable[(string) $row->table_name][] = (string) $row->constraint_name;
        }

        $this->assertEqualsCanonicalizing(
            ['chk_due_types_billing', 'chk_due_types_frequency', 'chk_due_types_target', 'chk_due_types_due_day', 'chk_due_types_advance'],
            $byTable['due_types'] ?? [],
            'due_types tidak boleh memiliki CHECK constraint tambahan di luar baseline.'
        );

        foreach (['due_type_rt_targets', 'due_type_household_targets', 'due_type_cash_accounts'] as $table) {
            $this->assertSame([], $byTable[$table] ?? [], "{$table} tidak boleh memiliki CHECK constraint tambahan di luar baseline.");
        }
    }

    public function test_tables_use_innodb_and_utf8mb4_unicode_ci(): void
    {
        foreach (['due_types', 'due_type_rt_targets', 'due_type_household_targets', 'due_type_cash_accounts'] as $table) {
            $raw = DB::selectOne('SELECT engine, table_collation FROM information_schema.tables WHERE table_schema = DATABASE() AND table_name = ?', [$table]);
            $row = $raw === null ? null : $this->normalizeRow($raw);

            $this->assertNotNull($row, "Metadata tabel {$table} tidak ditemukan.");
            $this->assertSame('InnoDB', (string) $row->engine, "{$table} harus InnoDB.");
            $this->assertSame('utf8mb4_unicode_ci', (string) $row->table_collation, "{$table} harus utf8mb4_unicode_ci.");
        }
    }
}
