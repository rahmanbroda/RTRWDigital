<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Phase 1A.5b — tabel `payment_logs` (histori perubahan status pembayaran),
 * sesuai schema_mysql_v1.5.sql. Tabel ketiga dari grup 06
 * `dues_payments_credit`; dibuat setelah `payments` (Phase 1A.5b).
 *
 * Definisi baseline:
 *  - Kolom: id, payment_id, actor_user_id, from_status, to_status,
 *    action_note, created_at.
 *  - Hanya `created_at` — tanpa `updated_at` (baseline tidak memilikinya).
 *  - Timestamp: `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP
 *    (MIGRATION_STRATEGY §4: gunakan $table->timestamp('created_at')->useCurrent()).
 *
 * Index:
 *  - `idx_payment_logs_payment` (payment_id, created_at)
 *
 * Foreign key:
 *  - `fk_payment_logs_payment`: payment_id → payments.id, ON DELETE RESTRICT.
 *  - `fk_payment_logs_actor`: actor_user_id → users.id, ON DELETE SET NULL.
 */
return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::create('payment_logs', function (Blueprint $table) {
            $table->engine = 'InnoDB';
            $table->charset = 'utf8mb4';
            $table->collation = 'utf8mb4_unicode_ci';

            $table->id();
            $table->unsignedBigInteger('payment_id');
            $table->unsignedBigInteger('actor_user_id')->nullable();
            $table->string('from_status', 25)->nullable();
            $table->string('to_status', 25);
            $table->text('action_note')->nullable();
            // Khusus: hanya created_at, tanpa updated_at.
            // MIGRATION_STRATEGY §4: TIMESTAMP NOT NULL, default CURRENT_TIMESTAMP.
            $table->timestamp('created_at')->useCurrent();

            // Index eksekpatif baseline (urutan kolom persis).
            $table->index(['payment_id', 'created_at'], 'idx_payment_logs_payment');

            // Dua FK baseline.
            $table->foreign('payment_id', 'fk_payment_logs_payment')->references('id')->on('payments')->restrictOnDelete();
            $table->foreign('actor_user_id', 'fk_payment_logs_actor')->references('id')->on('users')->nullOnDelete();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('payment_logs');
    }
};
