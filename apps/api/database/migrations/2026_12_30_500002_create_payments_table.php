<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Phase 1A.5b — tabel `payments` (pembayaran iuran), sesuai
 * schema_mysql_v1.5.sql. Tabel kedua dari grup 06
 * `dues_payments_credit`; dibuat setelah `dues` (Phase 1A.5a).
 *
 * Kebijakan timestamp (MIGRATION_STRATEGY §4): tabel memiliki `created_at`
 * dan `updated_at` → `$table->timestamps()` → TIMESTAMP NULL tanpa default
 * database (dikelola Eloquent). Perbedaan yang disengaja terhadap DDL
 * sumber (DEFAULT CURRENT_TIMESTAMP / ON UPDATE CURRENT_TIMESTAMP) —
 * kebijakan migration yang sudah ditetapkan, bukan perubahan SQL sumber.
 *
 * Constraint baseline:
 *  - unique `uq_payments_number` (rw_id, payment_number) — nomor pembayaran
 *    unik per RW;
 *  - unique `uq_payments_cash_entry` (cash_entry_id) — entri kas unik;
 *  - unique `uq_payments_idempotency` (idempotency_key) — key idempotens;
 *  - index `idx_payments_household_status` (household_id, status, paid_at);
 *  - index `idx_payments_account_status` (cash_account_id, status, paid_at);
 *  - tiga FK ON DELETE RESTRICT: `fk_payments_rw`, `fk_payments_household`,
 *    `fk_payments_cash_account`;
 *  - lima FK ON DELETE SET NULL: `fk_payments_payer`, `fk_payments_receiver`,
 *    `fk_payments_verifier`, `fk_payments_proof`;
 *  - satu FK ON DELETE RESTRICT: `fk_payments_cash_entry`;
 *  - CHECK `chk_payments_method` (cash/bank_transfer/other);
 *  - CHECK `chk_payments_status` (pending_verification/verified/rejected/reversed)
 *    ditegakkan MySQL 8.0.16+ via DB::statement().
 *
 * Aturan bisnis yang SENGAJA tidak dijadikan constraint di fase ini
 * (tanggung jawab Service/Policy fase berikutnya): alokasi cash entry,
 * verifikasi status, pembayaran ganda, pembagian ke tagihan, dan logika
 * komplet kas. Setiap pembayaran terverifikasi nantinya harus masuk ke kas
 * yang benar-benar menerima dana — jangan otomatis di sini.
 *
 * Catatan: `cash_entry_id` UNIQUE mencegah satu entri kas dipakai oleh
 * beberapa pembayaran. `idempotency_key` UNIQUE membantu mencegah
 * pengajuan pembayaran ganda. Histori tidak boleh dihapus.
 */
return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::create('payments', function (Blueprint $table) {
            $table->engine = 'InnoDB';
            $table->charset = 'utf8mb4';
            $table->collation = 'utf8mb4_unicode_ci';

            $table->id();
            $table->unsignedBigInteger('rw_id');
            $table->unsignedBigInteger('household_id');
            $table->unsignedBigInteger('cash_account_id');
            $table->string('payment_number', 60);
            $table->string('payment_method', 20);
            $table->unsignedBigInteger('amount');
            $table->datetime('paid_at');
            $table->string('status', 25)->default('pending_verification');
            $table->unsignedBigInteger('payer_user_id')->nullable();
            $table->unsignedBigInteger('received_by')->nullable();
            $table->unsignedBigInteger('verified_by')->nullable();
            $table->datetime('verified_at')->nullable();
            $table->text('rejected_reason')->nullable();
            $table->unsignedBigInteger('proof_file_id')->nullable();
            $table->unsignedBigInteger('cash_entry_id')->nullable();
            $table->string('idempotency_key', 100)->nullable();
            $table->text('notes')->nullable();
            // Kebijakan §4: created_at/updated_at TIMESTAMP nullable tanpa
            // default database (dikelola Eloquent).
            $table->timestamps();

            // Unique & index eksplisit baseline (nama & urutan kolom persis).
            $table->unique(['rw_id', 'payment_number'], 'uq_payments_number');
            $table->unique(['cash_entry_id'], 'uq_payments_cash_entry');
            $table->unique(['idempotency_key'], 'uq_payments_idempotency');
            $table->index(['household_id', 'status', 'paid_at'], 'idx_payments_household_status');
            $table->index(['cash_account_id', 'status', 'paid_at'], 'idx_payments_account_status');

            // Tiga FK baseline ON DELETE RESTRICT.
            $table->foreign('rw_id', 'fk_payments_rw')->references('id')->on('rws')->restrictOnDelete();
            $table->foreign('household_id', 'fk_payments_household')->references('id')->on('households')->restrictOnDelete();
            $table->foreign('cash_account_id', 'fk_payments_cash_account')->references('id')->on('cash_accounts')->restrictOnDelete();

            // Lima FK ON DELETE SET NULL.
            $table->foreign('payer_user_id', 'fk_payments_payer')->references('id')->on('users')->nullOnDelete();
            $table->foreign('received_by', 'fk_payments_receiver')->references('id')->on('users')->nullOnDelete();
            $table->foreign('verified_by', 'fk_payments_verifier')->references('id')->on('users')->nullOnDelete();
            $table->foreign('proof_file_id', 'fk_payments_proof')->references('id')->on('stored_files')->nullOnDelete();
            $table->foreign('cash_entry_id', 'fk_payments_cash_entry')->references('id')->on('cash_entries')->restrictOnDelete();
        });

        // CHECK constraint `chk_payments_method` ditegakkan MySQL 8.0.16+
        // (MIGRATION_STRATEGY §2), mengikuti pola migration cash_accounts.
        if (DB::connection()->getDriverName() === 'mysql') {
            DB::statement("ALTER TABLE `payments` ADD CONSTRAINT `chk_payments_method` CHECK (`payment_method` IN ('cash','bank_transfer','other'))");
        }

        // CHECK constraint `chk_payments_status` ditegakkan MySQL 8.0.16+
        // (MIGRATION_STRATEGY §2).
        if (DB::connection()->getDriverName() === 'mysql') {
            DB::statement("ALTER TABLE `payments` ADD CONSTRAINT `chk_payments_status` CHECK (`status` IN ('pending_verification','verified','rejected','reversed'))");
        }
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('payments');
    }
};
