<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Phase 1A.3e — tabel `notifications` (notifikasi in-app), sesuai
 * schema_mysql_v1.5.sql. Ini menyelesaikan tabel terakhir di grup 03
 * `files_system`; FK menuju `users` sudah tersedia sejak Phase 1A.2.1.
 *
 * Keputusan Product Owner U-06 (disetujui, kontrak desain fase ini):
 *  - Kanal MVP hanya in-app (WhatsApp/SMS/email/push/WebSocket/SSE di luar MVP).
 *  - Satu baris notifikasi untuk setiap penerima.
 *  - Jenis notifikasi awal: `sos.created` dan `dcc.finding_created`.
 *  - Penerima SOS: pengurus aktif RT asal + pengurus RW; penerima DCC:
 *    pengurus aktif RT terkait. (Penentuan penerima adalah pekerjaan
 *    Service Layer fase berikutnya — bukan bagian migration/model ini.)
 *  - Prioritas SOS `urgent`, prioritas DCC `normal`; status dibaca via
 *    `read_at` (membuka daftar TIDAK otomatis menandai semua terbaca).
 *  - Tidak ada penghapusan otomatis sebelum kebijakan retensi U-11.
 *
 * Kebijakan timestamp (MIGRATION_STRATEGY §4): baseline tidak memiliki
 * `updated_at` → `timestamp('created_at')->useCurrent()` → TIMESTAMP NOT
 * NULL DEFAULT CURRENT_TIMESTAMP (diisi database), tanpa ON UPDATE
 * CURRENT_TIMESTAMP. Pola sama dengan `audit_logs` (Phase 1A.3d).
 *
 * Satu FK baseline: `fk_notifications_user` (user_id → users.id,
 * ON DELETE RESTRICT — pengguna dengan notifikasi tidak dapat dihapus
 * permanen sebelum notifikasinya ditangani).
 *
 * Satu CHECK baseline: `chk_notifications_priority`
 * (priority IN low/normal/high/urgent), ditegakkan MySQL 8.0.16+ via
 * DB::statement dengan guard driver MySQL (pola migration cash_accounts).
 *
 * `target_type` + `target_id` adalah referensi target OPSIONAL (pasangan
 * identitas fleksibel, BUKAN relasi polymorphic Laravel dengan FK) dan
 * SENGAJA tidak diberi foreign key — tidak didefinisikan di baseline.
 * Tidak ada constraint/kolom tambahan di luar baseline; tidak ada seeder.
 */
return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::create('notifications', function (Blueprint $table) {
            $table->engine = 'InnoDB';
            $table->charset = 'utf8mb4';
            $table->collation = 'utf8mb4_unicode_ci';

            $table->id();
            $table->unsignedBigInteger('user_id');
            $table->string('notification_type', 50);
            $table->string('title', 180);
            $table->text('message');
            $table->string('target_type', 80)->nullable();
            $table->unsignedBigInteger('target_id')->nullable();
            $table->string('priority', 15)->default('normal');
            $table->dateTime('read_at')->nullable();
            // Tanpa updated_at di baseline → created_at DEFAULT CURRENT_TIMESTAMP (§4).
            $table->timestamp('created_at')->useCurrent();

            // Index eksplisit baseline (nama & urutan kolom persis); juga
            // menjadi index pendukung FK user_id (MySQL tidak menduplikasi).
            $table->index(['user_id', 'read_at', 'created_at'], 'idx_notifications_user_read');

            // FK baseline (ON DELETE RESTRICT).
            $table->foreign('user_id', 'fk_notifications_user')->references('id')->on('users')->restrictOnDelete();
        });

        // CHECK constraint ditegakkan MySQL 8.0.16+ (MIGRATION_STRATEGY §2),
        // mengikuti pola migration cash_accounts (guard driver MySQL).
        if (DB::connection()->getDriverName() === 'mysql') {
            DB::statement("ALTER TABLE `notifications` ADD CONSTRAINT `chk_notifications_priority` CHECK (`priority` IN ('low','normal','high','urgent'))");
        }
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('notifications');
    }
};
