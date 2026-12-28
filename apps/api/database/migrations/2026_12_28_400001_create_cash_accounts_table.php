<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Phase 1A.4a — tabel `cash_accounts` (akun kas tunai/bank/lainnya per RW/RT),
 * sesuai schema_mysql_v1.5.sql.
 *
 * Kebijakan timestamp (MIGRATION_STRATEGY §4): `created_at`/`updated_at`
 * memakai `$table->timestamps()` → TIMESTAMP NULL tanpa default database
 * (Eloquent yang mengelola nilai). Ini perbedaan yang disengaja terhadap DDL
 * baseline v1.5 (DEFAULT CURRENT_TIMESTAMP / ON UPDATE CURRENT_TIMESTAMP) —
 * kebijakan migration yang sudah ditetapkan, bukan perubahan SQL sumber.
 *
 * Dua CHECK constraint baseline (MySQL 8.0.16+, MIGRATION_STRATEGY §2):
 *  - `chk_cash_accounts_scope`: scope 'rw' mengharuskan `rt_id IS NULL`;
 *    scope 'rt' mengharuskan `rt_id IS NOT NULL` (kombinasi lain ditolak).
 *  - `chk_cash_accounts_kind`: `account_kind` ∈ {cash, bank, other}.
 *
 * Tiga FK baseline: fk_cash_accounts_rw (RESTRICT), fk_cash_accounts_rt
 * (RESTRICT), fk_cash_accounts_creator (SET NULL). Index pendukung FK
 * dibiarkan pada MySQL (tidak dibuat manual agar tidak duplikat).
 *
 * Catatan scope fase: aturan lintas tabel (rt_id wajib berasal dari RW yang
 * sama dengan rw_id, kesesuaian jenis akun/kategori, kewenangan bendahara)
 * BUKAN tanggung jawab constraint database di subfase ini — akan ditangani
 * Service/Policy pada fase bisnis berikutnya.
 */
return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::create('cash_accounts', function (Blueprint $table) {
            $table->engine = 'InnoDB';
            $table->charset = 'utf8mb4';
            $table->collation = 'utf8mb4_unicode_ci';

            $table->id();
            $table->unsignedBigInteger('rw_id');
            $table->string('scope_type', 10);
            $table->unsignedBigInteger('rt_id')->nullable();
            $table->string('account_code', 30);
            $table->string('account_name', 120);
            $table->string('account_kind', 20)->default('cash');
            $table->boolean('is_active')->default(true);
            $table->unsignedBigInteger('created_by')->nullable();
            // Kebijakan timestamp §4: TIMESTAMP nullable tanpa default database.
            $table->timestamps();

            // Index eksplisit baseline (nama & urutan kolom persis).
            $table->unique(['rw_id', 'account_code'], 'uq_cash_accounts_code');
            $table->index(['rw_id', 'scope_type', 'rt_id', 'is_active'], 'idx_cash_accounts_scope');

            // FK baseline (index pendukung dibiarkan pada MySQL).
            $table->foreign('rw_id', 'fk_cash_accounts_rw')->references('id')->on('rws')->restrictOnDelete();
            $table->foreign('rt_id', 'fk_cash_accounts_rt')->references('id')->on('rts')->restrictOnDelete();
            $table->foreign('created_by', 'fk_cash_accounts_creator')->references('id')->on('users')->nullOnDelete();
        });

        // CHECK constraint ditegakkan MySQL 8.0.16+ (MIGRATION_STRATEGY §2),
        // mengikuti pola migration organization_positions (guard driver MySQL).
        if (DB::connection()->getDriverName() === 'mysql') {
            DB::statement("ALTER TABLE `cash_accounts` ADD CONSTRAINT `chk_cash_accounts_scope` CHECK ((`scope_type` = 'rw' AND `rt_id` IS NULL) OR (`scope_type` = 'rt' AND `rt_id` IS NOT NULL))");
            DB::statement("ALTER TABLE `cash_accounts` ADD CONSTRAINT `chk_cash_accounts_kind` CHECK (`account_kind` IN ('cash','bank','other'))");
        }
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('cash_accounts');
    }
};
