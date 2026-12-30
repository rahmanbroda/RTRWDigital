<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Phase 1A.5d - tabel `credit_allocations` (penggunaan saldo kredit KK untuk
 * tagihan), sesuai schema_mysql_v1.5.sql. Dibuat setelah
 * `household_credit_ledger` dan `dues`.
 *
 * Timestamp (MIGRATION_STRATEGY 4): tabel hanya memiliki `created_at`
 * TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP -> `timestamp('created_at')
 * ->nullable()->useCurrent()`, tanpa `updated_at`.
 *
 * Constraint baseline:
 *  - unique `uq_credit_allocation_ledger_due` (credit_ledger_id, due_id);
 *  - index `idx_credit_allocations_due` (due_id);
 *  - FK `fk_credit_allocations_ledger` -> household_credit_ledger.id
 *    (RESTRICT);
 *  - FK `fk_credit_allocations_due` -> dues.id (RESTRICT);
 *  - tanpa CHECK constraint pada baseline.
 */
return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::create('credit_allocations', function (Blueprint $table) {
            $table->engine = 'InnoDB';
            $table->charset = 'utf8mb4';
            $table->collation = 'utf8mb4_unicode_ci';

            $table->id();
            $table->unsignedBigInteger('credit_ledger_id');
            $table->unsignedBigInteger('due_id');
            $table->unsignedBigInteger('amount');
            // Baseline: TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP, tanpa updated_at.
            $table->timestamp('created_at')->nullable()->useCurrent();

            $table->unique(['credit_ledger_id', 'due_id'], 'uq_credit_allocation_ledger_due');
            $table->index(['due_id'], 'idx_credit_allocations_due');

            $table->foreign('credit_ledger_id', 'fk_credit_allocations_ledger')->references('id')->on('household_credit_ledger')->restrictOnDelete();
            $table->foreign('due_id', 'fk_credit_allocations_due')->references('id')->on('dues')->restrictOnDelete();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('credit_allocations');
    }
};
