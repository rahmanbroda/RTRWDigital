<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Phase 1A.5a — tabel `dues` (tagihan iuran per KK), sesuai
 * schema_mysql_v1.5.sql. Tabel pertama dari grup 06
 * `dues_payments_credit`; dibuat setelah `rws` (Phase 1A.1), `households`
 * (Phase 1A.1), dan `due_types` (Phase 1A.4b) yang direferensikan FK.
 *
 * Kebijakan timestamp (MIGRATION_STRATEGY §4): tabel memiliki `created_at`
 * dan `updated_at` → `$table->timestamps()` → TIMESTAMP NULL tanpa default
 * database (dikelola Eloquent). Perbedaan yang disengaja terhadap DDL
 * sumber (DEFAULT CURRENT_TIMESTAMP / ON UPDATE CURRENT_TIMESTAMP) —
 * kebijakan migration yang sudah ditetapkan, bukan perubahan SQL sumber.
 *
 * Constraint baseline:
 *  - unique `uq_dues_type_household_period` (due_type_id, household_id,
 *    period_key) — satu tagihan per jenis iuran, KK, dan periode;
 *  - index `idx_dues_rw_status_due` (rw_id, status, due_date),
 *    `idx_dues_household_status` (household_id, status),
 *    `idx_dues_rt_period` (rw_id, period_start); index pendukung FK dibiarkan
 *    pada MySQL (tidak dibuat manual agar tidak duplikat);
 *  - tiga FK ON DELETE RESTRICT: `fk_dues_rw`, `fk_dues_type`,
 *    `fk_dues_household`;
 *  - CHECK `chk_dues_status` (unpaid/partial/paid/cancelled/credited)
 *    ditegakkan MySQL 8.0.16+ via DB::statement() (guard driver MySQL).
 *
 * Aturan bisnis yang SENGAJA tidak dijadikan constraint di fase ini
 * (tanggung jawab Service/Policy fase berikutnya): kesesuaian `rw_id`
 * dengan RW milik `due_type_id`/`household_id`, perhitungan transisi status
 * tagihan, nominal positif, dan konsistensi tanggal periode (period_start ≤
 * period_end ≤ due_date). Baseline tidak punya CHECK/kolom tambahan — jangan
 * diarang. Tidak ada SoftDeletes (baseline tidak memiliki deleted_at).
 */
return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::create('dues', function (Blueprint $table) {
            $table->engine = 'InnoDB';
            $table->charset = 'utf8mb4';
            $table->collation = 'utf8mb4_unicode_ci';

            $table->id();
            $table->unsignedBigInteger('rw_id');
            $table->unsignedBigInteger('due_type_id');
            $table->unsignedBigInteger('household_id');
            $table->string('period_key', 30);
            $table->date('period_start')->nullable();
            $table->date('period_end')->nullable();
            $table->date('issued_at');
            $table->date('due_date')->nullable();
            // Baseline: BIGINT UNSIGNED (nominal rupiah, bilangan bulat).
            $table->unsignedBigInteger('amount');
            $table->string('status', 20)->default('unpaid');
            $table->text('notes')->nullable();
            $table->dateTime('generated_at')->nullable();
            // Kebijakan §4: created_at/updated_at TIMESTAMP nullable tanpa
            // default database (dikelola Eloquent).
            $table->timestamps();

            // Unique & index eksplisit baseline (nama & urutan kolom persis).
            $table->unique(['due_type_id', 'household_id', 'period_key'], 'uq_dues_type_household_period');
            $table->index(['rw_id', 'status', 'due_date'], 'idx_dues_rw_status_due');
            $table->index(['household_id', 'status'], 'idx_dues_household_status');
            $table->index(['rw_id', 'period_start'], 'idx_dues_rt_period');

            // Tiga FK baseline (semua ON DELETE RESTRICT).
            $table->foreign('rw_id', 'fk_dues_rw')->references('id')->on('rws')->restrictOnDelete();
            $table->foreign('due_type_id', 'fk_dues_type')->references('id')->on('due_types')->restrictOnDelete();
            $table->foreign('household_id', 'fk_dues_household')->references('id')->on('households')->restrictOnDelete();
        });

        // CHECK constraint ditegakkan MySQL 8.0.16+ (MIGRATION_STRATEGY §2),
        // mengikuti pola migration cash_accounts (guard driver MySQL).
        if (DB::connection()->getDriverName() === 'mysql') {
            DB::statement("ALTER TABLE `dues` ADD CONSTRAINT `chk_dues_status` CHECK (`status` IN ('unpaid','partial','paid','cancelled','credited'))");
        }
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('dues');
    }
};
