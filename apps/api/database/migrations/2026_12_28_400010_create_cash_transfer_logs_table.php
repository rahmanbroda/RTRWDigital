<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Phase 1A.4c — tabel `cash_transfer_logs` (riwayat perubahan status
 * transfer kas), sesuai schema_mysql_v1.5.sql. Tabel ini dibuat SETELAH
 * `cash_transfers` (migration 400007) karena memiliki FK
 * fk_cash_transfer_logs_transfer → cash_transfers.id.
 *
 * Keputusan timestamp (MIGRATION_STRATEGY §4): tabel baseline tidak memiliki
 * `updated_at`, sehingga `created_at` memakai `timestamp('created_at')->useCurrent()`
 * → TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP (diisi database), persis
 * sesuai DDL baseline v1.5, tanpa ON UPDATE CURRENT_TIMESTAMP. Pola ini
 * konsisten dengan `audit_logs` (Phase 1A.3d). Model CashTransferLog
 * menetapkan UPDATED_AT = null.
 *
 * Dua FK baseline: fk_cash_transfer_logs_transfer (RESTRICT) dan
 * fk_cash_transfer_logs_actor (SET NULL → users). Tidak ada CHECK constraint
 * baseline pada tabel ini — nilai from_status/to_status tidak dibatasi di
 * level database karena transisi status transfer adalah aturan bisnis
 * Service Layer (fase berikutnya).
 *
 * Catatan scope fase: penulis audit/audit writer, notifikasi, dan workflow
 * transfer BUKAN bagian subfase ini.
 */
return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::create('cash_transfer_logs', function (Blueprint $table) {
            $table->engine = 'InnoDB';
            $table->charset = 'utf8mb4';
            $table->collation = 'utf8mb4_unicode_ci';

            $table->id();
            $table->unsignedBigInteger('cash_transfer_id');
            $table->unsignedBigInteger('actor_user_id')->nullable();
            $table->string('from_status', 20)->nullable();
            // Baseline: NOT NULL TANPA default database.
            $table->string('to_status', 20);
            $table->text('note')->nullable();
            // Tanpa updated_at di baseline → created_at DEFAULT CURRENT_TIMESTAMP (isi database).
            $table->timestamp('created_at')->useCurrent();

            // Index eksplisit baseline (nama & urutan kolom persis).
            $table->index(['cash_transfer_id', 'created_at'], 'idx_cash_transfer_logs_transfer');

            // FK baseline (index pendukung dibiarkan pada MySQL; idx_cash_transfer_logs_transfer
            // sudah menjadi index pendukung FK cash_transfer_id).
            $table->foreign('cash_transfer_id', 'fk_cash_transfer_logs_transfer')->references('id')->on('cash_transfers')->restrictOnDelete();
            $table->foreign('actor_user_id', 'fk_cash_transfer_logs_actor')->references('id')->on('users')->nullOnDelete();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('cash_transfer_logs');
    }
};
