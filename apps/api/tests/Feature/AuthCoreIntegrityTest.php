<?php

namespace Tests\Feature;

use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * Phase 1A.2.1 — uji integritas DATA tabel roles/users (v1.5)/user_roles:
 * FK, CHECK constraint (status & tanggal), unique & semantik NULL MySQL,
 * serta penegakan dua FK users yang diselesaikan dari Phase 1A.1.
 */
class AuthCoreIntegrityTest extends TestCase
{
    use RefreshDatabase;

    public function test_user_cannot_reference_missing_household_or_creator(): void
    {
        $this->assertInsertRejected('users', ['username' => 'tanpa-kk', 'password' => 'hash', 'household_id' => 999999]);
        $this->assertInsertRejected('users', ['username' => 'tanpa-pembuat', 'password' => 'hash', 'created_by' => 999999]);

        $this->assertGreaterThan(0, $this->insertUser(['username' => 'valid-user']));
    }

    public function test_user_unique_constraints_and_null_semantics(): void
    {
        $rwId = $this->insertRw();
        $rtId = $this->insertRt($rwId);
        $householdId = $this->insertHousehold($rwId, $rtId);

        $this->assertGreaterThan(0, $this->insertUser([
            'username' => 'unik-1',
            'email' => 'unik1@example.test',
            'phone_hmac' => str_repeat('a', 32),
            'household_id' => $householdId,
        ]));

        // Duplikat harus ditolak respective unique index.
        $this->assertInsertRejected('users', ['username' => 'unik-1', 'password' => 'hash']);
        $this->assertInsertRejected('users', ['username' => 'unik-2', 'email' => 'unik1@example.test', 'password' => 'hash']);
        $this->assertInsertRejected('users', ['username' => 'unik-3', 'password' => 'hash', 'phone_hmac' => str_repeat('a', 32)]);
        $this->assertInsertRejected('users', ['username' => 'unik-4', 'password' => 'hash', 'household_id' => $householdId]);

        // Kolom nullable: beberapa baris dengan NULL boleh (semantik UNIQUE MySQL).
        $this->assertGreaterThan(0, $this->insertUser(['username' => 'null-1']));
        $this->assertGreaterThan(0, $this->insertUser(['username' => 'null-2']));
        $this->assertGreaterThan(0, $this->insertUser(['username' => null]));
        $this->assertGreaterThan(0, $this->insertUser(['username' => null]));

        // Keterbatasan terdokumentasi: user yang di-soft-delete tetap menempati unique
        // username/email/household (unique index MySQL tidak peduli deleted_at).
        DB::table('users')->where('username', 'unik-1')->update(['deleted_at' => now()]);
        $this->assertInsertRejected('users', ['username' => 'unik-1', 'password' => 'hash']);
    }

    public function test_user_check_constraint_rejects_invalid_account_status(): void
    {
        $this->assertInsertRejected('users', ['username' => 'status-salah', 'password' => 'hash', 'account_status' => 'unknown']);

        foreach (['pending', 'active', 'suspended', 'disabled'] as $index => $status) {
            $this->assertGreaterThan(0, $this->insertUser(['username' => "status-{$index}", 'account_status' => $status]));
        }
    }

    public function test_roles_code_unique_is_enforced(): void
    {
        $this->insertRole('ketua_rw');
        $this->assertInsertRejected('roles', ['code' => 'ketua_rw', 'name' => 'Duplikat']);
    }

    public function test_user_roles_foreign_keys_reject_missing_targets(): void
    {
        $base = $this->validUserRoleBase();

        $this->assertInsertRejected('user_roles', ['user_id' => 999999, 'role_id' => $base['role']]);
        $this->assertInsertRejected('user_roles', ['user_id' => $base['user'], 'role_id' => 999999]);
        $this->assertInsertRejected('user_roles', ['user_id' => $base['user'], 'role_id' => $base['role'], 'rw_id' => 999999]);
        $this->assertInsertRejected('user_roles', ['user_id' => $base['user'], 'role_id' => $base['role'], 'rt_id' => 999999]);
        $this->assertInsertRejected('user_roles', ['user_id' => $base['user'], 'role_id' => $base['role'], 'assigned_by' => 999999]);

        $this->assertGreaterThan(0, (int) DB::table('user_roles')->insertGetId([
            'user_id' => $base['user'],
            'role_id' => $base['role'],
            'rw_id' => $base['rw'],
            'rt_id' => $base['rt'],
            'assigned_by' => $base['assigner'],
        ]));
    }

    public function test_user_roles_check_constraints_reject_invalid_status_and_dates(): void
    {
        $base = $this->validUserRoleBase();

        // chk_user_roles_status
        $this->assertInsertRejected('user_roles', ['user_id' => $base['user'], 'role_id' => $base['role'], 'assignment_status' => 'pending']);
        // chk_user_roles_dates: valid_until < valid_from
        $this->assertInsertRejected('user_roles', [
            'user_id' => $base['user'],
            'role_id' => $base['role'],
            'valid_from' => '2026-05-01',
            'valid_until' => '2026-04-30',
        ]);

        // Rentang sah & tanggal NULL tetap diterima.
        $this->assertGreaterThan(0, (int) DB::table('user_roles')->insertGetId([
            'user_id' => $base['user'],
            'role_id' => $base['role'],
            'valid_from' => '2026-01-01',
            'valid_until' => '2026-12-31',
            'assignment_status' => 'active',
        ]));
        $this->assertGreaterThan(0, (int) DB::table('user_roles')->insertGetId([
            'user_id' => $base['user'],
            'role_id' => $base['role'],
            'valid_from' => null,
            'valid_until' => null,
            'assignment_status' => 'ended',
        ]));
    }

    public function test_user_roles_duplicate_scope_rejected_when_non_null_and_mysql_null_limitation_documented(): void
    {
        $base = $this->validUserRoleBase();

        $row = [
            'user_id' => $base['user'],
            'role_id' => $base['role'],
            'rw_id' => $base['rw'],
            'rt_id' => $base['rt'],
            'assignment_status' => 'active',
        ];

        $this->assertGreaterThan(0, (int) DB::table('user_roles')->insertGetId($row));
        // Duplikat persis (seluruh kolom scope NOT NULL) → ditolak unique index.
        $this->assertInsertRejected('user_roles', $row);

        // KETERBATASAN MYSQL (didokumentasikan — MIGRATION_STRATEGY §9): unique index
        // memuat kolom nullable sehingga baris dengan rw_id/rt_id NULL dianggap berbeda.
        // Duplikasi scope NULL TIDAK ditolak database; Service Layer (Phase 1C) wajib
        // menegakkan aturan duplikasi scope. Baseline schema TIDAK diubah sepihak.
        $nullScope = [
            'user_id' => $base['user'],
            'role_id' => $base['role'],
            'rw_id' => null,
            'rt_id' => null,
            'assignment_status' => 'active',
        ];
        $this->assertGreaterThan(0, (int) DB::table('user_roles')->insertGetId($nullScope));
        $this->assertGreaterThan(0, (int) DB::table('user_roles')->insertGetId($nullScope));

        $this->assertSame(2, DB::table('user_roles')
            ->where('user_id', $base['user'])
            ->where('role_id', $base['role'])
            ->whereNull('rw_id')
            ->whereNull('rt_id')
            ->count());
    }

    public function test_region_population_user_foreign_keys_enforced_and_delete_rules(): void
    {
        $rwId = $this->insertRw();
        $rtId = $this->insertRt($rwId);
        $householdId = $this->insertHousehold($rwId, $rtId);
        $residentId = $this->insertResident($rwId, $householdId);
        $recorder = $this->insertUser(['username' => 'pencatat']);
        $uploader = $this->insertUser(['username' => 'pengunggah']);

        // recorded_by (NOT NULL) wajib user nyata.
        $this->assertInsertRejected('resident_events', [
            'resident_id' => $residentId,
            'event_type' => 'birth',
            'event_date' => '2026-01-01',
            'recorded_by' => 999999,
        ]);
        $eventId = (int) DB::table('resident_events')->insertGetId([
            'resident_id' => $residentId,
            'event_type' => 'birth',
            'event_date' => '2026-01-01',
            'recorded_by' => $recorder,
        ]);

        // uploaded_by (nullable) wajib user nyata bila diisi; file_id wajib
        // stored_files nyata sejak FK fk_resident_documents_file (Phase 1A.3b).
        $this->assertInsertRejected('resident_documents', [
            'resident_id' => $residentId,
            'document_type' => 'ktp',
            'file_id' => $this->insertStoredFile('private/dokumen-uploader-yatim.pdf'),
            'uploaded_by' => 999999,
        ]);
        $this->assertGreaterThan(0, (int) DB::table('resident_documents')->insertGetId([
            'resident_id' => $residentId,
            'document_type' => 'kk',
            'file_id' => $this->insertStoredFile('private/dokumen-tanpa-uploader.pdf'),
            'uploaded_by' => null,
        ]));
        $documentId = (int) DB::table('resident_documents')->insertGetId([
            'resident_id' => $residentId,
            'document_type' => 'akta',
            'file_id' => $this->insertStoredFile('private/dokumen-dengan-uploader.pdf'),
            'uploaded_by' => $uploader,
        ]);

        // ON DELETE RESTRICT: user pencatat tidak boleh dihapus selama direferensikan event.
        $this->assertDeleteRejected('users', $recorder);

        // ON DELETE SET NULL: menghapus uploader mengosongkan uploaded_by pada dokumen.
        DB::table('users')->where('id', $uploader)->delete();
        $this->assertNull(DB::table('resident_documents')->where('id', $documentId)->value('uploaded_by'));

        $this->assertGreaterThan(0, $eventId);
    }

    /**
     * @param  array<string, mixed>  $overrides
     */
    private function insertUser(array $overrides = []): int
    {
        return (int) DB::table('users')->insertGetId(array_merge([
            'password' => 'hash-fixture',
        ], $overrides));
    }

    private function insertRole(string $code = 'role-uji'): int
    {
        return (int) DB::table('roles')->insertGetId(['code' => $code, 'name' => 'Role '.$code]);
    }

    private function insertRw(string $code = 'RW-01'): int
    {
        return (int) DB::table('rws')->insertGetId(['code' => $code, 'name' => 'RW '.$code]);
    }

    private function insertRt(int $rwId, string $number = '001'): int
    {
        return (int) DB::table('rts')->insertGetId(['rw_id' => $rwId, 'rt_number' => $number]);
    }

    private function insertHousehold(int $rwId, int $rtId): int
    {
        return (int) DB::table('households')->insertGetId(['rw_id' => $rwId, 'rt_id' => $rtId]);
    }

    private function insertResident(int $rwId, int $householdId): int
    {
        return (int) DB::table('residents')->insertGetId([
            'rw_id' => $rwId,
            'household_id' => $householdId,
            'full_name' => 'Warga Uji',
        ]);
    }

    private function insertStoredFile(string $storagePath, string $mimeType = 'application/octet-stream'): int
    {
        return (int) DB::table('stored_files')->insertGetId([
            'disk' => 'private',
            'storage_path' => $storagePath,
            'original_filename' => basename($storagePath),
            'generated_filename' => basename($storagePath),
            'mime_type' => $mimeType,
            'size_bytes' => 2048,
        ]);
    }

    /**
     * @return array{user: int, role: int, rw: int, rt: int, assigner: int}
     */
    private function validUserRoleBase(): array
    {
        $rwId = $this->insertRw();
        $rtId = $this->insertRt($rwId);

        return [
            'user' => $this->insertUser(['username' => 'target-role']),
            'role' => $this->insertRole('role-uji'),
            'rw' => $rwId,
            'rt' => $rtId,
            'assigner' => $this->insertUser(['username' => 'pemberi-role']),
        ];
    }

    /**
     * @param  array<string, mixed>  $data
     */
    private function assertInsertRejected(string $table, array $data): void
    {
        $rejected = false;

        try {
            DB::table($table)->insert($data);
        } catch (QueryException) {
            $rejected = true;
        }

        $this->assertTrue($rejected, "Insert ke tabel {$table} seharusnya ditolak database.");
    }

    private function assertDeleteRejected(string $table, int $id): void
    {
        $rejected = false;

        try {
            DB::table($table)->where('id', $id)->delete();
        } catch (QueryException) {
            $rejected = true;
        }

        $this->assertTrue($rejected, "Delete dari tabel {$table} seharusnya ditolak database.");
    }
}
