<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\Support\InspectsMySqlSchema;
use Tests\TestCase;

/**
 * Phase 1A.2.1/1A.3b — verifikasi STRUKTUR database tabel `roles`, `users`
 * (v1.5), dan `user_roles`, termasuk metadata lengkap, index, FK (2 FK
 * diselesaikan dari Phase 1A.1; FK file `fk_rws_logo_file` dan
 * `fk_resident_documents_file` dari Phase 1A.3b), dan CHECK constraint.
 * Berjalan di MySQL (rt_rw_digital_test) lewat RefreshDatabase + preflight
 * safety guard.
 */
class AuthCoreSchemaTest extends TestCase
{
    use InspectsMySqlSchema;
    use RefreshDatabase;

    private const TABLES = ['roles', 'users', 'user_roles'];

    public function test_auth_core_tests_run_against_mysql_test_database(): void
    {
        $this->assertSame('mysql', DB::connection()->getDriverName());
        $this->assertSame('rt_rw_digital_test', DB::connection()->getDatabaseName());
        $this->assertSame('rt_rw_digital_test', (string) DB::selectOne('SELECT DATABASE() AS db')->db);
    }

    public function test_three_auth_tables_exist_and_scaffold_name_column_is_gone(): void
    {
        foreach (self::TABLES as $table) {
            $this->assertTrue(Schema::hasTable($table), "Tabel {$table} harus tersedia.");
        }

        // Kolom scaffold `name` sudah dihapus sesuai skema users v1.5.
        $this->assertFalse(Schema::hasColumn('users', 'name'));

        // Kolom framework tidak terhapus.
        $this->assertTrue(Schema::hasColumns('users', ['id', 'email', 'email_verified_at', 'password', 'remember_token', 'created_at', 'updated_at']));
    }

    public function test_column_lists_match_schema_v15_exactly_and_in_order(): void
    {
        $expected = [
            'roles' => ['id', 'code', 'name', 'description', 'is_system', 'created_at', 'updated_at'],
            'users' => ['id', 'household_id', 'username', 'phone_ciphertext', 'phone_hmac', 'email', 'email_verified_at', 'password', 'account_status', 'must_change_password', 'password_changed_at', 'failed_login_count', 'locked_until', 'last_login_at', 'remember_token', 'created_by', 'created_at', 'updated_at', 'deleted_at'],
            'user_roles' => ['id', 'user_id', 'role_id', 'rw_id', 'rt_id', 'valid_from', 'valid_until', 'assignment_status', 'assigned_by', 'created_at', 'updated_at'],
        ];

        foreach ($expected as $table => $columns) {
            $this->assertSame($columns, $this->columnNames($table), "Kolom tabel {$table} tidak sesuai schema v1.5.");
        }
    }

    /**
     * Metadata LENGKAP seluruh kolom roles/users/user_roles.
     * Keputusan timestamp §4: created_at/updated_at nullable tanpa default DB
     * (users mewarisi bentuk timestamps Laravel scaffold) — disengaja.
     * Format entri: kolom => [column_type, nullable, default].
     */
    public function test_full_column_metadata_matches_schema_and_timestamp_policy(): void
    {
        $expected = [
            'roles' => [
                'id' => ['bigint unsigned', false, null],
                'code' => ['varchar(50)', false, null],
                'name' => ['varchar(100)', false, null],
                'description' => ['varchar(255)', true, null],
                'is_system' => ['tinyint(1)', false, '1'],
                'created_at' => ['timestamp', true, null],
                'updated_at' => ['timestamp', true, null],
            ],
            'users' => [
                'id' => ['bigint unsigned', false, null],
                'household_id' => ['bigint unsigned', true, null],
                'username' => ['varchar(60)', true, null],
                'phone_ciphertext' => ['text', true, null],
                'phone_hmac' => ['binary(32)', true, null],
                'email' => ['varchar(190)', true, null],
                'email_verified_at' => ['datetime', true, null],
                'password' => ['varchar(255)', false, null],
                'account_status' => ['varchar(30)', false, 'pending'],
                'must_change_password' => ['tinyint(1)', false, '0'],
                'password_changed_at' => ['datetime', true, null],
                'failed_login_count' => ['smallint unsigned', false, '0'],
                'locked_until' => ['datetime', true, null],
                'last_login_at' => ['datetime', true, null],
                'remember_token' => ['varchar(100)', true, null],
                'created_by' => ['bigint unsigned', true, null],
                'created_at' => ['timestamp', true, null],
                'updated_at' => ['timestamp', true, null],
                'deleted_at' => ['timestamp', true, null],
            ],
            'user_roles' => [
                'id' => ['bigint unsigned', false, null],
                'user_id' => ['bigint unsigned', false, null],
                'role_id' => ['bigint unsigned', false, null],
                'rw_id' => ['bigint unsigned', true, null],
                'rt_id' => ['bigint unsigned', true, null],
                'valid_from' => ['date', true, null],
                'valid_until' => ['date', true, null],
                'assignment_status' => ['varchar(20)', false, 'active'],
                'assigned_by' => ['bigint unsigned', true, null],
                'created_at' => ['timestamp', true, null],
                'updated_at' => ['timestamp', true, null],
            ],
        ];

        foreach ($expected as $table => $columns) {
            $actual = $this->columnsByTable($table);

            $this->assertSame(array_keys($columns), array_keys($actual), "Daftar/urutan kolom {$table} tidak sesuai schema v1.5.");

            foreach ($columns as $column => [$columnType, $nullable, $default]) {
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

        // Keputusan timestamp §4: timestamps nullable tanpa default DB pada ketiga tabel.
        foreach (self::TABLES as $table) {
            $cols = $this->columnsByTable($table);
            $this->assertNull($cols['created_at']->column_default, "{$table}.created_at default harus NULL (timestamps Laravel).");
            $this->assertNull($cols['updated_at']->column_default, "{$table}.updated_at default harus NULL (timestamps Laravel).");
        }
    }

    public function test_unique_indexes_match_schema_and_scaffold_unique_is_removed(): void
    {
        $expected = [
            'roles' => ['uq_roles_code' => ['code']],
            'users' => [
                'uq_users_email' => ['email'],
                'uq_users_household' => ['household_id'],
                'uq_users_phone_hmac' => ['phone_hmac'],
                'uq_users_username' => ['username'],
            ],
            'user_roles' => [
                'uq_user_role_scope' => ['user_id', 'role_id', 'rw_id', 'rt_id', 'assignment_status'],
            ],
        ];

        foreach ($expected as $table => $indexes) {
            $actual = $this->indexesByTable($table, unique: true);
            ksort($actual);

            $this->assertSame($indexes, $actual, "Unique index tabel {$table} tidak sesuai schema v1.5.");
        }

        // Unique scaffold `users_email_unique` sudah diganti `uq_users_email`.
        $legacy = $this->normalizeRows(DB::select(
            "SELECT index_name FROM information_schema.statistics WHERE table_schema = DATABASE() AND table_name = 'users' AND index_name = 'users_email_unique'"
        ));
        $this->assertCount(0, $legacy, 'Index scaffold users_email_unique seharusnya sudah dihapus.');
    }

    public function test_secondary_indexes_match_schema(): void
    {
        $expected = [
            'users' => [
                'idx_users_status' => ['account_status'],
            ],
            'user_roles' => [
                'idx_user_roles_rt' => ['rt_id', 'assignment_status'],
                'idx_user_roles_rw' => ['rw_id', 'assignment_status'],
                'idx_user_roles_user_status' => ['user_id', 'assignment_status'],
            ],
        ];

        foreach ($expected as $table => $indexes) {
            $actual = $this->indexesByTable($table, unique: false);

            foreach ($indexes as $name => $columns) {
                $this->assertArrayHasKey($name, $actual, "Index {$name} tidak ditemukan di tabel {$table}.");
                $this->assertSame($columns, $actual[$name], "Kolom index {$name} tidak sesuai schema v1.5.");
            }
        }

        // roles tidak memiliki index non-unique.
        $this->assertSame([], $this->indexesByTable('roles', unique: false));
    }

    public function test_foreign_keys_match_schema_including_completed_region_population_fks(): void
    {
        $expected = [
            'fk_users_household' => ['users', 'household_id', 'households', 'id', 'RESTRICT'],
            'fk_users_created_by' => ['users', 'created_by', 'users', 'id', 'SET NULL'],
            'fk_user_roles_user' => ['user_roles', 'user_id', 'users', 'id', 'RESTRICT'],
            'fk_user_roles_role' => ['user_roles', 'role_id', 'roles', 'id', 'RESTRICT'],
            'fk_user_roles_rw' => ['user_roles', 'rw_id', 'rws', 'id', 'RESTRICT'],
            'fk_user_roles_rt' => ['user_roles', 'rt_id', 'rts', 'id', 'RESTRICT'],
            'fk_user_roles_assigned_by' => ['user_roles', 'assigned_by', 'users', 'id', 'SET NULL'],
            // Dua FK yang ditunda di Phase 1A.1 kini terpasang (Phase 1A.2.1).
            'fk_resident_events_recorder' => ['resident_events', 'recorded_by', 'users', 'id', 'RESTRICT'],
            'fk_resident_documents_uploader' => ['resident_documents', 'uploaded_by', 'users', 'id', 'SET NULL'],
        ];

        foreach ($expected as $name => [$table, $column, $refTable, $refColumn, $deleteRule]) {
            $row = $this->findForeignKey($name);

            $this->assertNotNull($row, "Foreign key {$name} tidak ditemukan.");
            $this->assertSame($table, (string) $row->table_name, $name);
            $this->assertSame($column, (string) $row->column_name, $name);
            $this->assertSame($refTable, (string) $row->referenced_table_name, $name);
            $this->assertSame($refColumn, (string) $row->referenced_column_name, $name);
            $this->assertSame($deleteRule, (string) $row->delete_rule, "Aturan ON DELETE {$name} tidak sesuai.");
        }
    }

    public function test_stored_files_foreign_keys_are_installed(): void
    {
        // Phase 1A.3b memasang FK menuju stored_files yang ditunda sejak Phase 1A.1.
        $expected = [
            'fk_rws_logo_file' => ['rws', 'logo_file_id', 'stored_files', 'id', 'SET NULL'],
            'fk_resident_documents_file' => ['resident_documents', 'file_id', 'stored_files', 'id', 'RESTRICT'],
        ];

        foreach ($expected as $name => [$table, $column, $refTable, $refColumn, $deleteRule]) {
            $row = $this->findForeignKey($name);

            $this->assertNotNull($row, "Foreign key {$name} tidak ditemukan.");
            $this->assertSame($table, (string) $row->table_name, $name);
            $this->assertSame($column, (string) $row->column_name, $name);
            $this->assertSame($refTable, (string) $row->referenced_table_name, $name);
            $this->assertSame($refColumn, (string) $row->referenced_column_name, $name);
            $this->assertSame($deleteRule, (string) $row->delete_rule, "Aturan ON DELETE {$name} harus {$deleteRule}.");
        }

        // Tipe & nullability kolom lama tidak diubah oleh Phase 1A.3b.
        $logo = $this->columnsByTable('rws')['logo_file_id'];
        $this->assertSame('bigint unsigned', strtolower((string) $logo->column_type));
        $this->assertSame('YES', (string) $logo->is_nullable);

        $file = $this->columnsByTable('resident_documents')['file_id'];
        $this->assertSame('bigint unsigned', strtolower((string) $file->column_type));
        $this->assertSame('NO', (string) $file->is_nullable, 'resident_documents.file_id harus tetap NOT NULL.');

        $this->assertTrue(Schema::hasTable('stored_files'));
    }

    public function test_check_constraints_exist_and_target_expected_columns(): void
    {
        $expected = [
            'chk_users_status' => ['users', 'account_status'],
            'chk_user_roles_dates' => ['user_roles', 'valid_until'],
            'chk_user_roles_status' => ['user_roles', 'assignment_status'],
        ];

        foreach ($expected as $name => [$table, $column]) {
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
            $this->assertStringContainsString($column, strtolower((string) $row->check_clause), "CHECK {$name} harus menyasar kolom {$column}.");
        }
    }

    public function test_tables_use_innodb_and_utf8mb4_unicode_ci(): void
    {
        foreach (self::TABLES as $table) {
            $raw = DB::selectOne('SELECT engine, table_collation FROM information_schema.tables WHERE table_schema = DATABASE() AND table_name = ?', [$table]);
            $row = $raw === null ? null : $this->normalizeRow($raw);

            $this->assertNotNull($row, "Metadata tabel {$table} tidak ditemukan.");
            $this->assertSame('InnoDB', (string) $row->engine, "{$table} harus InnoDB.");
            $this->assertSame('utf8mb4_unicode_ci', (string) $row->table_collation, "{$table} harus utf8mb4_unicode_ci.");
        }
    }

    public function test_framework_tables_are_preserved(): void
    {
        foreach (['password_reset_tokens', 'sessions', 'personal_access_tokens', 'cache', 'jobs'] as $table) {
            $this->assertTrue(Schema::hasTable($table), "Tabel framework {$table} harus dipertahankan.");
        }
    }
}
