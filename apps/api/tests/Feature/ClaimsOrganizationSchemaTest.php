<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\Support\InspectsMySqlSchema;
use Tests\TestCase;

/**
 * Phase 1A.2.2 — verifikasi STRUKTUR database tabel `kk_claims`,
 * `organization_positions`, dan `officer_terms`, termasuk metadata lengkap,
 * index/unique, FK (termasuk FK file Phase 1A.3b), dan CHECK constraint.
 * Berjalan di MySQL (rt_rw_digital_test) lewat RefreshDatabase + preflight
 * safety guard.
 */
class ClaimsOrganizationSchemaTest extends TestCase
{
    use InspectsMySqlSchema;
    use RefreshDatabase;

    private const TABLES = ['kk_claims', 'organization_positions', 'officer_terms'];

    public function test_claims_organization_tests_run_against_mysql_test_database(): void
    {
        $this->assertSame('mysql', DB::connection()->getDriverName());
        $this->assertSame('rt_rw_digital_test', DB::connection()->getDatabaseName());
        $this->assertSame('rt_rw_digital_test', (string) DB::selectOne('SELECT DATABASE() AS db')->db);
    }

    public function test_three_group_two_remaining_tables_exist(): void
    {
        foreach (self::TABLES as $table) {
            $this->assertTrue(Schema::hasTable($table), "Tabel {$table} harus tersedia.");
        }

        // Tabel di luar ruang lingkup fase ini tidak boleh ikut dibuat
        // (`stored_files` kini tersedia sejak Phase 1A.3a — di luar fase ini).
        $this->assertFalse(Schema::hasTable('kk_claim_histories'));
    }

    public function test_column_lists_match_schema_v15_exactly_and_in_order(): void
    {
        $expected = [
            'kk_claims' => [
                'id',
                'user_id',
                'claim_type',
                'requested_household_id',
                'requested_house_id',
                'active_household_id',
                'active_claim_hmac',
                'requested_rt_id',
                'requested_kk_ciphertext',
                'requested_kk_hmac',
                'claimant_name',
                'proposed_address',
                'claimant_nik_ciphertext',
                'claimant_nik_hmac',
                'status',
                'review_notes',
                'reviewed_by',
                'reviewed_at',
                'approved_household_id',
                'created_at',
                'updated_at',
            ],
            'organization_positions' => [
                'id',
                'rw_id',
                'rt_id',
                'position_name',
                'scope_type',
                'sort_order',
                'is_public',
                'created_at',
                'updated_at',
            ],
            'officer_terms' => [
                'id',
                'position_id',
                'user_id',
                'display_name',
                'term_start',
                'term_end',
                'public_phone',
                'photo_file_id',
                'notes',
                'created_at',
                'updated_at',
            ],
        ];

        foreach ($expected as $table => $columns) {
            $this->assertSame($columns, $this->columnNames($table), "Kolom tabel {$table} tidak sesuai schema v1.5.");
        }
    }

    /**
     * Metadata LENGKAP seluruh kolom tiga tabel.
     * Keputusan timestamp §4: created_at/updated_at nullable tanpa default DB
     * (MIGRATION_STRATEGY §4) — disengaja, berbeda dari teks DDL v1.5.
     * Format entri: kolom => [column_type, nullable, default].
     */
    public function test_full_column_metadata_matches_schema_and_timestamp_policy(): void
    {
        $expected = [
            'kk_claims' => [
                'id' => ['bigint unsigned', false, null],
                'user_id' => ['bigint unsigned', false, null],
                'claim_type' => ['varchar(20)', false, 'existing'],
                'requested_household_id' => ['bigint unsigned', true, null],
                'requested_house_id' => ['bigint unsigned', true, null],
                'active_household_id' => ['bigint unsigned', true, null],
                'active_claim_hmac' => ['binary(32)', true, null],
                'requested_rt_id' => ['bigint unsigned', false, null],
                'requested_kk_ciphertext' => ['text', true, null],
                'requested_kk_hmac' => ['binary(32)', true, null],
                'claimant_name' => ['varchar(160)', false, null],
                'proposed_address' => ['text', true, null],
                'claimant_nik_ciphertext' => ['text', true, null],
                'claimant_nik_hmac' => ['binary(32)', true, null],
                'status' => ['varchar(30)', false, 'pending'],
                'review_notes' => ['text', true, null],
                'reviewed_by' => ['bigint unsigned', true, null],
                'reviewed_at' => ['datetime', true, null],
                'approved_household_id' => ['bigint unsigned', true, null],
                'created_at' => ['timestamp', true, null],
                'updated_at' => ['timestamp', true, null],
            ],
            'organization_positions' => [
                'id' => ['bigint unsigned', false, null],
                'rw_id' => ['bigint unsigned', false, null],
                'rt_id' => ['bigint unsigned', true, null],
                'position_name' => ['varchar(120)', false, null],
                'scope_type' => ['varchar(10)', false, null],
                'sort_order' => ['smallint', false, '0'],
                'is_public' => ['tinyint(1)', false, '1'],
                'created_at' => ['timestamp', true, null],
                'updated_at' => ['timestamp', true, null],
            ],
            'officer_terms' => [
                'id' => ['bigint unsigned', false, null],
                'position_id' => ['bigint unsigned', false, null],
                'user_id' => ['bigint unsigned', true, null],
                'display_name' => ['varchar(160)', false, null],
                'term_start' => ['date', false, null],
                'term_end' => ['date', true, null],
                'public_phone' => ['varchar(30)', true, null],
                'photo_file_id' => ['bigint unsigned', true, null],
                'notes' => ['text', true, null],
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

        // Keputusan timestamp §4: nullable tanpa default DB pada ketiga tabel.
        foreach (self::TABLES as $table) {
            $cols = $this->columnsByTable($table);
            $this->assertNull($cols['created_at']->column_default, "{$table}.created_at default harus NULL (timestamps Laravel).");
            $this->assertNull($cols['updated_at']->column_default, "{$table}.updated_at default harus NULL (timestamps Laravel).");
            $this->assertStringNotContainsString('on update', strtolower((string) $cols['updated_at']->extra), "{$table}.updated_at tidak boleh ON UPDATE CURRENT_TIMESTAMP.");
        }
    }

    public function test_unique_indexes_match_schema(): void
    {
        $this->assertSame(
            [
                'uq_kk_claims_active_hmac' => ['active_claim_hmac'],
                'uq_kk_claims_active_household' => ['active_household_id'],
            ],
            $this->indexesByTable('kk_claims', unique: true),
            'Unique index tabel kk_claims tidak sesuai schema v1.5.'
        );

        // organization_positions & officer_terms tidak punya unique index bisnis.
        $this->assertSame([], $this->indexesByTable('organization_positions', unique: true));
        $this->assertSame([], $this->indexesByTable('officer_terms', unique: true));
    }

    public function test_secondary_indexes_match_schema(): void
    {
        $expected = [
            'kk_claims' => [
                'idx_kk_claims_kk_hmac' => ['requested_kk_hmac'],
                'idx_kk_claims_rt_status' => ['requested_rt_id', 'status'],
                'idx_kk_claims_user_status' => ['user_id', 'status'],
            ],
            'organization_positions' => [
                'idx_positions_scope' => ['rw_id', 'scope_type', 'rt_id', 'sort_order'],
            ],
            'officer_terms' => [
                'idx_officer_terms_position' => ['position_id', 'term_start', 'term_end'],
                'idx_officer_terms_user' => ['user_id'],
            ],
        ];

        foreach ($expected as $table => $indexes) {
            $actual = $this->indexesByTable($table, unique: false);

            foreach ($indexes as $name => $columns) {
                $this->assertArrayHasKey($name, $actual, "Index {$name} tidak ditemukan di tabel {$table}.");
                $this->assertSame($columns, $actual[$name], "Kolom index {$name} tidak sesuai schema v1.5.");
            }
        }
    }

    public function test_foreign_keys_match_schema(): void
    {
        $expected = [
            'fk_kk_claims_user' => ['kk_claims', 'user_id', 'users', 'id', 'RESTRICT'],
            'fk_kk_claims_requested_household' => ['kk_claims', 'requested_household_id', 'households', 'id', 'RESTRICT'],
            'fk_kk_claims_requested_house' => ['kk_claims', 'requested_house_id', 'houses', 'id', 'SET NULL'],
            'fk_kk_claims_active_household' => ['kk_claims', 'active_household_id', 'households', 'id', 'RESTRICT'],
            'fk_kk_claims_requested_rt' => ['kk_claims', 'requested_rt_id', 'rts', 'id', 'RESTRICT'],
            'fk_kk_claims_approved_household' => ['kk_claims', 'approved_household_id', 'households', 'id', 'RESTRICT'],
            'fk_kk_claims_reviewed_by' => ['kk_claims', 'reviewed_by', 'users', 'id', 'SET NULL'],
            'fk_positions_rw' => ['organization_positions', 'rw_id', 'rws', 'id', 'RESTRICT'],
            'fk_positions_rt' => ['organization_positions', 'rt_id', 'rts', 'id', 'RESTRICT'],
            'fk_officer_terms_position' => ['officer_terms', 'position_id', 'organization_positions', 'id', 'RESTRICT'],
            'fk_officer_terms_user' => ['officer_terms', 'user_id', 'users', 'id', 'SET NULL'],
            // Phase 1A.3b — FK menuju stored_files.
            'fk_officer_terms_photo' => ['officer_terms', 'photo_file_id', 'stored_files', 'id', 'SET NULL'],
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

    public function test_officer_terms_photo_foreign_key_is_installed(): void
    {
        // Phase 1A.3b memasang fk_officer_terms_photo yang ditunda sejak Phase 1A.2.2.
        $row = DB::selectOne(
            'SELECT COUNT(*) AS c FROM information_schema.key_column_usage WHERE table_schema = DATABASE() AND table_name = ? AND column_name = ? AND referenced_table_name IS NOT NULL',
            ['officer_terms', 'photo_file_id']
        );

        $this->assertSame(1, (int) $row->c, 'FK officer_terms.photo_file_id harus terpasang sejak Phase 1A.3b.');

        $foreignKey = $this->findForeignKey('fk_officer_terms_photo');

        $this->assertNotNull($foreignKey, 'Foreign key fk_officer_terms_photo tidak ditemukan.');
        $this->assertSame('officer_terms', (string) $foreignKey->table_name);
        $this->assertSame('photo_file_id', (string) $foreignKey->column_name);
        $this->assertSame('stored_files', (string) $foreignKey->referenced_table_name);
        $this->assertSame('id', (string) $foreignKey->referenced_column_name);
        $this->assertSame('SET NULL', (string) $foreignKey->delete_rule, 'Aturan ON DELETE fk_officer_terms_photo harus SET NULL.');

        // Kolom tetap ada, nullable, dan tipenya tidak diubah oleh Phase 1A.3b.
        $this->assertTrue(Schema::hasColumn('officer_terms', 'photo_file_id'));

        $photo = $this->columnsByTable('officer_terms')['photo_file_id'];
        $this->assertSame('bigint unsigned', strtolower((string) $photo->column_type));
        $this->assertSame('YES', (string) $photo->is_nullable);
    }

    public function test_check_constraints_exist_and_target_expected_columns(): void
    {
        $expected = [
            'chk_kk_claim_type' => ['kk_claims', 'claim_type'],
            'chk_kk_claim_status' => ['kk_claims', 'status'],
            'chk_positions_scope' => ['organization_positions', 'scope_type'],
            'chk_officer_terms_dates' => ['officer_terms', 'term_start'],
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

    public function test_upstream_tables_remain_intact(): void
    {
        // Fase ini hanya menambah tabel; tabel Phase 1A.1/1A.2.1 tetap utuh.
        foreach (['rws', 'rts', 'houses', 'households', 'residents', 'roles', 'users', 'user_roles'] as $table) {
            $this->assertTrue(Schema::hasTable($table), "Tabel {$table} dari fase sebelumnya harus tetap ada.");
        }
    }
}
