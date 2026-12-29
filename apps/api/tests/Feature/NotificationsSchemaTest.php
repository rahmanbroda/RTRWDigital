<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\Support\InspectsMySqlSchema;
use Tests\TestCase;

/**
 * Phase 1A.3e — verifikasi STRUKTUR database tabel `notifications`:
 * kolom & metadata lengkap (tipe, panjang, nullability, default), primary
 * key, index baseline, FK + ON DELETE rule, CHECK constraint, engine/
 * collation, dan kebijakan timestamp §4 (tabel tanpa `updated_at` →
 * `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP).
 *
 * Inspeksi memakai metadata information_schema (bukan hanya
 * Schema::hasTable()). Berjalan di MySQL (rt_rw_digital_test) lewat
 * RefreshDatabase + preflight safety guard (TestDatabaseSafetyGuard
 * berjalan SEBELUM RefreshDatabase).
 */
class NotificationsSchemaTest extends TestCase
{
    use InspectsMySqlSchema;
    use RefreshDatabase;

    public function test_notifications_tests_run_against_mysql_test_database(): void
    {
        $this->assertSame('mysql', DB::connection()->getDriverName());
        $this->assertSame('rt_rw_digital_test', DB::connection()->getDatabaseName());
        $this->assertSame('rt_rw_digital_test', (string) DB::selectOne('SELECT DATABASE() AS db')->db);
    }

    public function test_notifications_table_exists_and_previous_phase_tables_are_still_available(): void
    {
        $this->assertTrue(Schema::hasTable('notifications'), 'Tabel notifications harus tersedia mulai Phase 1A.3e.');

        // Tabel fase sebelumnya (1A.1–1A.3a–1A.3d) harus tetap tersedia dan
        // tidak berubah strukturnya karena fase ini (aditif, non-destruktif).
        foreach ([
            'rws', 'rts', 'houses', 'households', 'residents', 'resident_events', 'resident_documents',
            'roles', 'users', 'user_roles', 'kk_claims', 'organization_positions', 'officer_terms',
            'stored_files', 'settings', 'audit_logs',
        ] as $table) {
            $this->assertTrue(Schema::hasTable($table), "Tabel {$table} fase sebelumnya harus tetap tersedia.");
        }
    }

    public function test_column_list_matches_schema_v15_exactly_and_in_order(): void
    {
        $expected = [
            'id',
            'user_id',
            'notification_type',
            'title',
            'message',
            'target_type',
            'target_id',
            'priority',
            'read_at',
            'created_at',
        ];

        $this->assertSame($expected, $this->columnNames('notifications'), 'Kolom tabel notifications tidak sesuai baseline.');
    }

    /**
     * Metadata LENGKAP seluruh kolom tabel notifications (10 kolom).
     *
     * Format entri: kolom => [column_type, nullable, default].
     */
    public function test_full_column_metadata_matches_specification(): void
    {
        $expected = [
            'id' => ['bigint unsigned', false, null],
            'user_id' => ['bigint unsigned', false, null],
            'notification_type' => ['varchar(50)', false, null],
            'title' => ['varchar(180)', false, null],
            'message' => ['text', false, null],
            'target_type' => ['varchar(80)', true, null],
            'target_id' => ['bigint unsigned', true, null],
            'priority' => ['varchar(15)', false, 'normal'],
            'read_at' => ['datetime', true, null],
            // §4: tabel tanpa updated_at → created_at TIMESTAMP NOT NULL
            // DEFAULT CURRENT_TIMESTAMP (diisi database).
            'created_at' => ['timestamp', false, 'CURRENT_TIMESTAMP'],
        ];

        $actual = $this->columnsByTable('notifications');

        $this->assertSame(array_keys($expected), array_keys($actual), 'Daftar/urutan kolom notifications tidak sesuai baseline.');

        foreach ($expected as $column => [$columnType, $nullable, $default]) {
            $meta = $actual[$column];

            $this->assertSame($columnType, strtolower((string) $meta->column_type), "notifications.{$column}: column_type harus {$columnType}.");
            $expectedDataType = preg_split('/[\s(]/', $columnType)[0];
            $this->assertSame($expectedDataType, strtolower((string) $meta->data_type), "notifications.{$column}: data_type harus {$expectedDataType}.");
            $this->assertSame($nullable ? 'YES' : 'NO', (string) $meta->is_nullable, "notifications.{$column}: nullability tidak sesuai.");

            $actualDefault = $meta->column_default === null ? null : trim((string) $meta->column_default, "'");
            $this->assertSame($default, $actualDefault, "notifications.{$column}: default tidak sesuai.");

            $extra = strtolower((string) $meta->extra);
            if ($column === 'id') {
                $this->assertStringContainsString('auto_increment', $extra, 'notifications.id harus AUTO_INCREMENT.');
            } else {
                $this->assertStringNotContainsString('auto_increment', $extra, "notifications.{$column} tidak boleh AUTO_INCREMENT.");
            }
        }
    }

    public function test_primary_key_is_single_bigint_unsigned_auto_increment_id(): void
    {
        $column = $this->columnsByTable('notifications')['id'];

        $this->assertSame('bigint unsigned', strtolower((string) $column->column_type), 'notifications.id harus BIGINT UNSIGNED.');
        $this->assertSame('NO', (string) $column->is_nullable, 'notifications.id harus NOT NULL.');
        $this->assertStringContainsString('auto_increment', strtolower((string) $column->extra), 'notifications.id harus AUTO_INCREMENT.');

        $pk = $this->normalizeRows(DB::select(
            "SELECT column_name FROM information_schema.key_column_usage WHERE table_schema = DATABASE() AND table_name = ? AND constraint_name = 'PRIMARY'",
            ['notifications']
        ));

        $this->assertCount(1, $pk, 'notifications harus memiliki primary key tunggal.');
        $this->assertSame('id', (string) $pk[0]->column_name);
    }

    public function test_indexes_match_schema_baseline(): void
    {
        // Baseline tidak memiliki unique index pada notifications.
        $this->assertSame(
            [],
            $this->indexesByTable('notifications', unique: true),
            'notifications tidak memiliki unique index pada baseline.'
        );

        $actual = $this->indexesByTable('notifications', unique: false);

        // Index eksplisit baseline (nama & urutan kolom persis).
        $this->assertArrayHasKey('idx_notifications_user_read', $actual, 'Index idx_notifications_user_read tidak ditemukan.');
        $this->assertSame(
            ['user_id', 'read_at', 'created_at'],
            $actual['idx_notifications_user_read'],
            'Kolom index idx_notifications_user_read tidak sesuai baseline.'
        );

        // Index non-unique lain harus index pendukung FK (kolom pertama user_id)
        // — MySQL boleh memakai idx_notifications_user_read untuk FK ini.
        foreach ($actual as $name => $columns) {
            if ($name === 'idx_notifications_user_read') {
                continue;
            }

            $this->assertSame(
                'user_id',
                $columns[0],
                "Index {$name} harus index pendukung FK (kolom pertama harus user_id)."
            );
        }
    }

    public function test_foreign_key_matches_schema_with_expected_delete_rule(): void
    {
        $row = $this->findForeignKey('fk_notifications_user');

        $this->assertNotNull($row, 'Foreign key fk_notifications_user tidak ditemukan.');
        $this->assertSame('notifications', (string) $row->table_name);
        $this->assertSame('user_id', (string) $row->column_name);
        $this->assertSame('users', (string) $row->referenced_table_name);
        $this->assertSame('id', (string) $row->referenced_column_name);
        $this->assertSame('RESTRICT', (string) $row->delete_rule, 'ON DELETE fk_notifications_user harus RESTRICT.');

        $fks = $this->normalizeRows(DB::select(
            'SELECT DISTINCT constraint_name FROM information_schema.key_column_usage WHERE table_schema = DATABASE() AND table_name = ? AND referenced_table_name IS NOT NULL',
            ['notifications']
        ));
        $fkNames = array_map(static fn (object $row): string => (string) $row->constraint_name, $fks);

        $this->assertSame(['fk_notifications_user'], $fkNames, 'notifications harus tepat memiliki satu FK baseline (target_type/target_id TANPA FK — sesuai baseline).');
    }

    public function test_check_constraint_exists_with_baseline_expression(): void
    {
        $rows = $this->normalizeRows(DB::select(
            'SELECT tc.constraint_name, cc.check_clause
               FROM information_schema.table_constraints tc
               JOIN information_schema.check_constraints cc
                 ON cc.constraint_schema = tc.constraint_schema AND cc.constraint_name = tc.constraint_name
              WHERE tc.table_schema = DATABASE() AND tc.constraint_type = ? AND tc.table_name = ?',
            ['CHECK', 'notifications']
        ));

        $byName = [];
        foreach ($rows as $row) {
            // Normalisasi ekspresi MySQL: buang backtick, backslash escape,
            // introducer charset `_utf8mb4`, lowercased, spasi diringkas.
            $clause = str_replace(['`', '\\', '_utf8mb4'], '', (string) $row->check_clause);
            $byName[(string) $row->constraint_name] = strtolower(preg_replace('/\s+/', ' ', $clause));
        }

        $this->assertArrayHasKey('chk_notifications_priority', $byName, 'CHECK chk_notifications_priority tidak ditemukan.');
        $clause = $byName['chk_notifications_priority'];

        foreach (['low', 'normal', 'high', 'urgent'] as $value) {
            $this->assertStringContainsString("'{$value}'", $clause, "chk_notifications_priority harus memuat nilai {$value}.");
        }

        $this->assertCount(1, $byName, 'notifications tidak boleh memiliki CHECK constraint tambahan di luar baseline.');
    }

    public function test_timestamp_policy_follows_migration_strategy_section_four(): void
    {
        $columns = $this->columnsByTable('notifications');

        // Baseline: hanya created_at (TANPA updated_at).
        $this->assertArrayHasKey('created_at', $columns, 'notifications harus memiliki kolom created_at.');
        $this->assertArrayNotHasKey('updated_at', $columns, 'notifications tidak boleh memiliki kolom updated_at (baseline).');

        $meta = $columns['created_at'];
        $this->assertSame('timestamp', strtolower((string) $meta->column_type), 'notifications.created_at harus TIMESTAMP (§4 tabel tanpa updated_at).');
        $this->assertSame('NO', (string) $meta->is_nullable, 'notifications.created_at harus NOT NULL (§4).');
        $this->assertNotNull($meta->column_default, 'notifications.created_at harus punya default database (§4 tabel tanpa updated_at).');
        $this->assertSame('CURRENT_TIMESTAMP', strtoupper(trim((string) $meta->column_default, "'")), 'notifications.created_at default harus CURRENT_TIMESTAMP.');
        $this->assertStringNotContainsString('on update', strtolower((string) $meta->extra), 'notifications.created_at tidak boleh ON UPDATE CURRENT_TIMESTAMP.');
    }

    public function test_table_uses_innodb_and_utf8mb4_unicode_ci(): void
    {
        $raw = DB::selectOne('SELECT engine, table_collation FROM information_schema.tables WHERE table_schema = DATABASE() AND table_name = ?', ['notifications']);
        $row = $raw === null ? null : $this->normalizeRow($raw);

        $this->assertNotNull($row, 'Metadata tabel notifications tidak ditemukan.');
        $this->assertSame('InnoDB', (string) $row->engine, 'notifications harus InnoDB.');
        $this->assertSame('utf8mb4_unicode_ci', (string) $row->table_collation, 'notifications harus utf8mb4_unicode_ci.');
    }
}
// __CHUNK__
