<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

/**
 * Phase 1A.1/1A.3b — verifikasi STRUKTUR database 7 tabel region & population
 * terhadap schema_mysql_v1.5.sql (kolom, tipe, PK, unique, index, FK, CHECK),
 * termasuk FK file `fk_rws_logo_file` dan `fk_resident_documents_file` yang
 * dipasang Phase 1A.3b.
 *
 * Berjalan di MySQL (rt_rw_digital_test) melalui RefreshDatabase.
 */
class RegionPopulationSchemaTest extends TestCase
{
    use RefreshDatabase;

    private const TABLES = [
        'rws',
        'rts',
        'houses',
        'households',
        'residents',
        'resident_events',
        'resident_documents',
    ];

    /**
     * Sanity check tambahan. Pengaman utama database uji adalah preflight di
     * Tests\TestCase::setUpTraits() yang berjalan SEBELUM RefreshDatabase di-boot
     * (lihat DatabaseSafetyGuardTest); test ini memastikan lingkungan uji tetap benar.
     */
    public function test_schema_tests_run_against_mysql_test_database(): void
    {
        $this->assertSame('mysql', DB::connection()->getDriverName());
        $this->assertSame('rt_rw_digital_test', DB::connection()->getDatabaseName());
        $this->assertSame('rt_rw_digital_test', (string) DB::selectOne('SELECT DATABASE() AS db')->db);

        $version = (string) DB::selectOne('SELECT VERSION() AS v')->v;
        $numeric = (string) preg_replace('/^(\d+\.\d+\.\d+).*/', '$1', $version);
        $this->assertTrue(version_compare($numeric, '8.0.16', '>='), "MySQL {$version} harus >= 8.0.16 (CHECK ditegakkan).");
    }

    public function test_seven_region_population_tables_exist(): void
    {
        foreach (self::TABLES as $table) {
            $this->assertTrue(Schema::hasTable($table), "Tabel {$table} harus tersedia.");
        }
    }

    public function test_table_columns_match_schema_v15_exactly_and_in_order(): void
    {
        $expected = [
            'rws' => ['id', 'code', 'name', 'village_name', 'subdistrict_name', 'regency_name', 'province_name', 'address', 'phone', 'email', 'logo_file_id', 'is_active', 'created_at', 'updated_at'],
            'rts' => ['id', 'rw_id', 'rt_number', 'name', 'address_description', 'is_active', 'created_at', 'updated_at'],
            'houses' => ['id', 'rt_id', 'house_code', 'street_name', 'house_number', 'block_name', 'address_detail', 'occupancy_status', 'notes', 'created_at', 'updated_at'],
            'households' => ['id', 'rw_id', 'rt_id', 'house_id', 'kk_number_ciphertext', 'kk_number_hmac', 'head_resident_id', 'household_status', 'address_override', 'moved_in_at', 'moved_out_at', 'notes', 'created_at', 'updated_at', 'deleted_at'],
            'residents' => ['id', 'rw_id', 'household_id', 'nik_ciphertext', 'nik_hmac', 'full_name', 'gender', 'birth_place', 'birth_date', 'marital_status', 'occupation', 'relationship_to_head', 'phone_ciphertext', 'phone_hmac', 'resident_status', 'is_household_head', 'notes', 'created_at', 'updated_at', 'deleted_at'],
            'resident_events' => ['id', 'resident_id', 'event_type', 'event_date', 'origin_address', 'destination_address', 'destination_rt_id', 'notes', 'recorded_by', 'created_at'],
            'resident_documents' => ['id', 'resident_id', 'resident_event_id', 'document_type', 'file_id', 'document_date', 'notes', 'uploaded_by', 'created_at'],
        ];

        foreach ($expected as $table => $columns) {
            $this->assertSame($columns, $this->columnNames($table), "Kolom tabel {$table} tidak sesuai schema v1.5.");
        }
    }

    /**
     * MySQL 8 mengembalikan nama kolom information_schema dalam huruf besar
     * (mis. COLUMN_NAME); normalisasi ke huruf kecil agar akses properti konsisten.
     */
    private function normalizeRow(object $row): object
    {
        $normalized = new \stdClass;
        foreach (array_change_key_case((array) $row, CASE_LOWER) as $key => $value) {
            $normalized->{$key} = $value;
        }

        return $normalized;
    }

    /**
     * @param  array<int, object>  $rows
     * @return list<object>
     */
    private function normalizeRows(array $rows): array
    {
        return array_map(fn (object $row): object => $this->normalizeRow($row), $rows);
    }

    /**
     * @return list<string>
     */
    private function columnNames(string $table): array
    {
        return array_map(
            static fn (object $row): string => (string) $row->column_name,
            $this->normalizeRows(DB::select(
                'SELECT column_name FROM information_schema.columns WHERE table_schema = DATABASE() AND table_name = ? ORDER BY ordinal_position',
                [$table]
            ))
        );
    }

    /**
     * @return array<string, object>
     */
    private function columnsByTable(string $table): array
    {
        $rows = $this->normalizeRows(DB::select(
            'SELECT column_name, column_type, data_type, is_nullable, column_default, extra FROM information_schema.columns WHERE table_schema = DATABASE() AND table_name = ?',
            [$table]
        ));

        $map = [];
        foreach ($rows as $row) {
            $map[(string) $row->column_name] = $row;
        }

        return $map;
    }

    public function test_primary_keys_are_bigint_unsigned_auto_increment(): void
    {
        foreach (self::TABLES as $table) {
            $column = $this->columnsByTable($table)['id'];

            $this->assertSame('bigint unsigned', (string) $column->column_type, "{$table}.id harus BIGINT UNSIGNED.");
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

    public function test_unique_indexes_match_schema(): void
    {
        $expected = [
            'rws' => ['uq_rws_code' => ['code']],
            'rts' => ['uq_rts_rw_number' => ['rw_id', 'rt_number']],
            'houses' => ['uq_houses_rt_code' => ['rt_id', 'house_code']],
            'households' => ['uq_households_rw_kk_hmac' => ['rw_id', 'kk_number_hmac']],
            'residents' => ['uq_residents_rw_nik_hmac' => ['rw_id', 'nik_hmac']],
            'resident_events' => [],
            'resident_documents' => [],
        ];

        foreach ($expected as $table => $indexes) {
            $actual = [];
            $rows = $this->normalizeRows(DB::select(
                'SELECT index_name, column_name FROM information_schema.statistics WHERE table_schema = DATABASE() AND table_name = ? AND non_unique = 0 AND index_name <> ? ORDER BY index_name, seq_in_index',
                [$table, 'PRIMARY']
            ));
            foreach ($rows as $row) {
                $actual[(string) $row->index_name][] = (string) $row->column_name;
            }
            ksort($actual);

            $this->assertSame($indexes, $actual, "Unique index tabel {$table} tidak sesuai schema v1.5.");
        }
    }

    public function test_secondary_indexes_match_schema(): void
    {
        $expected = [
            'rws' => ['idx_rws_active' => ['is_active']],
            'rts' => ['idx_rts_rw_active' => ['rw_id', 'is_active']],
            'houses' => ['idx_houses_rt_status' => ['rt_id', 'occupancy_status']],
            'households' => [
                'idx_households_rt_status' => ['rt_id', 'household_status'],
                'idx_households_house' => ['house_id'],
                'idx_households_head' => ['head_resident_id'],
            ],
            'residents' => [
                'idx_residents_household' => ['household_id'],
                'idx_residents_name' => ['full_name'],
                'idx_residents_status' => ['resident_status'],
                'idx_residents_birth_date' => ['birth_date'],
            ],
            'resident_events' => [
                'idx_resident_events_resident_date' => ['resident_id', 'event_date'],
                'idx_resident_events_type_date' => ['event_type', 'event_date'],
            ],
            'resident_documents' => [
                'idx_resident_documents_resident' => ['resident_id', 'document_type'],
                'idx_resident_documents_event' => ['resident_event_id'],
            ],
        ];

        foreach ($expected as $table => $indexes) {
            $actual = [];
            $rows = $this->normalizeRows(DB::select(
                'SELECT index_name, column_name FROM information_schema.statistics WHERE table_schema = DATABASE() AND table_name = ? AND non_unique = 1 ORDER BY index_name, seq_in_index',
                [$table]
            ));
            foreach ($rows as $row) {
                $actual[(string) $row->index_name][] = (string) $row->column_name;
            }

            foreach ($indexes as $name => $columns) {
                $this->assertArrayHasKey($name, $actual, "Index {$name} tidak ditemukan di tabel {$table}.");
                $this->assertSame($columns, $actual[$name], "Kolom index {$name} tidak sesuai schema v1.5.");
            }
        }
    }

    public function test_internal_foreign_keys_exist_with_expected_delete_rules(): void
    {
        $expected = [
            'fk_rts_rw' => ['rts', 'rw_id', 'rws', 'id', 'RESTRICT'],
            'fk_houses_rt' => ['houses', 'rt_id', 'rts', 'id', 'RESTRICT'],
            'fk_households_rw' => ['households', 'rw_id', 'rws', 'id', 'RESTRICT'],
            'fk_households_rt' => ['households', 'rt_id', 'rts', 'id', 'RESTRICT'],
            'fk_households_house' => ['households', 'house_id', 'houses', 'id', 'SET NULL'],
            'fk_residents_rw' => ['residents', 'rw_id', 'rws', 'id', 'RESTRICT'],
            'fk_residents_household' => ['residents', 'household_id', 'households', 'id', 'RESTRICT'],
            'fk_households_head_resident' => ['households', 'head_resident_id', 'residents', 'id', 'SET NULL'],
            'fk_resident_events_resident' => ['resident_events', 'resident_id', 'residents', 'id', 'RESTRICT'],
            'fk_resident_events_destination_rt' => ['resident_events', 'destination_rt_id', 'rts', 'id', 'RESTRICT'],
            'fk_resident_documents_resident' => ['resident_documents', 'resident_id', 'residents', 'id', 'RESTRICT'],
            'fk_resident_documents_event' => ['resident_documents', 'resident_event_id', 'resident_events', 'id', 'RESTRICT'],
            // Phase 1A.3b — FK menuju stored_files.
            'fk_rws_logo_file' => ['rws', 'logo_file_id', 'stored_files', 'id', 'SET NULL'],
            'fk_resident_documents_file' => ['resident_documents', 'file_id', 'stored_files', 'id', 'RESTRICT'],
        ];

        foreach ($expected as $name => [$table, $column, $refTable, $refColumn, $deleteRule]) {
            $raw = DB::selectOne(
                'SELECT kcu.table_name, kcu.column_name, kcu.referenced_table_name, kcu.referenced_column_name, rc.delete_rule
                   FROM information_schema.key_column_usage kcu
                   JOIN information_schema.referential_constraints rc
                     ON rc.constraint_schema = kcu.constraint_schema AND rc.constraint_name = kcu.constraint_name
                  WHERE kcu.table_schema = DATABASE() AND kcu.constraint_name = ?',
                [$name]
            );
            $row = $raw === null ? null : $this->normalizeRow($raw);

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
        // Phase 1A.2.1 menyelesaikan fk_resident_events_recorder & fk_resident_documents_uploader
        // (→ users.id); Phase 1A.3b menyelesaikan FK menuju stored_files.
        $installed = [
            ['rws', 'logo_file_id', 'bigint unsigned', 'YES'],
            ['resident_documents', 'file_id', 'bigint unsigned', 'NO'],
        ];

        foreach ($installed as [$table, $column, $columnType, $nullable]) {
            $row = DB::selectOne(
                'SELECT COUNT(*) AS c FROM information_schema.key_column_usage WHERE table_schema = DATABASE() AND table_name = ? AND column_name = ? AND referenced_table_name IS NOT NULL',
                [$table, $column]
            );

            $this->assertSame(1, (int) $row->c, "FK {$table}.{$column} harus terpasang sejak Phase 1A.3b.");

            $meta = $this->columnsByTable($table)[$column];
            $this->assertSame($columnType, strtolower((string) $meta->column_type), "{$table}.{$column}: tipe kolom tidak boleh berubah.");
            $this->assertSame($nullable, (string) $meta->is_nullable, "{$table}.{$column}: nullability tidak boleh berubah.");
        }

        // Tabel target FK tersedia sejak Phase 1A.3a.
        $this->assertTrue(Schema::hasTable('stored_files'));
    }

    public function test_check_constraints_exist_and_target_expected_columns(): void
    {
        $expected = [
            'chk_households_status' => ['households', 'household_status'],
            'chk_residents_gender' => ['residents', 'gender'],
            'chk_residents_status' => ['residents', 'resident_status'],
            'chk_resident_events_type' => ['resident_events', 'event_type'],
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

    public function test_hmac_columns_are_binary_32(): void
    {
        $expected = [
            ['households', 'kk_number_hmac'],
            ['residents', 'nik_hmac'],
            ['residents', 'phone_hmac'],
        ];

        foreach ($expected as [$table, $column]) {
            $col = $this->columnsByTable($table)[$column];

            $this->assertSame('binary', strtolower((string) $col->data_type), "{$table}.{$column} harus bertipe BINARY.");
            $this->assertSame('binary(32)', strtolower((string) $col->column_type), "{$table}.{$column} harus BINARY(32), bukan BLOB.");
            $this->assertSame('YES', (string) $col->is_nullable, "{$table}.{$column} harus nullable.");
        }
    }

    public function test_ciphertext_columns_are_text(): void
    {
        $expected = [
            ['households', 'kk_number_ciphertext'],
            ['residents', 'nik_ciphertext'],
            ['residents', 'phone_ciphertext'],
        ];

        foreach ($expected as [$table, $column]) {
            $col = $this->columnsByTable($table)[$column];

            $this->assertSame('text', strtolower((string) $col->data_type), "{$table}.{$column} harus TEXT.");
            $this->assertSame('YES', (string) $col->is_nullable, "{$table}.{$column} harus nullable.");
        }
    }

    public function test_no_plaintext_identity_columns_exist(): void
    {
        $forbidden = ['nik', 'nik_number', 'kk_number', 'no_kk', 'phone', 'phone_number', 'no_hp', 'nomor_hp'];

        foreach (['households', 'residents'] as $table) {
            $actual = $this->columnNames($table);
            foreach ($forbidden as $column) {
                $this->assertNotContains($column, $actual, "Kolom plaintext {$table}.{$column} tidak boleh ada.");
            }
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

    public function test_default_values_match_schema(): void
    {
        $expected = [
            ['rws', 'is_active', '1'],
            ['rts', 'is_active', '1'],
            ['houses', 'occupancy_status', 'occupied'],
            ['households', 'household_status', 'active'],
            ['residents', 'resident_status', 'active'],
            ['residents', 'is_household_head', '0'],
        ];

        foreach ($expected as [$table, $column, $default]) {
            $col = $this->columnsByTable($table)[$column];
            $actual = trim((string) $col->column_default, "'");

            $this->assertSame($default, $actual, "Default {$table}.{$column} tidak sesuai.");
        }
    }

    /**
     * Metadata LENGKAP seluruh kolom 7 tabel terhadap schema_mysql_v1.5.sql:
     * column_type + panjang VARCHAR/CHAR, data_type, nullability, default value,
     * auto_increment, unsigned, tipe tanggal/timestamp, HMAC BINARY(32), ciphertext TEXT.
     *
     * Keputusan timestamp (MIGRATION_STRATEGY.md §4 — disengaja, bukan penyimpangan):
     *  - tabel ber-updated_at memakai timestamps Laravel nullable TANPA default DB
     *    (created_at/updated_at: timestamp NULL, default NULL);
     *  - resident_events & resident_documents memakai created_at DEFAULT CURRENT_TIMESTAMP.
     *
     * Format entri: kolom => [column_type, nullable, default].
     */
    public function test_full_column_metadata_matches_schema_and_timestamp_policy(): void
    {
        $expected = [
            'rws' => [
                'id' => ['bigint unsigned', false, null],
                'code' => ['varchar(20)', false, null],
                'name' => ['varchar(100)', false, null],
                'village_name' => ['varchar(120)', true, null],
                'subdistrict_name' => ['varchar(120)', true, null],
                'regency_name' => ['varchar(120)', true, null],
                'province_name' => ['varchar(120)', true, null],
                'address' => ['text', true, null],
                'phone' => ['varchar(30)', true, null],
                'email' => ['varchar(190)', true, null],
                'logo_file_id' => ['bigint unsigned', true, null],
                'is_active' => ['tinyint(1)', false, '1'],
                'created_at' => ['timestamp', true, null],
                'updated_at' => ['timestamp', true, null],
            ],
            'rts' => [
                'id' => ['bigint unsigned', false, null],
                'rw_id' => ['bigint unsigned', false, null],
                'rt_number' => ['varchar(10)', false, null],
                'name' => ['varchar(100)', true, null],
                'address_description' => ['text', true, null],
                'is_active' => ['tinyint(1)', false, '1'],
                'created_at' => ['timestamp', true, null],
                'updated_at' => ['timestamp', true, null],
            ],
            'houses' => [
                'id' => ['bigint unsigned', false, null],
                'rt_id' => ['bigint unsigned', false, null],
                'house_code' => ['varchar(40)', true, null],
                'street_name' => ['varchar(150)', true, null],
                'house_number' => ['varchar(30)', true, null],
                'block_name' => ['varchar(30)', true, null],
                'address_detail' => ['text', true, null],
                'occupancy_status' => ['varchar(30)', false, 'occupied'],
                'notes' => ['text', true, null],
                'created_at' => ['timestamp', true, null],
                'updated_at' => ['timestamp', true, null],
            ],
            'households' => [
                'id' => ['bigint unsigned', false, null],
                'rw_id' => ['bigint unsigned', false, null],
                'rt_id' => ['bigint unsigned', false, null],
                'house_id' => ['bigint unsigned', true, null],
                'kk_number_ciphertext' => ['text', true, null],
                'kk_number_hmac' => ['binary(32)', true, null],
                'head_resident_id' => ['bigint unsigned', true, null],
                'household_status' => ['varchar(30)', false, 'active'],
                'address_override' => ['text', true, null],
                'moved_in_at' => ['date', true, null],
                'moved_out_at' => ['date', true, null],
                'notes' => ['text', true, null],
                'created_at' => ['timestamp', true, null],
                'updated_at' => ['timestamp', true, null],
                'deleted_at' => ['timestamp', true, null],
            ],
            'residents' => [
                'id' => ['bigint unsigned', false, null],
                'rw_id' => ['bigint unsigned', false, null],
                'household_id' => ['bigint unsigned', true, null],
                'nik_ciphertext' => ['text', true, null],
                'nik_hmac' => ['binary(32)', true, null],
                'full_name' => ['varchar(160)', false, null],
                'gender' => ['char(1)', true, null],
                'birth_place' => ['varchar(100)', true, null],
                'birth_date' => ['date', true, null],
                'marital_status' => ['varchar(30)', true, null],
                'occupation' => ['varchar(120)', true, null],
                'relationship_to_head' => ['varchar(40)', true, null],
                'phone_ciphertext' => ['text', true, null],
                'phone_hmac' => ['binary(32)', true, null],
                'resident_status' => ['varchar(30)', false, 'active'],
                'is_household_head' => ['tinyint(1)', false, '0'],
                'notes' => ['text', true, null],
                'created_at' => ['timestamp', true, null],
                'updated_at' => ['timestamp', true, null],
                'deleted_at' => ['timestamp', true, null],
            ],
            'resident_events' => [
                'id' => ['bigint unsigned', false, null],
                'resident_id' => ['bigint unsigned', false, null],
                'event_type' => ['varchar(20)', false, null],
                'event_date' => ['date', false, null],
                'origin_address' => ['text', true, null],
                'destination_address' => ['text', true, null],
                'destination_rt_id' => ['bigint unsigned', true, null],
                'notes' => ['text', true, null],
                'recorded_by' => ['bigint unsigned', false, null],
                'created_at' => ['timestamp', false, 'CURRENT_TIMESTAMP'],
            ],
            'resident_documents' => [
                'id' => ['bigint unsigned', false, null],
                'resident_id' => ['bigint unsigned', false, null],
                'resident_event_id' => ['bigint unsigned', true, null],
                'document_type' => ['varchar(50)', false, null],
                'file_id' => ['bigint unsigned', false, null],
                'document_date' => ['date', true, null],
                'notes' => ['text', true, null],
                'uploaded_by' => ['bigint unsigned', true, null],
                'created_at' => ['timestamp', false, 'CURRENT_TIMESTAMP'],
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

        // Keputusan timestamp (MIGRATION_STRATEGY §4 — disengaja):
        // tabel ber-updated_at: created_at/updated_at nullable tanpa default DB;
        // resident_events & resident_documents: created_at DEFAULT CURRENT_TIMESTAMP.
        foreach (['rws', 'rts', 'houses', 'households', 'residents'] as $table) {
            $cols = $this->columnsByTable($table);
            $this->assertNull($cols['created_at']->column_default, "{$table}.created_at default harus NULL (timestamps Laravel).");
            $this->assertNull($cols['updated_at']->column_default, "{$table}.updated_at default harus NULL (timestamps Laravel).");
        }

        foreach (['resident_events', 'resident_documents'] as $table) {
            $createdAt = $this->columnsByTable($table)['created_at'];
            $this->assertSame('CURRENT_TIMESTAMP', trim((string) $createdAt->column_default, "'"), "{$table}.created_at harus DEFAULT CURRENT_TIMESTAMP.");
            $this->assertStringContainsString('default_generated', strtolower((string) $createdAt->extra), "{$table}.created_at harus DEFAULT_GENERATED.");
        }
    }
}
