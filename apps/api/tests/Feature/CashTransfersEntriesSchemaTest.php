<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\Support\InspectsMySqlSchema;
use Tests\TestCase;

/**
 * Phase 1A.4c — verifikasi STRUKTUR database tabel `cash_transfers`,
 * `cash_entries`, dan `cash_transfer_logs`: kolom & metadata lengkap (tipe,
 * panjang, unsigned, nullability, default), primary key, unique/index
 * baseline, FK beserta ON DELETE rule (termasuk FK sirkular cash_transfers
 * ↔ cash_entries dan self-FK reversal cash_entries), CHECK constraint
 * baseline, engine/collation, dan kebijakan timestamp §4 (cash_transfers /
 * cash_entries: created_at/updated_at TIMESTAMP nullable tanpa default
 * database; cash_transfer_logs: created_at TIMESTAMP NOT NULL DEFAULT
 * CURRENT_TIMESTAMP tanpa updated_at).
 *
 * Inspeksi memakai metadata information_schema (bukan hanya Schema::hasTable()).
 * Berjalan di MySQL (rt_rw_digital_test) lewat RefreshDatabase + preflight
 * safety guard (TestDatabaseSafetyGuard berjalan SEBELUM RefreshDatabase).
 */
class CashTransfersEntriesSchemaTest extends TestCase
{
    use InspectsMySqlSchema;
    use RefreshDatabase;

    public function test_cash_transfer_tests_run_against_mysql_test_database(): void
    {
        $this->assertSame('mysql', DB::connection()->getDriverName());
        $this->assertSame('rt_rw_digital_test', DB::connection()->getDatabaseName());
        $this->assertSame('rt_rw_digital_test', (string) DB::selectOne('SELECT DATABASE() AS db')->db);
    }

    public function test_cash_transfer_tables_exist_and_later_phase_tables_are_not_created(): void
    {
        $this->assertTrue(Schema::hasTable('cash_transfers'), 'Tabel cash_transfers harus tersedia.');
        $this->assertTrue(Schema::hasTable('cash_entries'), 'Tabel cash_entries harus tersedia.');
        $this->assertTrue(Schema::hasTable('cash_transfer_logs'), 'Tabel cash_transfer_logs harus tersedia.');

        // Phase 1A.4d menambahkan tiga tabel cash period closings & reports
        // (sisa kelompok 05). Phase 1A.5a menambahkan tabel dues (grup 06);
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

    public function test_cash_transfers_column_list_matches_schema_v15_exactly_and_in_order(): void
    {
        $expected = [
            'id',
            'rw_id',
            'transfer_number',
            'source_cash_account_id',
            'destination_cash_account_id',
            'amount',
            'status',
            'transfer_date',
            'sent_at',
            'received_at',
            'created_by',
            'sent_by',
            'received_by',
            'source_entry_id',
            'destination_entry_id',
            'proof_file_id',
            'notes',
            'created_at',
            'updated_at',
        ];

        $this->assertSame($expected, $this->columnNames('cash_transfers'), 'Kolom tabel cash_transfers tidak sesuai baseline.');
    }

    public function test_cash_entries_column_list_matches_schema_v15_exactly_and_in_order(): void
    {
        $expected = [
            'id',
            'cash_account_id',
            'category_id',
            'transfer_id',
            'entry_number',
            'entry_date',
            'entry_type',
            'amount',
            'description',
            'source_type',
            'source_id',
            'status',
            'created_by',
            'approved_by',
            'approved_at',
            'posted_at',
            'reversal_of_id',
            'attachment_file_id',
            'created_at',
            'updated_at',
        ];

        $this->assertSame($expected, $this->columnNames('cash_entries'), 'Kolom tabel cash_entries tidak sesuai baseline.');
    }

    public function test_cash_transfer_logs_column_list_matches_schema_v15_exactly_and_in_order(): void
    {
        $expected = [
            'id',
            'cash_transfer_id',
            'actor_user_id',
            'from_status',
            'to_status',
            'note',
            'created_at',
        ];

        $this->assertSame($expected, $this->columnNames('cash_transfer_logs'), 'Kolom tabel cash_transfer_logs tidak sesuai baseline.');
    }

    /**
     * Metadata LENGKAP seluruh kolom tabel cash_transfers (19 kolom).
     *
     * Format entri: kolom => [column_type, nullable, default].
     */
    public function test_cash_transfers_full_column_metadata_matches_specification(): void
    {
        $expected = [
            'id' => ['bigint unsigned', false, null],
            'rw_id' => ['bigint unsigned', false, null],
            'transfer_number' => ['varchar(60)', false, null],
            'source_cash_account_id' => ['bigint unsigned', false, null],
            'destination_cash_account_id' => ['bigint unsigned', false, null],
            'amount' => ['bigint unsigned', false, null],
            'status' => ['varchar(20)', false, 'draft'],
            'transfer_date' => ['date', false, null],
            'sent_at' => ['datetime', true, null],
            'received_at' => ['datetime', true, null],
            'created_by' => ['bigint unsigned', false, null],
            'sent_by' => ['bigint unsigned', true, null],
            'received_by' => ['bigint unsigned', true, null],
            'source_entry_id' => ['bigint unsigned', true, null],
            'destination_entry_id' => ['bigint unsigned', true, null],
            'proof_file_id' => ['bigint unsigned', true, null],
            'notes' => ['text', true, null],
            // Kebijakan timestamp §4: TIMESTAMP nullable TANPA default database.
            'created_at' => ['timestamp', true, null],
            'updated_at' => ['timestamp', true, null],
        ];

        $this->assertColumnMetadata('cash_transfers', $expected);
    }

    /**
     * Metadata LENGKAP seluruh kolom tabel cash_entries (20 kolom).
     *
     * Format entri: kolom => [column_type, nullable, default].
     */
    public function test_cash_entries_full_column_metadata_matches_specification(): void
    {
        $expected = [
            'id' => ['bigint unsigned', false, null],
            'cash_account_id' => ['bigint unsigned', false, null],
            'category_id' => ['bigint unsigned', true, null],
            'transfer_id' => ['bigint unsigned', true, null],
            'entry_number' => ['varchar(60)', false, null],
            'entry_date' => ['date', false, null],
            // Baseline: NOT NULL TANPA default database.
            'entry_type' => ['varchar(20)', false, null],
            'amount' => ['bigint unsigned', false, null],
            'description' => ['text', true, null],
            'source_type' => ['varchar(50)', true, null],
            'source_id' => ['bigint unsigned', true, null],
            'status' => ['varchar(20)', false, 'draft'],
            'created_by' => ['bigint unsigned', false, null],
            'approved_by' => ['bigint unsigned', true, null],
            'approved_at' => ['datetime', true, null],
            'posted_at' => ['datetime', true, null],
            'reversal_of_id' => ['bigint unsigned', true, null],
            'attachment_file_id' => ['bigint unsigned', true, null],
            // Kebijakan timestamp §4: TIMESTAMP nullable TANPA default database.
            'created_at' => ['timestamp', true, null],
            'updated_at' => ['timestamp', true, null],
        ];

        $this->assertColumnMetadata('cash_entries', $expected);
    }

    /**
     * Metadata LENGKAP seluruh kolom tabel cash_transfer_logs (7 kolom).
     *
     * Format entri: kolom => [column_type, nullable, default].
     */
    public function test_cash_transfer_logs_full_column_metadata_matches_specification(): void
    {
        $expected = [
            'id' => ['bigint unsigned', false, null],
            'cash_transfer_id' => ['bigint unsigned', false, null],
            'actor_user_id' => ['bigint unsigned', true, null],
            'from_status' => ['varchar(20)', true, null],
            // Baseline: NOT NULL TANPA default database.
            'to_status' => ['varchar(20)', false, null],
            'note' => ['text', true, null],
            // §4: tabel tanpa updated_at → created_at DEFAULT CURRENT_TIMESTAMP.
            'created_at' => ['timestamp', false, 'CURRENT_TIMESTAMP'],
        ];

        $this->assertColumnMetadata('cash_transfer_logs', $expected);
    }

    /**
     * Helper bersama assert metadata kolom lengkap (column_type, data_type,
     * nullability, default, AUTO_INCREMENT hanya pada id) — mengikuti pola
     * CashAccountsCategoriesSchemaTest.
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
     * Kebijakan timestamp (MIGRATION_STRATEGY §4): cash_transfers dan
     * cash_entries memakai created_at/updated_at TIMESTAMP nullable TANPA
     * default database (Eloquent yang mengelola); cash_transfer_logs memakai
     * created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP (diisi
     * database) dan tidak memiliki kolom updated_at (baseline).
     */
    public function test_timestamps_follow_migration_strategy_policy(): void
    {
        foreach (['cash_transfers', 'cash_entries'] as $table) {
            $columns = $this->columnsByTable($table);

            foreach (['created_at', 'updated_at'] as $column) {
                $meta = $columns[$column];

                $this->assertSame('timestamp', strtolower((string) $meta->column_type), "{$table}.{$column} harus TIMESTAMP.");
                $this->assertSame('YES', (string) $meta->is_nullable, "{$table}.{$column} harus nullable (kebijakan §4).");
                $this->assertNull($meta->column_default, "{$table}.{$column} tidak boleh punya default database (kebijakan §4).");
                $this->assertStringNotContainsString('on update', strtolower((string) $meta->extra), "{$table}.{$column} tidak boleh ON UPDATE CURRENT_TIMESTAMP.");
            }
        }

        $logs = $this->columnsByTable('cash_transfer_logs');
        $meta = $logs['created_at'];

        $this->assertSame('timestamp', strtolower((string) $meta->column_type), 'cash_transfer_logs.created_at harus TIMESTAMP.');
        $this->assertSame('NO', (string) $meta->is_nullable, 'cash_transfer_logs.created_at harus NOT NULL (baseline).');
        $this->assertSame('CURRENT_TIMESTAMP', trim((string) $meta->column_default, "'"), 'cash_transfer_logs.created_at default harus CURRENT_TIMESTAMP.');
        $this->assertStringContainsString('default_generated', strtolower((string) $meta->extra), 'cash_transfer_logs.created_at harus DEFAULT_GENERATED.');
        $this->assertStringNotContainsString('on update', strtolower((string) $meta->extra), 'cash_transfer_logs.created_at tidak boleh ON UPDATE CURRENT_TIMESTAMP.');
        $this->assertArrayNotHasKey('updated_at', $logs, 'cash_transfer_logs tidak boleh memiliki kolom updated_at (baseline).');
    }

    public function test_primary_keys_are_single_bigint_unsigned_auto_increment_id(): void
    {
        foreach (['cash_transfers', 'cash_entries', 'cash_transfer_logs'] as $table) {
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

    public function test_cash_transfers_unique_indexes_match_schema(): void
    {
        // Urutan map mengikuti ORDER BY index_name (abjad) pada helper
        // indexesByTable.
        $this->assertSame(
            [
                'uq_cash_transfers_destination_entry' => ['destination_entry_id'],
                'uq_cash_transfers_number' => ['rw_id', 'transfer_number'],
                'uq_cash_transfers_source_entry' => ['source_entry_id'],
            ],
            $this->indexesByTable('cash_transfers', unique: true),
            'Unique index cash_transfers tidak sesuai baseline.'
        );
    }

    public function test_cash_entries_unique_indexes_match_schema(): void
    {
        $this->assertSame(
            [
                'uq_cash_entries_number' => ['cash_account_id', 'entry_number'],
                'uq_cash_entries_source' => ['source_type', 'source_id'],
            ],
            $this->indexesByTable('cash_entries', unique: true),
            'Unique index cash_entries tidak sesuai baseline.'
        );
    }

    public function test_cash_transfer_logs_has_no_unique_indexes_beyond_baseline(): void
    {
        $this->assertSame(
            [],
            $this->indexesByTable('cash_transfer_logs', unique: true),
            'cash_transfer_logs tidak memiliki unique index pada baseline.'
        );
    }

    public function test_cash_transfers_secondary_indexes_match_schema_without_extra_business_indexes(): void
    {
        $fkColumns = ['rw_id', 'source_cash_account_id', 'destination_cash_account_id', 'created_by', 'sent_by', 'received_by', 'proof_file_id', 'source_entry_id', 'destination_entry_id'];
        $actual = $this->indexesByTable('cash_transfers', unique: false);

        $this->assertArrayHasKey('idx_cash_transfers_status', $actual, 'Index idx_cash_transfers_status tidak ditemukan.');
        $this->assertSame(['rw_id', 'status', 'transfer_date'], $actual['idx_cash_transfers_status'], 'Kolom index idx_cash_transfers_status tidak sesuai baseline.');

        foreach ($actual as $name => $columns) {
            if ($name === 'idx_cash_transfers_status') {
                continue;
            }

            $this->assertContains(
                $columns[0],
                $fkColumns,
                "Index tambahan {$name} harus index pendukung FK (kolom pertama harus salah satu kolom FK)."
            );
        }
    }

    public function test_cash_entries_secondary_indexes_match_schema_without_extra_business_indexes(): void
    {
        $fkColumns = ['cash_account_id', 'category_id', 'transfer_id', 'created_by', 'approved_by', 'reversal_of_id', 'attachment_file_id'];
        $expectedColumns = [
            'idx_cash_entries_account_date' => ['cash_account_id', 'entry_date', 'status'],
            'idx_cash_entries_transfer' => ['transfer_id'],
            'idx_cash_entries_category' => ['category_id', 'entry_date'],
        ];
        $actual = $this->indexesByTable('cash_entries', unique: false);

        foreach ($expectedColumns as $name => $columns) {
            $this->assertArrayHasKey($name, $actual, "Index {$name} tidak ditemukan.");
            $this->assertSame($columns, $actual[$name], "Kolom index {$name} tidak sesuai baseline.");
        }

        foreach ($actual as $name => $columns) {
            if (array_key_exists($name, $expectedColumns)) {
                continue;
            }

            $this->assertContains(
                $columns[0],
                $fkColumns,
                "Index tambahan {$name} harus index pendukung FK (kolom pertama harus salah satu kolom FK)."
            );
        }
    }

    public function test_cash_transfer_logs_secondary_indexes_match_schema_without_extra_business_indexes(): void
    {
        $fkColumns = ['cash_transfer_id', 'actor_user_id'];
        $actual = $this->indexesByTable('cash_transfer_logs', unique: false);

        $this->assertArrayHasKey('idx_cash_transfer_logs_transfer', $actual, 'Index idx_cash_transfer_logs_transfer tidak ditemukan.');
        $this->assertSame(['cash_transfer_id', 'created_at'], $actual['idx_cash_transfer_logs_transfer'], 'Kolom index idx_cash_transfer_logs_transfer tidak sesuai baseline.');

        foreach ($actual as $name => $columns) {
            if ($name === 'idx_cash_transfer_logs_transfer') {
                continue;
            }

            $this->assertContains(
                $columns[0],
                $fkColumns,
                "Index tambahan {$name} harus index pendukung FK (kolom pertama harus cash_transfer_id atau actor_user_id)."
            );
        }
    }

    public function test_cash_transfers_foreign_keys_match_schema_with_expected_delete_rules(): void
    {
        $expected = [
            'fk_cash_transfers_rw' => ['rw_id', 'rws', 'id', 'RESTRICT'],
            'fk_cash_transfers_source' => ['source_cash_account_id', 'cash_accounts', 'id', 'RESTRICT'],
            'fk_cash_transfers_destination' => ['destination_cash_account_id', 'cash_accounts', 'id', 'RESTRICT'],
            'fk_cash_transfers_creator' => ['created_by', 'users', 'id', 'RESTRICT'],
            'fk_cash_transfers_sender' => ['sent_by', 'users', 'id', 'SET NULL'],
            'fk_cash_transfers_receiver' => ['received_by', 'users', 'id', 'SET NULL'],
            'fk_cash_transfers_proof' => ['proof_file_id', 'stored_files', 'id', 'SET NULL'],
            'fk_cash_transfers_source_entry' => ['source_entry_id', 'cash_entries', 'id', 'RESTRICT'],
            'fk_cash_transfers_destination_entry' => ['destination_entry_id', 'cash_entries', 'id', 'RESTRICT'],
        ];

        foreach ($expected as $name => [$column, $refTable, $refColumn, $deleteRule]) {
            $row = $this->findForeignKey($name);

            $this->assertNotNull($row, "Foreign key {$name} tidak ditemukan.");
            $this->assertSame('cash_transfers', (string) $row->table_name, $name);
            $this->assertSame($column, (string) $row->column_name, $name);
            $this->assertSame($refTable, (string) $row->referenced_table_name, $name);
            $this->assertSame($refColumn, (string) $row->referenced_column_name, $name);
            $this->assertSame($deleteRule, (string) $row->delete_rule, "Aturan ON DELETE {$name} harus {$deleteRule}.");
        }

        // Tidak ada FK baseline tambahan (tepat sembilan: tujuh CREATE TABLE
        // + dua FK sirkular yang diselesaikan migration 400009).
        $fks = $this->normalizeRows(DB::select(
            'SELECT DISTINCT constraint_name FROM information_schema.key_column_usage WHERE table_schema = DATABASE() AND table_name = ? AND referenced_table_name IS NOT NULL',
            ['cash_transfers']
        ));
        $fkNames = array_map(static fn (object $row): string => (string) $row->constraint_name, $fks);

        $this->assertEqualsCanonicalizing(array_keys($expected), $fkNames, 'cash_transfers harus tepat memiliki sembilan FK baseline (termasuk dua FK sirkular).');
    }

    public function test_cash_entries_foreign_keys_match_schema_with_expected_delete_rules(): void
    {
        $expected = [
            'fk_cash_entries_account' => ['cash_account_id', 'cash_accounts', 'id', 'RESTRICT'],
            'fk_cash_entries_category' => ['category_id', 'cash_categories', 'id', 'RESTRICT'],
            'fk_cash_entries_transfer' => ['transfer_id', 'cash_transfers', 'id', 'RESTRICT'],
            'fk_cash_entries_creator' => ['created_by', 'users', 'id', 'RESTRICT'],
            'fk_cash_entries_approver' => ['approved_by', 'users', 'id', 'SET NULL'],
            'fk_cash_entries_attachment' => ['attachment_file_id', 'stored_files', 'id', 'SET NULL'],
            'fk_cash_entries_reversal' => ['reversal_of_id', 'cash_entries', 'id', 'RESTRICT'],
        ];

        foreach ($expected as $name => [$column, $refTable, $refColumn, $deleteRule]) {
            $row = $this->findForeignKey($name);

            $this->assertNotNull($row, "Foreign key {$name} tidak ditemukan.");
            $this->assertSame('cash_entries', (string) $row->table_name, $name);
            $this->assertSame($column, (string) $row->column_name, $name);
            $this->assertSame($refTable, (string) $row->referenced_table_name, $name);
            $this->assertSame($refColumn, (string) $row->referenced_column_name, $name);
            $this->assertSame($deleteRule, (string) $row->delete_rule, "Aturan ON DELETE {$name} harus {$deleteRule}.");
        }

        // Tepat tujuh FK baseline termasuk self-FK fk_cash_entries_reversal.
        $fks = $this->normalizeRows(DB::select(
            'SELECT DISTINCT constraint_name FROM information_schema.key_column_usage WHERE table_schema = DATABASE() AND table_name = ? AND referenced_table_name IS NOT NULL',
            ['cash_entries']
        ));
        $fkNames = array_map(static fn (object $row): string => (string) $row->constraint_name, $fks);

        $this->assertEqualsCanonicalizing(array_keys($expected), $fkNames, 'cash_entries harus tepat memiliki tujuh FK baseline (termasuk self-FK reversal).');
    }

    public function test_cash_transfer_logs_foreign_keys_match_schema_with_expected_delete_rules(): void
    {
        $expected = [
            'fk_cash_transfer_logs_transfer' => ['cash_transfer_id', 'cash_transfers', 'id', 'RESTRICT'],
            'fk_cash_transfer_logs_actor' => ['actor_user_id', 'users', 'id', 'SET NULL'],
        ];

        foreach ($expected as $name => [$column, $refTable, $refColumn, $deleteRule]) {
            $row = $this->findForeignKey($name);

            $this->assertNotNull($row, "Foreign key {$name} tidak ditemukan.");
            $this->assertSame('cash_transfer_logs', (string) $row->table_name, $name);
            $this->assertSame($column, (string) $row->column_name, $name);
            $this->assertSame($refTable, (string) $row->referenced_table_name, $name);
            $this->assertSame($refColumn, (string) $row->referenced_column_name, $name);
            $this->assertSame($deleteRule, (string) $row->delete_rule, "Aturan ON DELETE {$name} harus {$deleteRule}.");
        }

        $fks = $this->normalizeRows(DB::select(
            'SELECT DISTINCT constraint_name FROM information_schema.key_column_usage WHERE table_schema = DATABASE() AND table_name = ? AND referenced_table_name IS NOT NULL',
            ['cash_transfer_logs']
        ));
        $fkNames = array_map(static fn (object $row): string => (string) $row->constraint_name, $fks);

        $this->assertEqualsCanonicalizing(array_keys($expected), $fkNames, 'cash_transfer_logs harus tepat memiliki dua FK baseline.');
    }

    public function test_check_constraints_exist_on_correct_tables_with_baseline_expressions(): void
    {
        $rows = $this->normalizeRows(DB::select(
            'SELECT tc.table_name, tc.constraint_name, cc.check_clause
               FROM information_schema.table_constraints tc
               JOIN information_schema.check_constraints cc
                 ON cc.constraint_schema = tc.constraint_schema AND cc.constraint_name = tc.constraint_name
              WHERE tc.table_schema = DATABASE() AND tc.constraint_type = ? AND tc.table_name IN (?, ?, ?)',
            ['CHECK', 'cash_transfers', 'cash_entries', 'cash_transfer_logs']
        ));

        $byTable = [];
        foreach ($rows as $row) {
            // Normalisasi ekspresi MySQL: buang backtick, backslash escape,
            // introducer charset `_utf8mb4`, lowercased, spasi diringkas.
            $clause = str_replace(['`', '\\', '_utf8mb4'], '', (string) $row->check_clause);
            $byTable[(string) $row->table_name][(string) $row->constraint_name] = strtolower(preg_replace('/\s+/', ' ', $clause));
        }

        // chk_cash_transfer_accounts terpasang pada cash_transfers: kas
        // sumber dan tujuan harus berbeda.
        $this->assertArrayHasKey('chk_cash_transfer_accounts', $byTable['cash_transfers'] ?? [], 'CHECK chk_cash_transfer_accounts tidak ditemukan pada cash_transfers.');
        $accountsClause = $byTable['cash_transfers']['chk_cash_transfer_accounts'];
        $this->assertStringContainsString('source_cash_account_id', $accountsClause, 'chk_cash_transfer_accounts harus menyebut source_cash_account_id.');
        $this->assertStringContainsString('destination_cash_account_id', $accountsClause, 'chk_cash_transfer_accounts harus menyebut destination_cash_account_id.');
        $this->assertTrue(
            str_contains($accountsClause, '<>') || str_contains($accountsClause, '!='),
            'chk_cash_transfer_accounts harus memakai operator tidak-sama (<>/!=).'
        );

        // chk_cash_transfer_status: lima status baseline.
        $this->assertArrayHasKey('chk_cash_transfer_status', $byTable['cash_transfers'] ?? [], 'CHECK chk_cash_transfer_status tidak ditemukan pada cash_transfers.');
        $transferStatusClause = $byTable['cash_transfers']['chk_cash_transfer_status'];
        foreach (['draft', 'sent', 'received', 'rejected', 'cancelled'] as $value) {
            $this->assertStringContainsString("'{$value}'", $transferStatusClause, "chk_cash_transfer_status harus memuat nilai {$value}.");
        }

        // chk_cash_entries_type: tujuh entry type baseline.
        $this->assertArrayHasKey('chk_cash_entries_type', $byTable['cash_entries'] ?? [], 'CHECK chk_cash_entries_type tidak ditemukan pada cash_entries.');
        $entryTypeClause = $byTable['cash_entries']['chk_cash_entries_type'];
        foreach (['income', 'expense', 'transfer_out', 'transfer_in', 'opening_balance', 'adjustment_in', 'adjustment_out'] as $value) {
            $this->assertStringContainsString("'{$value}'", $entryTypeClause, "chk_cash_entries_type harus memuat nilai {$value}.");
        }

        // chk_cash_entries_status: lima status baseline.
        $this->assertArrayHasKey('chk_cash_entries_status', $byTable['cash_entries'] ?? [], 'CHECK chk_cash_entries_status tidak ditemukan pada cash_entries.');
        $entryStatusClause = $byTable['cash_entries']['chk_cash_entries_status'];
        foreach (['draft', 'pending_approval', 'posted', 'reversed', 'void'] as $value) {
            $this->assertStringContainsString("'{$value}'", $entryStatusClause, "chk_cash_entries_status harus memuat nilai {$value}.");
        }

        // cash_transfer_logs tidak memiliki CHECK constraint pada baseline.
        $this->assertArrayNotHasKey('cash_transfer_logs', $byTable, 'cash_transfer_logs tidak boleh memiliki CHECK constraint (tidak ada di baseline).');
    }

    public function test_no_additional_check_constraints_beyond_baseline(): void
    {
        $rows = $this->normalizeRows(DB::select(
            'SELECT table_name, constraint_name FROM information_schema.table_constraints WHERE table_schema = DATABASE() AND constraint_type = ? AND table_name IN (?, ?, ?)',
            ['CHECK', 'cash_transfers', 'cash_entries', 'cash_transfer_logs']
        ));

        $byTable = [];
        foreach ($rows as $row) {
            $byTable[(string) $row->table_name][] = (string) $row->constraint_name;
        }

        $this->assertEqualsCanonicalizing(
            ['chk_cash_transfer_accounts', 'chk_cash_transfer_status'],
            $byTable['cash_transfers'] ?? [],
            'cash_transfers tidak boleh memiliki CHECK constraint tambahan di luar baseline.'
        );
        $this->assertEqualsCanonicalizing(
            ['chk_cash_entries_type', 'chk_cash_entries_status'],
            $byTable['cash_entries'] ?? [],
            'cash_entries tidak boleh memiliki CHECK constraint tambahan di luar baseline.'
        );
        $this->assertSame([], $byTable['cash_transfer_logs'] ?? [], 'cash_transfer_logs tidak boleh memiliki CHECK constraint tambahan di luar baseline.');
    }

    public function test_tables_use_innodb_and_utf8mb4_unicode_ci(): void
    {
        foreach (['cash_transfers', 'cash_entries', 'cash_transfer_logs'] as $table) {
            $raw = DB::selectOne('SELECT engine, table_collation FROM information_schema.tables WHERE table_schema = DATABASE() AND table_name = ?', [$table]);
            $row = $raw === null ? null : $this->normalizeRow($raw);

            $this->assertNotNull($row, "Metadata tabel {$table} tidak ditemukan.");
            $this->assertSame('InnoDB', (string) $row->engine, "{$table} harus InnoDB.");
            $this->assertSame('utf8mb4_unicode_ci', (string) $row->table_collation, "{$table} harus utf8mb4_unicode_ci.");
        }
    }
}
