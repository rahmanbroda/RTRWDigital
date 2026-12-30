<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\Support\InspectsMySqlSchema;
use Tests\TestCase;

/**
 * Phase 1A.5b — verifikasi STRUKTUR database tabel `payments` dan `payment_logs`
 * (tabel kedua dan ketiga dari grup 06 `dues_payments_credit`):
 * kolom & metadata lengkap (tipe, unsigned, nullability, default, AUTO_INCREMENT),
 * primary key, unique/index baseline, semua FK & ON DELETE rule,
 * CHECK constraint, engine/collation, dan kebijakan timestamp §4.
 *
 * Inspeksi memetadata information_schema (bukan hanya Schema::hasTable()).
 * Berjalan di MySQL (rt_rw_digital_test) lewat RefreshDatabase + preflight
 * safety guard (TestDatabaseSafetyGuard berjalan SEBELUM RefreshDatabase).
 *
 * Catatan penting (melihat DuesSchemaTest::test_group_six_tables_beyond_dues_are_available):
 * - payments dan payment_logs SUDAH TERSEDIA sejak Phase 1A.5b.
 * - dues MASIH TERSEDIA (Phase 1A.5a).
 * - payment_allocations, household_credit_ledger, credit_allocations TERSEDIA
 *   setelah Phase 1A.5c-1A.5d.
 */
class PaymentSchemaTest extends TestCase
{
    use InspectsMySqlSchema;
    use RefreshDatabase;

    public function test_payments_and_payment_logs_tables_exist_and_dues_still_available(): void
    {
        $this->assertTrue(Schema::hasTable('payments'), 'Tabel payments harus tersedia mulai Phase 1A.5b.');
        $this->assertTrue(Schema::hasTable('payment_logs'), 'Tabel payment_logs harus tersedia mulai Phase 1A.5b.');
        $this->assertTrue(Schema::hasTable('dues'), 'Tabel dues masih harus tersedia (phase 1A.5a).');

        // Tabel fase berikutnya (1A.5c-1A.5d) sudah tersedia.
        foreach (['payment_allocations', 'household_credit_ledger', 'credit_allocations'] as $table) {
            $this->assertTrue(Schema::hasTable($table), "Tabel {$table} harus tersedia setelah Phase 1A.5d.");
        }
    }

    public function test_group_six_tables_beyond_dues_are_available(): void
    {
        // Seluruh tabel grup 06 sudah diimplementasikan (1A.5a-1A.5d).
        foreach (['payment_allocations', 'household_credit_ledger', 'credit_allocations'] as $table) {
            $this->assertTrue(Schema::hasTable($table), "Tabel {$table} harus tersedia setelah Phase 1A.5d.");
        }
    }

    public function test_payment_logs_and_dues_available_with_newer_phase_tables(): void
    {
        $this->assertTrue(Schema::hasTable('payment_logs'), 'payment_logs harus tersedia.');
        $this->assertTrue(Schema::hasTable('dues'), 'dues masih harus tersedia.');

        foreach (['payment_allocations', 'household_credit_ledger', 'credit_allocations'] as $table) {
            $this->assertTrue(Schema::hasTable($table), "{$table} harus tersedia setelah Phase 1A.5d.");
        }
    }

    public function test_payment_logs_and_dues_available_and_payment_allocations_available(): void
    {
        $this->assertTrue(Schema::hasTable('payment_logs'), 'payment_logs harus tersedia.');
        $this->assertTrue(Schema::hasTable('dues'), 'dues masih harus tersedia.');

        $this->assertTrue(Schema::hasTable('payment_allocations'), 'payment_allocations harus tersedia mulai Phase 1A.5c.');
    }

    public function test_column_list_payments_matches_schema_v15_exactly_and_in_order(): void
    {
        $expected = [
            'id',
            'rw_id',
            'household_id',
            'cash_account_id',
            'payment_number',
            'payment_method',
            'amount',
            'paid_at',
            'status',
            'payer_user_id',
            'received_by',
            'verified_by',
            'verified_at',
            'rejected_reason',
            'proof_file_id',
            'cash_entry_id',
            'idempotency_key',
            'notes',
            'created_at',
            'updated_at',
        ];

        $this->assertSame($expected, $this->columnNames('payments'), 'Kolom tabel payments tidak sesuai baseline.');
    }

    public function test_column_list_payment_logs_matches_schema_v15_exactly_and_in_order(): void
    {
        $expected = [
            'id',
            'payment_id',
            'actor_user_id',
            'from_status',
            'to_status',
            'action_note',
            'created_at',
        ];

        $this->assertSame($expected, $this->columnNames('payment_logs'), 'Kolom tabel payment_logs tidak sesuai baseline.');
    }

    /**
     * Metadata LENGKAP seluruh kolom tabel payments (20 kolom).
     *
     * Format entri: kolom => [column_type, nullable, default].
     */
    public function test_full_column_metadata_matches_payments_specification(): void
    {
        $expected = [
            'id' => ['bigint unsigned', false, null],
            'rw_id' => ['bigint unsigned', false, null],
            'household_id' => ['bigint unsigned', false, null],
            'cash_account_id' => ['bigint unsigned', false, null],
            'payment_number' => ['varchar(60)', false, null],
            'payment_method' => ['varchar(20)', false, null],
            'amount' => ['bigint unsigned', false, null],
            'paid_at' => ['datetime', false, null],
            'status' => ['varchar(25)', false, 'pending_verification'],
            'payer_user_id' => ['bigint unsigned', true, null],
            'received_by' => ['bigint unsigned', true, null],
            'verified_by' => ['bigint unsigned', true, null],
            'verified_at' => ['datetime', true, null],
            'rejected_reason' => ['text', true, null],
            'proof_file_id' => ['bigint unsigned', true, null],
            'cash_entry_id' => ['bigint unsigned', true, null],
            'idempotency_key' => ['varchar(100)', true, null],
            'notes' => ['text', true, null],
            // Kebijakan §4: TIMESTAMP nullable TANPA default database.
            'created_at' => ['timestamp', true, null],
            'updated_at' => ['timestamp', true, null],
        ];

        $actual = $this->columnsByTable('payments');

        $this->assertSame(array_keys($expected), array_keys($actual), 'Daftar/urutan kolom payments tidak sesuai baseline.');

        foreach ($expected as $column => [$columnType, $nullable, $default]) {
            $meta = $actual[$column];

            $this->assertSame($columnType, strtolower((string) $meta->column_type), "payments.{$column}: column_type harus {$columnType}.");
            $expectedDataType = preg_split('/[\s(]/', $columnType)[0];
            $this->assertSame($expectedDataType, strtolower((string) $meta->data_type), "payments.{$column}: data_type harus {$expectedDataType}.");
            $this->assertSame($nullable ? 'YES' : 'NO', (string) $meta->is_nullable, "payments.{$column}: nullability tidak sesuai.");

            $actualDefault = $meta->column_default === null ? null : trim((string) $meta->column_default, "'");
            $this->assertSame($default, $actualDefault, "payments.{$column}: default tidak sesuai.");

            $extra = strtolower((string) $meta->extra);
            if ($column === 'id') {
                $this->assertStringContainsString('auto_increment', $extra, 'payments.id harus AUTO_INCREMENT.');
            } else {
                $this->assertStringNotContainsString('auto_increment', $extra, "payments.{$column} tidak boleh AUTO_INCREMENT.");
            }
        }
    }

    /**
     * Metadata LENGKAP seluruh kolom tabel payment_logs (7 kolom).
     *
     * Format entri: kolom => [column_type, nullable, default].
     */
    public function test_full_column_metadata_matches_payment_logs_specification(): void
    {
        $expected = [
            'id' => ['bigint unsigned', false, null],
            'payment_id' => ['bigint unsigned', false, null],
            'actor_user_id' => ['bigint unsigned', true, null],
            'from_status' => ['varchar(25)', true, null],
            'to_status' => ['varchar(25)', false, null],
            'action_note' => ['text', true, null],
            // Khusus: TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP §4,
            // tanpa updated_at karena baseline tidak memilikinya.
            'created_at' => ['timestamp', false, 'CURRENT_TIMESTAMP'],
        ];

        $actual = $this->columnsByTable('payment_logs');

        $this->assertSame(array_keys($expected), array_keys($actual), 'Daftar/urutan kolom payment_logs tidak sesuai baseline.');

        foreach ($expected as $column => [$columnType, $nullable, $default]) {
            $meta = $actual[$column];

            $this->assertSame($columnType, strtolower((string) $meta->column_type), "payment_logs.{$column}: column_type harus {$columnType}.");
            $expectedDataType = preg_split('/[\s(]/', $columnType)[0];
            $this->assertSame($expectedDataType, strtolower((string) $meta->data_type), "payment_logs.{$column}: data_type harus {$expectedDataType}.");
            $this->assertSame($nullable ? 'YES' : 'NO', (string) $meta->is_nullable, "payment_logs.{$column}: nullability tidak sesuai.");

            $actualDefault = $meta->column_default === null ? null : trim((string) $meta->column_default, "'");
            $this->assertSame($default, $actualDefault, "payment_logs.{$column}: default tidak sesuai. Expected: {$default}, Got: {$actualDefault}.");

            // id harus AUTO_INCREMENT, kolom lain tidak boleh punya auto_increment.
            if ($column === 'id') {
                $extra = strtolower((string) $meta->extra);
                $this->assertStringContainsString('auto_increment', $extra, 'payment_logs.id harus AUTO_INCREMENT.');
            } else {
                $extra = strtolower((string) $meta->extra);
                $this->assertStringNotContainsString('auto_increment', $extra, "payment_logs.{$column} tidak boleh AUTO_INCREMENT.");
            }
        }
    }

    public function test_primary_key_is_single_bigint_unsigned_auto_increment_id_payments(): void
    {
        $column = $this->columnsByTable('payments')['id'];

        $this->assertSame('bigint unsigned', strtolower((string) $column->column_type), 'payments.id harus BIGINT UNSIGNED.');
        $this->assertSame('NO', (string) $column->is_nullable, 'payments.id harus NOT NULL.');
        $this->assertStringContainsString('auto_increment', strtolower((string) $column->extra), 'payments.id harus AUTO_INCREMENT.');

        $pk = $this->normalizeRows(DB::select(
            "SELECT column_name FROM information_schema.key_column_usage WHERE table_schema = DATABASE() AND table_name = ? AND constraint_name = 'PRIMARY'",
            ['payments']
        ));

        $this->assertCount(1, $pk, 'payments harus memiliki primary key tunggal.');
        $this->assertSame('id', (string) $pk[0]->column_name);
    }

    public function test_primary_key_is_single_bigint_unsigned_auto_increment_id_payment_logs(): void
    {
        $column = $this->columnsByTable('payment_logs')['id'];

        $this->assertSame('bigint unsigned', strtolower((string) $column->column_type), 'payment_logs.id harus BIGINT UNSIGNED.');
        $this->assertSame('NO', (string) $column->is_nullable, 'payment_logs.id harus NOT NULL.');
        $this->assertStringContainsString('auto_increment', strtolower((string) $column->extra), 'payment_logs.id harus AUTO_INCREMENT.');

        $pk = $this->normalizeRows(DB::select(
            "SELECT column_name FROM information_schema.key_column_usage WHERE table_schema = DATABASE() AND table_name = ? AND constraint_name = 'PRIMARY'",
            ['payment_logs']
        ));

        $this->assertCount(1, $pk, 'payment_logs harus memiliki primary key tunggal.');
        $this->assertSame('id', (string) $pk[0]->column_name);
    }

    public function test_unique_index_uq_payments_number_baseline(): void
    {
        $indexes = $this->indexesByTable('payments', true);
        $this->assertArrayHasKey('uq_payments_number', $indexes, 'Unique index uq_payments_number tidak ditemukan.');
        $this->assertSame(['rw_id', 'payment_number'], $indexes['uq_payments_number'], 'Kolom uq_payments_number tidak sesuai baseline.');
    }

    public function test_unique_index_uq_payments_cash_entry_baseline(): void
    {
        $indexes = $this->indexesByTable('payments', true);
        $this->assertArrayHasKey('uq_payments_cash_entry', $indexes, 'Unique index uq_payments_cash_entry tidak ditemukan.');
        $this->assertSame(['cash_entry_id'], $indexes['uq_payments_cash_entry'], 'Kolom uq_payments_cash_entry tidak sesuai baseline.');
    }

    public function test_unique_index_uq_payments_idempotency_baseline(): void
    {
        $indexes = $this->indexesByTable('payments', true);
        $this->assertArrayHasKey('uq_payments_idempotency', $indexes, 'Unique index uq_payments_idempotency tidak ditemukan.');
        $this->assertSame(['idempotency_key'], $indexes['uq_payments_idempotency'], 'Kolom uq_payments_idempotency tidak sesuai baseline.');
    }

    public function test_secondary_indexes_match_payments_schema_baseline(): void
    {
        $actual = $this->indexesByTable('payments', false);

        // Dua index sekunder baseline.
        $this->assertArrayHasKey('idx_payments_household_status', $actual, 'Index idx_payments_household_status tidak ditemukan.');
        $this->assertSame(['household_id', 'status', 'paid_at'], $actual['idx_payments_household_status'], 'Kolom index idx_payments_household_status tidak sesuai baseline.');

        $this->assertArrayHasKey('idx_payments_account_status', $actual, 'Index idx_payments_account_status tidak ditemukan.');
        $this->assertSame(['cash_account_id', 'status', 'paid_at'], $actual['idx_payments_account_status'], 'Kolom index idx_payments_account_status tidak sesuai baseline.');
    }

    public function test_foreign_keys_match_payments_schema_with_expected_delete_rules(): void
    {
        $expected = [
            'fk_payments_rw' => ['rw_id', 'rws', 'id', 'RESTRICT'],
            'fk_payments_household' => ['household_id', 'households', 'id', 'RESTRICT'],
            'fk_payments_cash_account' => ['cash_account_id', 'cash_accounts', 'id', 'RESTRICT'],
            'fk_payments_payer' => ['payer_user_id', 'users', 'id', 'SET NULL'],
            'fk_payments_receiver' => ['received_by', 'users', 'id', 'SET NULL'],
            'fk_payments_verifier' => ['verified_by', 'users', 'id', 'SET NULL'],
            'fk_payments_proof' => ['proof_file_id', 'stored_files', 'id', 'SET NULL'],
            'fk_payments_cash_entry' => ['cash_entry_id', 'cash_entries', 'id', 'RESTRICT'],
        ];

        foreach ($expected as $name => [$column, $refTable, $refColumn, $deleteRule]) {
            $row = $this->findForeignKey($name);

            $this->assertNotNull($row, "Foreign key {$name} tidak ditemukan.");
            $this->assertSame('payments', (string) $row->table_name, $name);
            $this->assertSame($column, (string) $row->column_name, $name);
            $this->assertSame($refTable, (string) $row->referenced_table_name, $name);
            $this->assertSame($refColumn, (string) $row->referenced_column_name, $name);
            $this->assertSame($deleteRule, (string) $row->delete_rule, "Aturan ON DELETE {$name} harus {$deleteRule}.");
        }

        // Verifikasi: payments harus tepat 8 FK baseline (tidak ada FK tambahan).
        $fks = $this->normalizeRows(DB::select(
            'SELECT DISTINCT constraint_name FROM information_schema.key_column_usage WHERE table_schema = DATABASE() AND table_name = ? AND referenced_table_name IS NOT NULL',
            ['payments']
        ));
        $fkNames = array_map(static fn (object $row): string => (string) $row->constraint_name, $fks);

        $expectedFkNames = array_keys($expected);
        $this->assertEqualsCanonicalizing(array_keys($expected), $fkNames, 'payments harus tepat memiliki delapan FK baseline (tanpa FK tambahan).');
    }

    public function test_foreign_keys_match_payment_logs_schema_with_expected_delete_rules(): void
    {
        $expected = [
            'fk_payment_logs_payment' => ['payment_id', 'payments', 'id', 'RESTRICT'],
            'fk_payment_logs_actor' => ['actor_user_id', 'users', 'id', 'SET NULL'],
        ];

        foreach ($expected as $name => [$column, $refTable, $refColumn, $deleteRule]) {
            $row = $this->findForeignKey($name);

            $this->assertNotNull($row, "Foreign key {$name} tidak ditemukan.");
            $this->assertSame('payment_logs', (string) $row->table_name, $name);
            $this->assertSame($column, (string) $row->column_name, $name);
            $this->assertSame($refTable, (string) $row->referenced_table_name, $name);
            $this->assertSame($refColumn, (string) $row->referenced_column_name, $name);
            $this->assertSame($deleteRule, (string) $row->delete_rule, "Aturan ON DELETE {$name} harus {$deleteRule}.");
        }

        // Verifikasi: payment_logs harus tepat 2 FK baseline.
        $fks = $this->normalizeRows(DB::select(
            'SELECT DISTINCT constraint_name FROM information_schema.key_column_usage WHERE table_schema = DATABASE() AND table_name = ? AND referenced_table_name IS NOT NULL',
            ['payment_logs']
        ));
        $fkNames = array_map(static fn (object $row): string => (string) $row->constraint_name, $fks);

        $expectedFkNames = array_keys($expected);
        $this->assertEqualsCanonicalizing($expectedFkNames, $fkNames, 'payment_logs harus tepat memiliki dua FK baseline (tanpa FK tambahan).');
    }

    public function test_check_constraint_payments_method_exists_with_baseline_expression(): void
    {
        $rows = $this->normalizeRows(DB::select(
            'SELECT tc.constraint_name, cc.check_clause
               FROM information_schema.table_constraints tc
               JOIN information_schema.check_constraints cc
                 ON cc.constraint_schema = tc.constraint_schema AND cc.constraint_name = tc.constraint_name
              WHERE tc.table_schema = DATABASE() AND tc.constraint_type = ? AND tc.table_name = ?',
            ['CHECK', 'payments']
        ));

        $byName = [];
        foreach ($rows as $row) {
            // Normalisasi ekspresi MySQL: buang backtick, backslash escape,
            // introducer charset `_utf8mb4`, lowercased, spasi diringkas.
            $clause = str_replace(['`', '\\', '_utf8mb4'], '', (string) $row->check_clause);
            $byName[(string) $row->constraint_name] = strtolower(preg_replace('/\s+/', ' ', $clause));
        }

        $this->assertArrayHasKey('chk_payments_method', $byName, 'CHECK chk_payments_method tidak ditemukan.');
        $clause = $byName['chk_payments_method'];

        foreach (['cash', 'bank_transfer', 'other'] as $value) {
            $this->assertStringContainsString("'{$value}'", $clause, "chk_payments_method harus memuat nilai {$value}.");
        }

        // Hanya pastikan chk_payments_method ada — jangan assertion count karena
        // ada juga chk_payments_status yang valid berada di tabel yang sama.
    }

    public function test_check_constraint_payments_status_exists_with_baseline_expression(): void
    {
        $rows = $this->normalizeRows(DB::select(
            'SELECT tc.constraint_name, cc.check_clause
               FROM information_schema.table_constraints tc
               JOIN information_schema.check_constraints cc
                 ON cc.constraint_schema = tc.constraint_schema AND cc.constraint_name = tc.constraint_name
              WHERE tc.table_schema = DATABASE() AND tc.constraint_type = ? AND tc.table_name = ?',
            ['CHECK', 'payments']
        ));

        $byName = [];
        foreach ($rows as $row) {
            // Normalisasi ekspresi MySQL: buang backtick, backslash escape,
            // introducer charset `_utf8mb4`, lowercased, spasi diringkas.
            $clause = str_replace(['`', '\\', '_utf8mb4'], '', (string) $row->check_clause);
            $byName[(string) $row->constraint_name] = strtolower(preg_replace('/\s+/', ' ', $clause));
        }

        $this->assertArrayHasKey('chk_payments_status', $byName, 'CHECK chk_payments_status tidak ditemukan.');
        $clause = $byName['chk_payments_status'];

        foreach (['pending_verification', 'verified', 'rejected', 'reversed'] as $value) {
            $this->assertStringContainsString("'{$value}'", $clause, "chk_payments_status harus memuat nilai {$value}.");
        }
    }

    public function test_check_constraint_payment_logs_no_check_constraint(): void
    {
        // payment_logs tidak memiliki CHECK constraint di baseline v1.5.
        $rows = $this->normalizeRows(DB::select(
            'SELECT tc.constraint_name, cc.check_clause
               FROM information_schema.table_constraints tc
               JOIN information_schema.check_constraints cc
                 ON cc.constraint_schema = tc.constraint_schema AND cc.constraint_name = tc.constraint_name
              WHERE tc.table_schema = DATABASE() AND tc.constraint_type = ? AND tc.table_name = ?',
            ['CHECK', 'payment_logs']
        ));

        // HANYA pastikan tidak ada CHECK yang error — chk_payments_method/status
        // dari tabel payments tidak ikut masuk karena filter table_name = payment_logs.
        $this->assertCount(0, $rows, 'payment_logs tidak boleh memiliki CHECK constraint di baseline v1.5.');
    }

    public function test_timestamps_follow_migration_strategy_section_four_payments(): void
    {
        $columns = $this->columnsByTable('payments');

        foreach (['created_at', 'updated_at'] as $column) {
            $this->assertArrayHasKey($column, $columns, "payments harus memiliki kolom {$column}.");

            $meta = $columns[$column];
            $this->assertSame('timestamp', strtolower((string) $meta->column_type), "payments.{$column} harus TIMESTAMP (§4).");
            $this->assertSame('YES', (string) $meta->is_nullable, "payments.{$column} harus nullable (kebijakan §4).");
            $this->assertNull($meta->column_default, "payments.{$column} tidak boleh punya default database (kebijakan §4).");
            $this->assertStringNotContainsString('on update', strtolower((string) $meta->extra), "payments.{$column} tidak boleh ON UPDATE CURRENT_TIMESTAMP.");
        }
    }

    public function test_timestamps_follow_migration_strategy_section_four_payment_logs(): void
    {
        $columns = $this->columnsByTable('payment_logs');

        // payment_logs hanya memiliki created_at, tanpa updated_at.
        $this->assertArrayHasKey('created_at', $columns, 'payment_logs harus memiliki kolom created_at.');
        $this->assertArrayNotHasKey('updated_at', $columns, 'payment_logs tidak boleh memiliki updated_at (baseline hanya created_at).');

        $meta = $columns['created_at'];
        $this->assertSame('timestamp', strtolower((string) $meta->column_type), 'payment_logs.created_at harus TIMESTAMP (§4).');
        $this->assertSame('NO', (string) $meta->is_nullable, 'payment_logs.created_at harus NOT NULL (kebijakan §4: default CURRENT_TIMESTAMP).');
        $this->assertSame('CURRENT_TIMESTAMP', $meta->column_default, 'payment_logs.created_at harus punya default CURRENT_TIMESTAMP (§4).');

        // updated_at tidak boleh ada, jadi lewati pengecekan on update.
    }

    public function test_table_uses_innodb_and_utf8mb4_unicode_ci_payments(): void
    {
        $raw = DB::selectOne('SELECT engine, table_collation FROM information_schema.tables WHERE table_schema = DATABASE() AND table_name = ?', ['payments']);
        $row = $raw === null ? null : $this->normalizeRow($raw);

        $this->assertNotNull($row, 'Metadata tabel payments tidak ditemukan.');
        $this->assertSame('InnoDB', (string) $row->engine, 'payments harus InnoDB.');
        $this->assertSame('utf8mb4_unicode_ci', (string) $row->table_collation, 'payments harus utf8mb4_unicode_ci.');
    }

    public function test_table_uses_innodb_and_utf8mb4_unicode_ci_payment_logs(): void
    {
        $raw = DB::selectOne('SELECT engine, table_collation FROM information_schema.tables WHERE table_schema = DATABASE() AND table_name = ?', ['payment_logs']);
        $row = $raw === null ? null : $this->normalizeRow($raw);

        $this->assertNotNull($row, 'Metadata tabel payment_logs tidak ditemukan.');
        $this->assertSame('InnoDB', (string) $row->engine, 'payment_logs harus InnoDB.');
        $this->assertSame('utf8mb4_unicode_ci', (string) $row->table_collation, 'payment_logs harus utf8mb4_unicode_ci.');
    }
}
