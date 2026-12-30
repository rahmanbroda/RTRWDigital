<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Phase 1A.5c - tabel `payment_allocations` (pembagian pembayaran ke tagihan),
 * sesuai schema_mysql_v1.5.sql. Dibuat setelah `payments` dan `dues`.
 *
 * Baseline tidak memiliki `created_at`/`updated_at`; `allocated_at` adalah
 * DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP diisi database. Model
 * PaymentAllocation memakai `$timestamps = false`.
 *
 * Constraint baseline:
 *  - unique `uq_payment_allocation_order` (payment_id, allocation_order);
 *  - unique `uq_payment_due_allocation` (payment_id, due_id);
 *  - index `idx_payment_allocations_due` (due_id, reversed_at);
 *  - FK `fk_payment_allocations_payment` -> payments.id (RESTRICT);
 *  - FK `fk_payment_allocations_due` -> dues.id (RESTRICT);
 *  - FK `fk_payment_allocations_creator` -> users.id (SET NULL);
 *  - tanpa CHECK constraint pada baseline.
 *
 * Aturan bisnis (urutan alokasi, nominal positif, pembalikan, konsistensi
 * status tagihan) sengaja tidak dijadikan constraint di fase ini.
 */
return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::create('payment_allocations', function (Blueprint $table) {
            $table->engine = 'InnoDB';
            $table->charset = 'utf8mb4';
            $table->collation = 'utf8mb4_unicode_ci';

            $table->id();
            $table->unsignedBigInteger('payment_id');
            $table->unsignedBigInteger('due_id');
            $table->unsignedBigInteger('amount');
            $table->unsignedSmallInteger('allocation_order');
            // Baseline v1.5: DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP.
            $table->dateTime('allocated_at')->useCurrent();
            $table->dateTime('reversed_at')->nullable();
            $table->text('reversal_reason')->nullable();
            $table->unsignedBigInteger('created_by')->nullable();

            $table->unique(['payment_id', 'allocation_order'], 'uq_payment_allocation_order');
            $table->unique(['payment_id', 'due_id'], 'uq_payment_due_allocation');
            $table->index(['due_id', 'reversed_at'], 'idx_payment_allocations_due');

            $table->foreign('payment_id', 'fk_payment_allocations_payment')->references('id')->on('payments')->restrictOnDelete();
            $table->foreign('due_id', 'fk_payment_allocations_due')->references('id')->on('dues')->restrictOnDelete();
            $table->foreign('created_by', 'fk_payment_allocations_creator')->references('id')->on('users')->nullOnDelete();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('payment_allocations');
    }
};
