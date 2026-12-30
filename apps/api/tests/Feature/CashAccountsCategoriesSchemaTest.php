<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\Support\InspectsMySqlSchema;
use Tests\TestCase;

/**
 * Phase 1A.4a — verifikasi STRUKTUR database tabel `cash_accounts` dan
 * `cash_categories`: kolom & metadata lengkap (tipe, panjang, unsigned,
 * nullability, default), primary key, unique/index baseline, FK beserta
 * index pendukungnya, CHECK constraint baseline, engine/collation, dan
 * kebijakan timestamp §4 (created_at/updated_at TIMESTAMP nullable tanpa
 * default database — Eloquent yang mengelola; disengaja berbeda dari DDL
 * baseline v1.5).
 *
 * Inspeksi memakai metadata information_schema (bukan hanya Schema::hasTable()).
 * Berjalan di MySQL (rt_rw_digital_test) lewat RefreshDatabase + preflight
 * safety guard (TestDatabaseSafetyGuard berjalan SEBELUM RefreshDatabase).
 */
class CashAccountsCategoriesSchemaTest extends TestCase
{
    use InspectsMySqlSchema;
    use RefreshDatabase;

    public function test_cash_tests_run_against_mysql_test_database(): void
    {
        $this->assertSame('mysql', DB::connection()->getDriverName());
        $this->assertSame('rt_rw_digital_test', DB::connection()->getDatabaseName());
        $this->assertSame('rt_rw_digital_test', (string) DB::selectOne('SELECT DATABASE() AS db')->db);
    }

    public function test_cash_tables_exist_and_later_group_tables_are_not_created(): void
    {
        $this->assertTrue(Schema::hasTable('cash_accounts'), 'Tabel cash_accounts harus tersedia.');
        $this->assertTrue(Schema::hasTable('cash_categories'), 'Tabel cash_categories harus tersedia.');

        // Phase 1A.4b menambahkan empat tabel due_types; assertion "belum
        // dibuat" untuk tabel-tabel tersebut diperbarui menjadi tersedia.
        // Phase 1A.4c menambahkan tiga tabel cash transfers & entries;
        // assertion "belum dibuat" untuk tabel-tabel tersebut diperbarui
        // menjadi tersedia. Phase 1A.5a menambahkan `dues` (grup 06); lima
        // tabel lain grup 06 belum tersedia pada subfase ini (rencana
        // Phase 1A.5b-1A.5d).
        $this->assertTrue(Schema::hasTable('due_types'), 'Tabel due_types harus tersedia mulai Phase 1A.4b.');
        $this->assertTrue(Schema::hasTable('due_type_rt_targets'), 'Tabel due_type_rt_targets harus tersedia mulai Phase 1A.4b.');
        $this->assertTrue(Schema::hasTable('due_type_household_targets'), 'Tabel due_type_household_targets harus tersedia mulai Phase 1A.4b.');
        $this->assertTrue(Schema::hasTable('due_type_cash_accounts'), 'Tabel due_type_cash_accounts harus tersedia mulai Phase 1A.4b.');
        $this->assertTrue(Schema::hasTable('cash_transfers'), 'Tabel cash_transfers harus tersedia mulai Phase 1A.4c.');
        $this->assertTrue(Schema::hasTable('cash_entries'), 'Tabel cash_entries harus tersedia mulai Phase 1A.4c.');
        $this->assertTrue(Schema::hasTable('cash_transfer_logs'), 'Tabel cash_transfer_logs harus tersedia mulai Phase 1A.4c.');
        // Phase 1A.4d menambahkan tiga tabel cash period closings & reports;
        // assertion "belum dibuat" untuk tabel-tabel tersebut diperbarui
        // menjadi tersedia. Phase 1A.5a menambahkan tabel dues (grup 06);
        // lima tabel grup 06 lainnya belum tersedia pada subfase ini.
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

    public function test_cash_accounts_column_list_matches_schema_v15_exactly_and_in_order(): void
    {
        $expected = [
            'id',
            'rw_id',
            'scope_type',
            'rt_id',
            'account_code',
            'account_name',
            'account_kind',
            'is_active',
            'created_by',
            'created_at',
            'updated_at',
        ];

        $this->assertSame($expected, $this->columnNames('cash_accounts'), 'Kolom tabel cash_accounts tidak sesuai baseline.');
    }

    public function test_cash_categories_column_list_matches_schema_v15_exactly_and_in_order(): void
    {
        // Jumlah kolom yang benar adalah 10 (termasuk id, created_at, updated_at).
        $expected = [
            'id',
            'rw_id',
            'cash_account_id',
            'category_type',
            'category_code',
            'name',
            'is_active',
            'sort_order',
            'created_at',
            'updated_at',
        ];

        $this->assertSame($expected, $this->columnNames('cash_categories'), 'Kolom tabel cash_categories tidak sesuai baseline.');
    }

    /**
     * Metadata LENGKAP seluruh kolom tabel cash_accounts.
     *
     * Format entri: kolom => [column_type, nullable, default].
     */
    public function test_cash_accounts_full_column_metadata_matches_specification(): void
    {
        $expected = [
            'id' => ['bigint unsigned', false, null],
            'rw_id' => ['bigint unsigned', false, null],
            'scope_type' => ['varchar(10)', false, null],
            'rt_id' => ['bigint unsigned', true, null],
            'account_code' => ['varchar(30)', false, null],
            'account_name' => ['varchar(120)', false, null],
            'account_kind' => ['varchar(20)', false, 'cash'],
            'is_active' => ['tinyint(1)', false, '1'],
            'created_by' => ['bigint unsigned', true, null],
            // Kebijakan timestamp §4: TIMESTAMP nullable TANPA default database.
            'created_at' => ['timestamp', true, null],
            'updated_at' => ['timestamp', true, null],
        ];

        $actual = $this->columnsByTable('cash_accounts');

        $this->assertSame(array_keys($expected), array_keys($actual), 'Daftar/urutan kolom cash_accounts tidak sesuai baseline.');

        foreach ($expected as $column => [$columnType, $nullable, $default]) {
            $meta = $actual[$column];

            $this->assertSame($columnType, strtolower((string) $meta->column_type), "cash_accounts.{$column}: column_type harus {$columnType}.");
            $expectedDataType = preg_split('/[\s(]/', $columnType)[0];
            $this->assertSame($expectedDataType, strtolower((string) $meta->data_type), "cash_accounts.{$column}: data_type harus {$expectedDataType}.");
            $this->assertSame($nullable ? 'YES' : 'NO', (string) $meta->is_nullable, "cash_accounts.{$column}: nullability tidak sesuai.");

            $actualDefault = $meta->column_default === null ? null : trim((string) $meta->column_default, "'");
            $this->assertSame($default, $actualDefault, "cash_accounts.{$column}: default tidak sesuai.");

            $extra = strtolower((string) $meta->extra);
            if ($column === 'id') {
                $this->assertStringContainsString('auto_increment', $extra, 'cash_accounts.id harus AUTO_INCREMENT.');
            } else {
                $this->assertStringNotContainsString('auto_increment', $extra, "cash_accounts.{$column} tidak boleh AUTO_INCREMENT.");
            }
        }
    }

    /**
     * Metadata LENGKAP seluruh kolom tabel cash_categories (10 kolom).
     *
     * Format entri: kolom => [column_type, nullable, default].
     */
    public function test_cash_categories_full_column_metadata_matches_specification(): void
    {
        $expected = [
            'id' => ['bigint unsigned', false, null],
            'rw_id' => ['bigint unsigned', false, null],
            'cash_account_id' => ['bigint unsigned', true, null],
            'category_type' => ['varchar(12)', false, null],
            'category_code' => ['varchar(30)', true, null],
            'name' => ['varchar(120)', false, null],
            'is_active' => ['tinyint(1)', false, '1'],
            'sort_order' => ['smallint', false, '0'],
            // Kebijakan timestamp §4: TIMESTAMP nullable TANPA default database.
            'created_at' => ['timestamp', true, null],
            'updated_at' => ['timestamp', true, null],
        ];

        $actual = $this->columnsByTable('cash_categories');

        $this->assertSame(array_keys($expected), array_keys($actual), 'Daftar/urutan kolom cash_categories tidak sesuai baseline.');

        foreach ($expected as $column => [$columnType, $nullable, $default]) {
            $meta = $actual[$column];

            $this->assertSame($columnType, strtolower((string) $meta->column_type), "cash_categories.{$column}: column_type harus {$columnType}.");
            $expectedDataType = preg_split('/[\s(]/', $columnType)[0];
            $this->assertSame($expectedDataType, strtolower((string) $meta->data_type), "cash_categories.{$column}: data_type harus {$expectedDataType}.");
            $this->assertSame($nullable ? 'YES' : 'NO', (string) $meta->is_nullable, "cash_categories.{$column}: nullability tidak sesuai.");

            $actualDefault = $meta->column_default === null ? null : trim((string) $meta->column_default, "'");
            $this->assertSame($default, $actualDefault, "cash_categories.{$column}: default tidak sesuai.");

            $extra = strtolower((string) $meta->extra);
            if ($column === 'id') {
                $this->assertStringContainsString('auto_increment', $extra, 'cash_categories.id harus AUTO_INCREMENT.');
            } else {
                $this->assertStringNotContainsString('auto_increment', $extra, "cash_categories.{$column} tidak boleh AUTO_INCREMENT.");
            }
        }
    }

    /**
     * Kebijakan timestamp (MIGRATION_STRATEGY §4): kedua tabel memakai
     * `created_at`/`updated_at` TIMESTAMP nullable TANPA default database dan
     * TANPA ON UPDATE CURRENT_TIMESTAMP — Eloquent yang mengelola nilai
     * (keputusan standar Laravel pada Phase 1A.2/1A.3c; disengaja berbeda
     * dari DDL baseline v1.5, bukan perubahan SQL sumber).
     */
    public function test_timestamps_are_nullable_timestamps_without_database_defaults(): void
    {
        foreach (['cash_accounts', 'cash_categories'] as $table) {
            $columns = $this->columnsByTable($table);

            foreach (['created_at', 'updated_at'] as $column) {
                $meta = $columns[$column];

                $this->assertSame('timestamp', strtolower((string) $meta->column_type), "{$table}.{$column} harus TIMESTAMP.");
                $this->assertSame('YES', (string) $meta->is_nullable, "{$table}.{$column} harus nullable (kebijakan §4).");
                $this->assertNull($meta->column_default, "{$table}.{$column} tidak boleh punya default database (kebijakan §4).");
                $this->assertStringNotContainsString('on update', strtolower((string) $meta->extra), "{$table}.{$column} tidak boleh ON UPDATE CURRENT_TIMESTAMP.");
            }
        }
    }

    public function test_primary_keys_are_single_bigint_unsigned_auto_increment_id(): void
    {
        foreach (['cash_accounts', 'cash_categories'] as $table) {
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

    public function test_cash_accounts_indexes_match_schema_without_extra_business_indexes(): void
    {
        // Unique baseline persis satu.
        $this->assertSame(
            ['uq_cash_accounts_code' => ['rw_id', 'account_code']],
            $this->indexesByTable('cash_accounts', unique: true),
            'Unique index cash_accounts tidak sesuai baseline.'
        );

        // Index non-unique: idx_cash_accounts_scope wajib ada; index lain yang
        // muncul harus index pendukung FK (kolom pertama = kolom FK), bukan
        // index bisnis tambahan. Nama index otomatis MySQL tidak diasumsikan.
        $fkColumns = ['rw_id', 'rt_id', 'created_by'];
        $actual = $this->indexesByTable('cash_accounts', unique: false);

        $this->assertArrayHasKey('idx_cash_accounts_scope', $actual, 'Index idx_cash_accounts_scope tidak ditemukan.');
        $this->assertSame(['rw_id', 'scope_type', 'rt_id', 'is_active'], $actual['idx_cash_accounts_scope'], 'Kolom index idx_cash_accounts_scope tidak sesuai baseline.');

        foreach ($actual as $name => $columns) {
            if ($name === 'idx_cash_accounts_scope') {
                continue;
            }

            $this->assertContains(
                $columns[0],
                $fkColumns,
                "Index tambahan {$name} harus index pendukung FK (kolom pertama harus salah satu dari rw_id/rt_id/created_by)."
            );
        }
    }

    public function test_cash_categories_indexes_match_schema_without_extra_business_indexes(): void
    {
        // Unique baseline persis satu.
        $this->assertSame(
            ['uq_cash_categories_code' => ['rw_id', 'cash_account_id', 'category_code']],
            $this->indexesByTable('cash_categories', unique: true),
            'Unique index cash_categories tidak sesuai baseline.'
        );

        // Index non-unique: idx_cash_categories_type wajib ada; index lain yang
        // muncul harus index pendukung FK (kolom pertama = kolom FK).
        $fkColumns = ['rw_id', 'cash_account_id'];
        $actual = $this->indexesByTable('cash_categories', unique: false);

        $this->assertArrayHasKey('idx_cash_categories_type', $actual, 'Index idx_cash_categories_type tidak ditemukan.');
        $this->assertSame(['rw_id', 'category_type', 'is_active'], $actual['idx_cash_categories_type'], 'Kolom index idx_cash_categories_type tidak sesuai baseline.');

        foreach ($actual as $name => $columns) {
            if ($name === 'idx_cash_categories_type') {
                continue;
            }

            $this->assertContains(
                $columns[0],
                $fkColumns,
                "Index tambahan {$name} harus index pendukung FK (kolom pertama harus rw_id atau cash_account_id)."
            );
        }
    }

    public function test_cash_accounts_foreign_keys_match_schema_with_expected_delete_rules(): void
    {
        $expected = [
            'fk_cash_accounts_rw' => ['rw_id', 'rws', 'id', 'RESTRICT'],
            'fk_cash_accounts_rt' => ['rt_id', 'rts', 'id', 'RESTRICT'],
            'fk_cash_accounts_creator' => ['created_by', 'users', 'id', 'SET NULL'],
        ];

        foreach ($expected as $name => [$column, $refTable, $refColumn, $deleteRule]) {
            $row = $this->findForeignKey($name);

            $this->assertNotNull($row, "Foreign key {$name} tidak ditemukan.");
            $this->assertSame('cash_accounts', (string) $row->table_name, $name);
            $this->assertSame($column, (string) $row->column_name, $name);
            $this->assertSame($refTable, (string) $row->referenced_table_name, $name);
            $this->assertSame($refColumn, (string) $row->referenced_column_name, $name);
            $this->assertSame($deleteRule, (string) $row->delete_rule, "Aturan ON DELETE {$name} harus {$deleteRule}.");
        }

        // Tidak ada FK baseline tambahan.
        $fks = $this->normalizeRows(DB::select(
            'SELECT DISTINCT constraint_name FROM information_schema.key_column_usage WHERE table_schema = DATABASE() AND table_name = ? AND referenced_table_name IS NOT NULL',
            ['cash_accounts']
        ));
        $fkNames = array_map(static fn (object $row): string => (string) $row->constraint_name, $fks);

        $this->assertEqualsCanonicalizing(array_keys($expected), $fkNames, 'cash_accounts harus tepat memiliki tiga FK baseline.');
    }

    public function test_cash_categories_foreign_keys_match_schema_with_expected_delete_rules(): void
    {
        $expected = [
            'fk_cash_categories_rw' => ['rw_id', 'rws', 'id', 'RESTRICT'],
            'fk_cash_categories_account' => ['cash_account_id', 'cash_accounts', 'id', 'RESTRICT'],
        ];

        foreach ($expected as $name => [$column, $refTable, $refColumn, $deleteRule]) {
            $row = $this->findForeignKey($name);

            $this->assertNotNull($row, "Foreign key {$name} tidak ditemukan.");
            $this->assertSame('cash_categories', (string) $row->table_name, $name);
            $this->assertSame($column, (string) $row->column_name, $name);
            $this->assertSame($refTable, (string) $row->referenced_table_name, $name);
            $this->assertSame($refColumn, (string) $row->referenced_column_name, $name);
            $this->assertSame($deleteRule, (string) $row->delete_rule, "Aturan ON DELETE {$name} harus {$deleteRule}.");
        }

        // Tidak ada FK baseline tambahan.
        $fks = $this->normalizeRows(DB::select(
            'SELECT DISTINCT constraint_name FROM information_schema.key_column_usage WHERE table_schema = DATABASE() AND table_name = ? AND referenced_table_name IS NOT NULL',
            ['cash_categories']
        ));
        $fkNames = array_map(static fn (object $row): string => (string) $row->constraint_name, $fks);

        $this->assertEqualsCanonicalizing(array_keys($expected), $fkNames, 'cash_categories harus tepat memiliki dua FK baseline.');
    }

    public function test_foreign_key_columns_have_supporting_indexes_by_first_column(): void
    {
        // Index pendukung dicek berdasarkan posisi kolom pertama (seq_in_index = 1),
        // TANPA mengasumsikan nama index otomatis buatan MySQL.
        $expected = [
            'cash_accounts' => ['rw_id', 'rt_id', 'created_by'],
            'cash_categories' => ['rw_id', 'cash_account_id'],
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

    public function test_check_constraints_exist_on_correct_tables_with_baseline_expressions(): void
    {
        $rows = $this->normalizeRows(DB::select(
            'SELECT tc.table_name, tc.constraint_name, cc.check_clause
               FROM information_schema.table_constraints tc
               JOIN information_schema.check_constraints cc
                 ON cc.constraint_schema = tc.constraint_schema AND cc.constraint_name = tc.constraint_name
              WHERE tc.table_schema = DATABASE() AND tc.constraint_type = ? AND tc.table_name IN (?, ?)',
            ['CHECK', 'cash_accounts', 'cash_categories']
        ));

        $byTable = [];
        foreach ($rows as $row) {
            // Normalisasi ekspresi MySQL: buang backtick, backslash escape,
            // introducer charset `_utf8mb4`, lowercased, spasi diringkas.
            $clause = str_replace(['`', '\\', '_utf8mb4'], '', (string) $row->check_clause);
            $byTable[(string) $row->table_name][(string) $row->constraint_name] = strtolower(preg_replace('/\s+/', ' ', $clause));
        }

        // chk_cash_accounts_scope terpasang pada cash_accounts.
        $this->assertArrayHasKey('chk_cash_accounts_scope', $byTable['cash_accounts'] ?? [], 'CHECK chk_cash_accounts_scope tidak ditemukan pada cash_accounts.');
        $scopeClause = $byTable['cash_accounts']['chk_cash_accounts_scope'];
        $this->assertStringContainsString('scope_type', $scopeClause, 'chk_cash_accounts_scope harus menyebut scope_type.');
        $this->assertStringContainsString("'rw'", $scopeClause, 'chk_cash_accounts_scope harus memuat nilai rw.');
        $this->assertStringContainsString('rt_id is null', $scopeClause, 'chk_cash_accounts_scope harus memuat rt_id IS NULL untuk scope rw.');
        $this->assertStringContainsString("'rt'", $scopeClause, 'chk_cash_accounts_scope harus memuat nilai rt.');
        $this->assertStringContainsString('rt_id is not null', $scopeClause, 'chk_cash_accounts_scope harus memuat rt_id IS NOT NULL untuk scope rt.');

        // chk_cash_accounts_kind terpasang pada cash_accounts.
        $this->assertArrayHasKey('chk_cash_accounts_kind', $byTable['cash_accounts'] ?? [], 'CHECK chk_cash_accounts_kind tidak ditemukan pada cash_accounts.');
        $kindClause = $byTable['cash_accounts']['chk_cash_accounts_kind'];
        $this->assertStringContainsString('account_kind', $kindClause, 'chk_cash_accounts_kind harus menyebut account_kind.');
        foreach (['cash', 'bank', 'other'] as $value) {
            $this->assertStringContainsString("'{$value}'", $kindClause, "chk_cash_accounts_kind harus memuat nilai {$value}.");
        }

        // chk_cash_categories_type terpasang pada cash_categories.
        $this->assertArrayHasKey('chk_cash_categories_type', $byTable['cash_categories'] ?? [], 'CHECK chk_cash_categories_type tidak ditemukan pada cash_categories.');
        $typeClause = $byTable['cash_categories']['chk_cash_categories_type'];
        $this->assertStringContainsString('category_type', $typeClause, 'chk_cash_categories_type harus menyebut category_type.');
        foreach (['income', 'expense'] as $value) {
            $this->assertStringContainsString("'{$value}'", $typeClause, "chk_cash_categories_type harus memuat nilai {$value}.");
        }
    }

    public function test_no_additional_check_constraints_beyond_baseline(): void
    {
        $rows = $this->normalizeRows(DB::select(
            'SELECT table_name, constraint_name FROM information_schema.table_constraints WHERE table_schema = DATABASE() AND constraint_type = ? AND table_name IN (?, ?)',
            ['CHECK', 'cash_accounts', 'cash_categories']
        ));

        $byTable = [];
        foreach ($rows as $row) {
            $byTable[(string) $row->table_name][] = (string) $row->constraint_name;
        }

        $this->assertEqualsCanonicalizing(
            ['chk_cash_accounts_scope', 'chk_cash_accounts_kind'],
            $byTable['cash_accounts'] ?? [],
            'cash_accounts tidak boleh memiliki CHECK constraint tambahan di luar baseline.'
        );
        $this->assertEqualsCanonicalizing(
            ['chk_cash_categories_type'],
            $byTable['cash_categories'] ?? [],
            'cash_categories tidak boleh memiliki CHECK constraint tambahan di luar baseline.'
        );
    }

    public function test_tables_use_innodb_and_utf8mb4_unicode_ci(): void
    {
        foreach (['cash_accounts', 'cash_categories'] as $table) {
            $raw = DB::selectOne('SELECT engine, table_collation FROM information_schema.tables WHERE table_schema = DATABASE() AND table_name = ?', [$table]);
            $row = $raw === null ? null : $this->normalizeRow($raw);

            $this->assertNotNull($row, "Metadata tabel {$table} tidak ditemukan.");
            $this->assertSame('InnoDB', (string) $row->engine, "{$table} harus InnoDB.");
            $this->assertSame('utf8mb4_unicode_ci', (string) $row->table_collation, "{$table} harus utf8mb4_unicode_ci.");
        }
    }
}
