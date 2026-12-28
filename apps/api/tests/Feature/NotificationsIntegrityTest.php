<?php

namespace Tests\Feature;

use App\Models\Notification;
use App\Models\User;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

/**
 * Phase 1A.3e — pengujian INTEGRITAS database tabel `notifications` di
 * MySQL (rt_rw_digital_test) lewat RefreshDatabase + preflight safety
 * guard (TestDatabaseSafetyGuard berjalan SEBELUM RefreshDatabase):
 *
 *  1. FK penerima valid diterima & FK invalid ditolak (RESTRICT).
 *  2. Penghapusan user yang memiliki notifikasi ditolak database
 *     (fk_notifications_user ON DELETE RESTRICT) — termasuk forceDelete;
 *     setelah notifikasinya dihapus, user dapat dihapus.
 *  3. Default priority `normal` (insert tanpa kolom priority).
 *  4. Empat nilai priority valid diterima: low, normal, high, urgent.
 *  5. Priority invalid ditolak CHECK chk_notifications_priority.
 *  6. Target nullable sesuai baseline (target_type/target_id NULL boleh;
 *     nilai bebas diterima karena TANPA FK — bukan polymorphic Laravel).
 *  7. read_at nullable (unread) dan dapat ditandai dibaca (datetime cast).
 *  8. Satu baris per penerima; beberapa notifikasi per user boleh
 *     (baseline tanpa unique constraint tambahan).
 *  9. created_at diisi default database CURRENT_TIMESTAMP (§4) untuk
 *     insert via Query Builder tanpa kolom timestamp.
 * 10. Rollback migration aman di lingkungan test (down() → tabel hilang,
 *     up() → struktur baseline kembali) tanpa menyentuh database dev.
 */
class NotificationsIntegrityTest extends TestCase
{
    use RefreshDatabase;

    public function test_valid_foreign_key_user_id_is_accepted_and_invalid_is_rejected(): void
    {
        $user = User::create(['username' => 'penerima-fk-valid', 'password' => 'nilai-uji-aman']);

        $notification = Notification::create([
            'user_id' => $user->id,
            'notification_type' => 'sos.created',
            'title' => 'SOS valid',
            'message' => 'FK user valid harus diterima.',
        ]);

        $this->assertDatabaseHas('notifications', ['id' => $notification->id, 'user_id' => $user->id]);

        // FK invalid: user_id yang tidak ada → ditolak database.
        $this->expectException(QueryException::class);

        Notification::create([
            'user_id' => 999999,
            'notification_type' => 'dcc.finding_created',
            'title' => 'DCC FK invalid',
            'message' => 'FK user invalid harus ditolak.',
        ]);
    }

    public function test_deleting_user_with_notifications_is_restricted(): void
    {
        $user = User::create(['username' => 'penerima-restrict', 'password' => 'nilai-uji-aman']);

        Notification::create([
            'user_id' => $user->id,
            'notification_type' => 'sos.created',
            'title' => 'SOS untuk user restrict',
            'message' => 'User dengan notifikasi tidak boleh dihapus permanen.',
        ]);

        // ON DELETE RESTRICT: forceDelete user dengan notifikasi ditolak.
        $this->expectException(QueryException::class);

        $user->forceDelete();
    }

    public function test_user_can_be_deleted_after_notifications_are_removed(): void
    {
        $user = User::create(['username' => 'penerima-restrict-lepas', 'password' => 'nilai-uji-aman']);

        Notification::create([
            'user_id' => $user->id,
            'notification_type' => 'dcc.finding_created',
            'title' => 'DCC sebelum user dihapus',
            'message' => 'Notifikasi dihapus dulu, lalu user.',
        ]);

        Notification::where('user_id', $user->id)->delete();

        $user->forceDelete();

        $this->assertDatabaseMissing('users', ['id' => $user->id]);
        $this->assertDatabaseMissing('notifications', ['user_id' => $user->id]);
    }

    public function test_default_priority_is_normal(): void
    {
        $user = User::create(['username' => 'penerima-default-prio', 'password' => 'nilai-uji-aman']);

        // Insert tanpa kolom priority → default database 'normal' (baseline).
        DB::table('notifications')->insert([
            'user_id' => $user->id,
            'notification_type' => 'dcc.finding_created',
            'title' => 'DCC default priority',
            'message' => 'Priority tidak diisi.',
        ]);

        $row = DB::table('notifications')->where('user_id', $user->id)->first();

        $this->assertSame('normal', $row->priority, 'Default priority harus normal.');
        $this->assertNotNull($row->created_at, 'created_at harus terisi default database CURRENT_TIMESTAMP.');
    }

    public function test_four_valid_priority_values_are_accepted(): void
    {
        $user = User::create(['username' => 'penerima-prioritas', 'password' => 'nilai-uji-aman']);

        foreach (['low', 'normal', 'high', 'urgent'] as $index => $priority) {
            Notification::create([
                'user_id' => $user->id,
                'notification_type' => $index % 2 === 0 ? 'sos.created' : 'dcc.finding_created',
                'title' => "Notifikasi prioritas {$priority}",
                'message' => "Uji nilai priority {$priority}.",
                'priority' => $priority,
            ]);
        }

        $priorities = Notification::where('user_id', $user->id)->orderBy('id')->pluck('priority')->all();

        $this->assertSame(['low', 'normal', 'high', 'urgent'], $priorities, 'Keempat nilai priority valid harus diterima database.');
    }

    public function test_invalid_priority_is_rejected_by_check_constraint(): void
    {
        $user = User::create(['username' => 'penerima-prio-invalid', 'password' => 'nilai-uji-aman']);

        // CHECK chk_notifications_priority: nilai di luar low/normal/high/urgent
        // ditolak database (bukan hanya validasi PHP).
        $this->expectException(QueryException::class);

        Notification::create([
            'user_id' => $user->id,
            'notification_type' => 'sos.created',
            'title' => 'Prioritas invalid',
            'message' => 'Priority critical harus ditolak CHECK.',
            'priority' => 'critical',
        ]);
    }

    public function test_target_columns_are_nullable_without_foreign_key(): void
    {
        $user = User::create(['username' => 'penerima-target-null', 'password' => 'nilai-uji-aman']);

        // Target nullable: notifikasi tanpa target (target_type/target_id NULL).
        $withoutTarget = Notification::create([
            'user_id' => $user->id,
            'notification_type' => 'sos.created',
            'title' => 'Tanpa target',
            'message' => 'Target opsional NULL.',
        ]);

        $this->assertNull($withoutTarget->fresh()->target_type);
        $this->assertNull($withoutTarget->fresh()->target_id);

        // target_type/target_id TANPA FK baseline: nilai bebas diterima
        // (bukan relasi polymorphic Laravel dengan constraint tambahan).
        $withFreeTarget = Notification::create([
            'user_id' => $user->id,
            'notification_type' => 'dcc.finding_created',
            'title' => 'Target bebas',
            'message' => 'Target_type/target_id bebas tanpa FK.',
            'target_type' => 'temuan_beberapa_bentuk',
            'target_id' => 12345,
        ]);

        $this->assertSame('temuan_beberapa_bentuk', $withFreeTarget->fresh()->target_type);
        $this->assertSame(12345, $withFreeTarget->fresh()->target_id);
    }

    public function test_read_at_is_nullable_and_can_be_marked(): void
    {
        $user = User::create(['username' => 'penerima-read-at', 'password' => 'nilai-uji-aman']);

        $notification = Notification::create([
            'user_id' => $user->id,
            'notification_type' => 'sos.created',
            'title' => 'Belum dibaca',
            'message' => 'read_at NULL = belum dibaca.',
        ]);

        $this->assertNull($notification->fresh()->read_at, 'read_at harus nullable (default belum dibaca).');

        $notification->update(['read_at' => '2026-12-29 08:00:00']);

        $this->assertNotNull($notification->fresh()->read_at, 'read_at harus dapat diisi saat ditandai dibaca.');
    }

    public function test_multiple_notifications_per_user_are_allowed(): void
    {
        $user = User::create(['username' => 'penerima-multi', 'password' => 'nilai-uji-aman']);

        // U-06: satu baris per penerima; baseline tanpa unique constraint
        // tambahan → beberapa notifikasi untuk user yang sama valid.
        foreach (['sos.created', 'dcc.finding_created', 'sos.created'] as $type) {
            Notification::create([
                'user_id' => $user->id,
                'notification_type' => $type,
                'title' => "Notifikasi {$type}",
                'message' => 'Multi notifikasi per user.',
            ]);
        }

        $this->assertSame(3, Notification::where('user_id', $user->id)->count(), 'Tiga notifikasi untuk satu user harus tersimpan.');
    }

    public function test_migration_rollback_and_remigration_in_test_database(): void
    {
        // Rollback aman di lingkungan test (bukan database dev): migration
        // 300004 di-rollback lalu migrate ulang tanpa menyentuh rt_rw_digital.
        $migration = require database_path('migrations/2026_12_28_300004_create_notifications_table.php');

        $migration->down();
        $this->assertFalse(Schema::hasTable('notifications'), 'down() harus menghapus tabel notifications.');

        $migration->up();
        $this->assertTrue(Schema::hasTable('notifications'), 'up() harus membuat kembali tabel notifications.');

        // Struktur pulih sesuai baseline setelah rollback + migrate ulang.
        $this->assertSame(
            ['id', 'user_id', 'notification_type', 'title', 'message', 'target_type', 'target_id', 'priority', 'read_at', 'created_at'],
            array_map(static fn (object $column): string => $column->Field, DB::select('SHOW COLUMNS FROM notifications')),
            'Struktur kolom harus pulih sesuai baseline setelah rollback + migrate ulang.'
        );
    }
}
