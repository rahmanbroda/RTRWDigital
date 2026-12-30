<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Phase 1A.5d - tabel `household_credit_ledger` (buku kredit KK), sesuai
 * schema_mysql_v1.5.sql. Dibuat setelah `payments`, `cash_accounts`, dan
 * `cash_entries`.
 *
 * Timestamp (MIGRATION_STRATEGY 4): tabel hanya memiliki `created_at`
 * TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP -> `timestamp('created_at')
 * ->nullable()->useCurrent()`, tanpa `updated_at`.
 *
 * Constraint baseline:
 *  - index `idx_credit_household_date` (household_id, entry_date);
 *  - index `idx_credit_payment` (payment_id);
 *  - unique `uq_credit_cash_entry` (cash_entry_id);
 *  - FK `fk_credit_household` -> households.id (RESTRICT);
 *  - FK `fk_credit_payment` -> payments.id (RESTRICT);
 *  - FK `fk_credit_cash_account` -> cash_accounts.id (RESTRICT);
 *  - FK `fk_credit_cash_entry` -> cash_entries.id (RESTRICT);
 *  - FK `fk_credit_creator` -> users.id (SET NULL);
 *  - CHECK `chk_credit_entry_type` (credit/use/refund/adjustment_credit/
 *    adjustment_debit) ditegakkan MySQL 8.0.16+ via DB::statement().
 *
 * `reference_type`/`reference_id` adalah referensi fleksibel tanpa FK
 * (sesuai baseline). Aturan bisnis saldo kredit, refund, dan penggunaan
 * kredit adalah tanggung jawab Service Layer fase berikutnya.
 */
return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::create('household_credit_ledger', function (Blueprint $table) {
            $table->engine = 'InnoDB';
            $table->charset = 'utf8mb4';
            $table->collation = 'utf8mb4_unicode_ci';

            $table->id();
            $table->unsignedBigInteger('household_id');
            $table->unsignedBigInteger('payment_id')->nullable();
            $table->unsignedBigInteger('cash_account_id')->nullable();
            $table->unsignedBigInteger('cash_entry_id')->nullable();
            $table->string('entry_type', 20);
            $table->unsignedBigInteger('amount');
            $table->date('entry_date');
            $table->string('reference_type', 40)->nullable();
            $table->unsignedBigInteger('reference_id')->nullable();
            $table->text('description')->nullable();
            $table->unsignedBigInteger('created_by')->nullable();
            // Baseline: TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP, tanpa updated_at.
            $table->timestamp('created_at')->nullable()->useCurrent();

            $table->index(['household_id', 'entry_date'], 'idx_credit_household_date');
            $table->index(['payment_id'], 'idx_credit_payment');
            $table->unique(['cash_entry_id'], 'uq_credit_cash_entry');

            $table->foreign('household_id', 'fk_credit_household')->references('id')->on('households')->restrictOnDelete();
            $table->foreign('payment_id', 'fk_credit_payment')->references('id')->on('payments')->restrictOnDelete();
            $table->foreign('cash_account_id', 'fk_credit_cash_account')->references('id')->on('cash_accounts')->restrictOnDelete();
            $table->foreign('cash_entry_id', 'fk_credit_cash_entry')->references('id')->on('cash_entries')->restrictOnDelete();
            $table->foreign('created_by', 'fk_credit_creator')->references('id')->on('users')->nullOnDelete();
        });

        if (DB::connection()->getDriverName() === 'mysql') {
            DB::statement("ALTER TABLE `household_credit_ledger` ADD CONSTRAINT `chk_credit_entry_type` CHECK (`entry_type` IN ('credit','use','refund','adjustment_credit','adjustment_debit'))");
        }
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('household_credit_ledger');
    }
};
