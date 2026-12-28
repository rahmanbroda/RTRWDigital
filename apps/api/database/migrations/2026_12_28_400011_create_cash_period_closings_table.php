<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Phase 1A.4d — tabel `cash_period_closings` (tutup buku periodik bulanan
 * per akun kas), sesuai schema_mysql_v1.5.sql. Tabel ini bagian dari grup
 * 05 `cash_transfer_entries` dan dibuat setelah `cash_accounts`
 * (Phase 1A.4a) serta `users` (Phase 1A.2.1) yang direferensikan FK.
 *
 * Kebijakan timestamp (MIGRATION_STRATEGY §4): `created_at`/`updated_at`
 * memakai `$table->timestamps()` → TIMESTAMP NULL tanpa default database
 * (Eloquent yang mengelola nilai). Ini perbedaan yang disengaja terhadap
 * DDL baseline v1.5 (DEFAULT CURRENT_TIMESTAMP / ON UPDATE CURRENT_TIMESTAMP)
 * — kebijakan migration yang sudah ditetapkan, bukan perubahan SQL sumber.
 *
 * Dua CHECK constraint baseline (MySQL 8.0.16+, MIGRATION_STRATEGY §2):
 *  - `chk_cash_closing_month`: period_month BETWEEN 1 AND 12;
 *  - `chk_cash_closing_status`: status ∈ {open, closed, reopened}.
 *
 * Tiga FK baseline: fk_cash_closing_account (RESTRICT),
 * fk_cash_closing_closed_by (SET NULL), fk_cash_closing_reopened_by
 * (SET NULL). Index pendukung FK dibiarkan pada MySQL (tidak dibuat manual
 * agar tidak duplikat).
 *
 * Tipe kolom saldo mengikuti baseline secara persis: opening_balance dan
 * closing_balance BIGINT BERSIGN (default 0 — saldo boleh negatif),
 * total_income dan total_expense BIGINT UNSIGNED (default 0). Tidak ada
 * constraint bisnis tambahan (perhitungan saldo, workflow tutup buku /
 * buka kembali) — tanggung jawab Service/Policy pada fase berikutnya.
 */
return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::create('cash_period_closings', function (Blueprint $table) {
            $table->engine = 'InnoDB';
            $table->charset = 'utf8mb4';
            $table->collation = 'utf8mb4_unicode_ci';

            $table->id();
            $table->unsignedBigInteger('cash_account_id');
            $table->unsignedSmallInteger('period_year');
            $table->unsignedTinyInteger('period_month');
            // Baseline: BIGINT bersign (saldo boleh negatif), default 0.
            $table->bigInteger('opening_balance')->default(0);
            $table->unsignedBigInteger('total_income')->default(0);
            $table->unsignedBigInteger('total_expense')->default(0);
            $table->bigInteger('closing_balance')->default(0);
            $table->string('status', 20)->default('open');
            $table->unsignedBigInteger('closed_by')->nullable();
            $table->dateTime('closed_at')->nullable();
            $table->unsignedBigInteger('reopened_by')->nullable();
            $table->dateTime('reopened_at')->nullable();
            $table->text('reopen_reason')->nullable();
            // Kebijakan timestamp §4: TIMESTAMP nullable tanpa default database.
            $table->timestamps();

            // Unique eksplisit baseline (nama & urutan kolom persis).
            $table->unique(['cash_account_id', 'period_year', 'period_month'], 'uq_cash_closing_account_period');

            // FK baseline (index pendukung dibiarkan pada MySQL).
            $table->foreign('cash_account_id', 'fk_cash_closing_account')->references('id')->on('cash_accounts')->restrictOnDelete();
            $table->foreign('closed_by', 'fk_cash_closing_closed_by')->references('id')->on('users')->nullOnDelete();
            $table->foreign('reopened_by', 'fk_cash_closing_reopened_by')->references('id')->on('users')->nullOnDelete();
        });

        // CHECK constraint ditegakkan MySQL 8.0.16+ (MIGRATION_STRATEGY §2),
        // mengikuti pola migration cash_accounts (guard driver MySQL).
        if (DB::connection()->getDriverName() === 'mysql') {
            DB::statement('ALTER TABLE `cash_period_closings` ADD CONSTRAINT `chk_cash_closing_month` CHECK (`period_month` BETWEEN 1 AND 12)');
            DB::statement("ALTER TABLE `cash_period_closings` ADD CONSTRAINT `chk_cash_closing_status` CHECK (`status` IN ('open','closed','reopened'))");
        }
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('cash_period_closings');
    }
};
