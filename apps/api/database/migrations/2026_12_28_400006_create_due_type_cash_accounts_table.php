<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Phase 1A.4b — tabel `due_type_cash_accounts` (kas penerimaan yang
 * diizinkan per jenis iuran), sesuai schema_mysql_v1.5.sql. Dibuat SETELAH
 * `due_types` karena memiliki FK fk_due_type_cash_due_type ke due_types.id;
 * `cash_accounts` sudah tersedia sejak Phase 1A.4a.
 *
 * Kebijakan timestamp (MIGRATION_STRATEGY §4): tabel tanpa `updated_at` di
 * baseline memakai `timestamp('created_at')->nullable()->useCurrent()` →
 * TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP (sesuai DDL baseline); Eloquent
 * tetap mengelola created_at (model DueTypeCashAccount: UPDATED_AT = null).
 * Tidak ada ON UPDATE CURRENT_TIMESTAMP.
 *
 * Dua FK baseline: fk_due_type_cash_due_type (RESTRICT),
 * fk_due_type_cash_account (RESTRICT). Tidak ada CHECK constraint baseline
 * pada tabel ini. Index pendukung FK dibiarkan pada MySQL (tidak dibuat
 * manual agar tidak duplikat).
 *
 * Catatan: TIDAK ada unique constraint tambahan untuk membatasi jumlah
 * baris is_default = 1 per due type karena tidak tercantum dalam baseline —
 * penegakan aturan itu adalah pekerjaan Service/Policy fase berikutnya.
 */
return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::create('due_type_cash_accounts', function (Blueprint $table) {
            $table->engine = 'InnoDB';
            $table->charset = 'utf8mb4';
            $table->collation = 'utf8mb4_unicode_ci';

            $table->id();
            $table->unsignedBigInteger('due_type_id');
            $table->unsignedBigInteger('cash_account_id');
            $table->boolean('is_default')->default(false);
            // Kebijakan timestamp §4: tanpa updated_at; created_at nullable
            // dengan default database CURRENT_TIMESTAMP (sesuai baseline).
            $table->timestamp('created_at')->nullable()->useCurrent();

            // Index eksplisit baseline (nama & urutan kolom persis).
            $table->unique(['due_type_id', 'cash_account_id'], 'uq_due_type_cash_account');
            $table->index(['due_type_id', 'is_default'], 'idx_due_type_cash_default');

            // FK baseline (index pendukung dibiarkan pada MySQL).
            $table->foreign('due_type_id', 'fk_due_type_cash_due_type')->references('id')->on('due_types')->restrictOnDelete();
            $table->foreign('cash_account_id', 'fk_due_type_cash_account')->references('id')->on('cash_accounts')->restrictOnDelete();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('due_type_cash_accounts');
    }
};
