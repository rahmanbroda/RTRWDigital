<?php

namespace Tests\Feature;

use App\Models\AuditLog;
use App\Models\Rt;
use App\Models\Rw;
use App\Models\User;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * Phase 1A.3d — uji integritas DATA tabel `audit_logs`: FK nullable
 * (rw_id/rt_id/user_id), penolakan FK untuk ID yatim (fk_audit_rw/_rt/_user),
 * ON DELETE SET NULL saat parent di-hard-delete (baris audit tidak ikut
 * terhapus), penyimpanan before/after sebagai JSON yang dikembalikan sebagai
 * array, penyimpanan ip_address binary tanpa konversi otomatis, default
 * created_at dari database, serta action/entity_type wajib.
 *
 * Berjalan di MySQL `rt_rw_digital_test`; preflight safety guard (TestCase)
 * berjalan SEBELUM RefreshDatabase sehingga tidak mungkin menyentuh database dev.
 * Nilai uji hanya contoh aman (bukan data sensitif nyata).
 */
class AuditLogIntegrityTest extends TestCase
{
    use RefreshDatabase;

    public function test_rw_rt_and_user_ids_may_be_null(): void
    {
        $id = (int) DB::table('audit_logs')->insertGetId($this->row([
            'rw_id' => null,
            'rt_id' => null,
            'user_id' => null,
        ]));

        $row = DB::table('audit_logs')->where('id', $id)->first();

        $this->assertNotNull($row, 'Baris audit_logs harus tersimpan.');
        $this->assertNull($row->rw_id);
        $this->assertNull($row->rt_id);
        $this->assertNull($row->user_id);
    }

    public function test_missing_rw_id_is_rejected_by_fk_audit_rw(): void
    {
        $this->assertInsertRejected('audit_logs', $this->row(['rw_id' => 999999]), 'fk_audit_rw');
    }

    public function test_missing_rt_id_is_rejected_by_fk_audit_rt(): void
    {
        $this->assertInsertRejected('audit_logs', $this->row(['rt_id' => 999999]), 'fk_audit_rt');
    }

    public function test_missing_user_id_is_rejected_by_fk_audit_user(): void
    {
        $this->assertInsertRejected('audit_logs', $this->row(['user_id' => 999999]), 'fk_audit_user');
    }

    public function test_hard_delete_rw_sets_audit_log_rw_id_null_and_keeps_row(): void
    {
        $rw = Rw::create(['code' => 'RW-AUD-DEL', 'name' => 'RW Audit Delete']);

        $logId = (int) DB::table('audit_logs')->insertGetId($this->row([
            'rw_id' => $rw->id,
            'rt_id' => null,
            'user_id' => null,
        ]));

        $rw->delete();

        $row = DB::table('audit_logs')->where('id', $logId)->first();

        $this->assertNotNull($row, 'Baris audit_logs tidak boleh ikut terhapus.');
        $this->assertNull($row->rw_id, 'ON DELETE SET NULL harus mengosongkan rw_id.');
    }

    public function test_hard_delete_rt_sets_audit_log_rt_id_null_and_keeps_row(): void
    {
        $rw = Rw::create(['code' => 'RW-AUD-RT', 'name' => 'RW Audit RT']);
        $rt = Rt::create(['rw_id' => $rw->id, 'rt_number' => '003']);

        $logId = (int) DB::table('audit_logs')->insertGetId($this->row([
            'rw_id' => $rw->id,
            'rt_id' => $rt->id,
            'user_id' => null,
        ]));

        $rt->delete();

        $row = DB::table('audit_logs')->where('id', $logId)->first();

        $this->assertNotNull($row, 'Baris audit_logs tidak boleh ikut terhapus.');
        $this->assertNull($row->rt_id, 'ON DELETE SET NULL harus mengosongkan rt_id.');
    }

    public function test_force_delete_user_sets_audit_log_user_id_null_and_keeps_row(): void
    {
        $user = User::create(['username' => 'aktor-hapus', 'password' => 'nilai-uji-aman']);

        $logId = (int) DB::table('audit_logs')->insertGetId($this->row([
            'rw_id' => null,
            'rt_id' => null,
            'user_id' => $user->id,
        ]));

        // User memakai SoftDeletes → forceDelete() memicu ON DELETE SET NULL.
        $user->forceDelete();

        $row = DB::table('audit_logs')->where('id', $logId)->first();

        $this->assertNotNull($row, 'Baris audit_logs tidak boleh ikut terhapus.');
        $this->assertNull($row->user_id, 'ON DELETE SET NULL harus mengosongkan user_id.');
    }

    public function test_before_and_after_data_stored_as_json_and_read_back_as_array(): void
    {
        $before = ['status' => 'draft', 'urutan' => 1];
        $after = ['status' => 'active', 'urutan' => 2];

        $log = AuditLog::create([
            'action' => 'integritas.json',
            'entity_type' => 'test_entity',
            'before_data' => $before,
            'after_data' => $after,
        ]);

        $fresh = $log->fresh();

        $this->assertIsArray($fresh->before_data, 'before_data harus kembali sebagai array.');
        $this->assertIsArray($fresh->after_data, 'after_data harus kembali sebagai array.');
        $this->assertEquals($before, $fresh->before_data);
        $this->assertEquals($after, $fresh->after_data);

        // Verifikasi penyimpanan JSON mentah di database.
        $raw = DB::table('audit_logs')->where('id', $log->id)->first();
        $this->assertIsString((string) $raw->before_data);
        $this->assertEquals($before, json_decode((string) $raw->before_data, true));
    }

    public function test_ip_address_stored_as_binary_without_auto_conversion(): void
    {
        $binary = inet_pton('2001:db8::1');

        $log = AuditLog::create([
            'action' => 'integritas.ip',
            'entity_type' => 'test_entity',
            'ip_address' => $binary,
        ]);

        $fresh = $log->fresh();

        $this->assertIsString($fresh->ip_address, 'ip_address harus berupa string binary mentah.');
        $this->assertSame($binary, $fresh->ip_address, 'ip_address harus sama persis dengan byte input (tanpa konversi otomatis).');
        $this->assertSame(16, strlen((string) $fresh->ip_address), 'ip_address IPv6 harus tersimpan 16 byte (VARBINARY(16)).');

        // Verifikasi byte mentah di database.
        $raw = (string) DB::table('audit_logs')->where('id', $log->id)->value('ip_address');
        $this->assertSame($binary, $raw);
    }

    public function test_created_at_defaults_to_database_timestamp_when_omitted(): void
    {
        $before = (string) DB::selectOne('SELECT NOW() AS n')->n;

        $id = (int) DB::table('audit_logs')->insertGetId($this->row());

        $after = (string) DB::selectOne('SELECT NOW() AS n')->n;

        $createdAt = (string) DB::table('audit_logs')->where('id', $id)->value('created_at');

        $this->assertTrue(
            $createdAt >= $before && $createdAt <= $after,
            "created_at ({$createdAt}) harus berasal dari database antara {$before} dan {$after}."
        );
    }

    public function test_action_and_entity_type_are_required(): void
    {
        // Tanpa action → ditolak (NOT NULL).
        $this->assertInsertRejected('audit_logs', $this->row(['action' => null]), 'action');

        // Tanpa entity_type → ditolak (NOT NULL).
        $this->assertInsertRejected('audit_logs', $this->row(['entity_type' => null]), 'entity_type');

        // Keduanya terisi → diterima.
        $this->assertGreaterThan(0, (int) DB::table('audit_logs')->insertGetId($this->row()));
    }

    /**
     * @param  array<string, mixed>  $overrides
     * @return array<string, mixed>
     */
    private function row(array $overrides = []): array
    {
        return array_merge([
            'rw_id' => null,
            'rt_id' => null,
            'user_id' => null,
            'action' => 'integritas.uji',
            'entity_type' => 'test_entity',
            'entity_id' => null,
            'before_data' => null,
            'after_data' => null,
            'ip_address' => null,
            'user_agent' => null,
            'request_id' => null,
        ], $overrides);
    }

    /**
     * Assert that an insert is rejected AND that the failure is genuinely caused
     * by the constraint under test (substring of the exception message).
     *
     * @param  array<string, mixed>  $data
     */
    private function assertInsertRejected(string $table, array $data, string $expectedCause): void
    {
        $exception = null;

        try {
            DB::table($table)->insert($data);
        } catch (QueryException $e) {
            $exception = $e;
        }

        $this->assertNotNull($exception, "Insert ke tabel {$table} seharusnya ditolak database.");
        $this->assertStringContainsString(
            $expectedCause,
            (string) $exception->getMessage(),
            "Penolakan insert harus disebabkan constraint yang sedang diuji ({$expectedCause})."
        );
    }
}
