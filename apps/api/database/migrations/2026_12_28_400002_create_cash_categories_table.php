<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Phase 1A.4a — tabel `cash_categories` (kategori income/expense per akun kas),
 * sesuai schema_mysql_v1.5.sql. Dibuat SETELAH `cash_accounts` karena memiliki
 * FK fk_cash_categories_account ke cash_accounts.id.
 *
 * Kebijakan timestamp (MIGRATION_STRATEGY §4): `created_at`/`updated_at`
 * memakai `$table->timestamps()` → TIMESTAMP NULL tanpa default database
 * (Eloquent yang mengelola nilai). Ini perbedaan yang disengaja terhadap DDL
 * baseline v1.5 (DEFAULT CURRENT_TIMESTAMP / ON UPDATE CURRENT_TIMESTAMP) —
 * kebijakan migration yang sudah ditetapkan, bukan perubahan SQL sumber.
 *
 * CHECK constraint baseline: `chk_cash_categories_type` — `category_type` ∈
 * {income, expense}.
 *
 * Catatan perilaku unique `uq_cash_categories_code` (rw_id, cash_account_id,
 * category_code): karena dua kolom terakhir nullable, MySQL menerima beberapa
 * kombinasi yang memiliki nilai NULL meskipun kolom lainnya sama (semantik
 * NULL pada unique index). Perilaku baseline dipertahankan TANPA generated
 * column, trigger, atau constraint tambahan — penegakan keunikan kategori
 * yang lebih ketat adalah pekerjaan fase Service Layer berikutnya.
 */
return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::create('cash_categories', function (Blueprint $table) {
            $table->engine = 'InnoDB';
            $table->charset = 'utf8mb4';
            $table->collation = 'utf8mb4_unicode_ci';

            $table->id();
            $table->unsignedBigInteger('rw_id');
            $table->unsignedBigInteger('cash_account_id')->nullable();
            $table->string('category_type', 12);
            $table->string('category_code', 30)->nullable();
            $table->string('name', 120);
            $table->boolean('is_active')->default(true);
            $table->smallInteger('sort_order')->default(0);
            // Kebijakan timestamp §4: TIMESTAMP nullable tanpa default database.
            $table->timestamps();

            // Index eksplisit baseline (nama & urutan kolom persis).
            $table->unique(['rw_id', 'cash_account_id', 'category_code'], 'uq_cash_categories_code');
            $table->index(['rw_id', 'category_type', 'is_active'], 'idx_cash_categories_type');

            // FK baseline (index pendukung dibiarkan pada MySQL).
            $table->foreign('rw_id', 'fk_cash_categories_rw')->references('id')->on('rws')->restrictOnDelete();
            $table->foreign('cash_account_id', 'fk_cash_categories_account')->references('id')->on('cash_accounts')->restrictOnDelete();
        });

        // CHECK constraint ditegakkan MySQL 8.0.16+ (MIGRATION_STRATEGY §2),
        // mengikuti pola migration organization_positions (guard driver MySQL).
        if (DB::connection()->getDriverName() === 'mysql') {
            DB::statement("ALTER TABLE `cash_categories` ADD CONSTRAINT `chk_cash_categories_type` CHECK (`category_type` IN ('income','expense'))");
        }
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('cash_categories');
    }
};
