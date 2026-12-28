<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Phase 1A.4d — tabel `cash_reports` (laporan kas periodik per akun),
 * sesuai schema_mysql_v1.5.sql. Dibuat setelah `cash_accounts`
 * (Phase 1A.4a), `users` (Phase 1A.2.1), dan `stored_files` (Phase 1A.3)
 * yang direferensikan FK — `pdf_file_id` → `stored_files.id` benar-benar
 * terhubung ke tabel tersebut (tidak ditunda).
 *
 * Kebijakan timestamp (MIGRATION_STRATEGY §4): `created_at`/`updated_at`
 * memakai `$table->timestamps()` → TIMESTAMP NULL tanpa default database
 * (Eloquent yang mengelola nilai). Perbedaan yang disengaja terhadap DDL
 * baseline v1.5 — kebijakan migration yang sudah ditetapkan.
 *
 * Dua CHECK constraint baseline (MySQL 8.0.16+, MIGRATION_STRATEGY §2):
 *  - `chk_cash_report_dates`: period_end >= period_start;
 *  - `chk_cash_report_status`: report_status ∈ {draft, published, archived}.
 *
 * Tiga FK baseline: fk_cash_reports_account (RESTRICT),
 * fk_cash_reports_publisher (SET NULL), fk_cash_reports_pdf (SET NULL).
 *
 * Tipe kolom baseline: keempat kolom saldo (opening_balance, total_income,
 * total_expense, closing_balance) adalah BIGINT BERSIGN default 0 —
 * berbeda dari cash_period_closings yang total_income/total_expense-nya
 * UNSIGNED (ikuti baseline secara persis, tidak diseragamkan).
 *
 * Catatan scope fase: generation/publikasi laporan, PDF/Excel generator,
 * dan perhitungan saldo bukan tanggung jawab subfase ini — pekerjaan
 * Service Layer pada fase berikutnya.
 */
return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::create('cash_reports', function (Blueprint $table) {
            $table->engine = 'InnoDB';
            $table->charset = 'utf8mb4';
            $table->collation = 'utf8mb4_unicode_ci';

            $table->id();
            $table->unsignedBigInteger('cash_account_id');
            $table->date('period_start');
            $table->date('period_end');
            $table->string('report_status', 20)->default('draft');
            // Baseline: BIGINT bersign, default 0.
            $table->bigInteger('opening_balance')->default(0);
            $table->bigInteger('total_income')->default(0);
            $table->bigInteger('total_expense')->default(0);
            $table->bigInteger('closing_balance')->default(0);
            $table->dateTime('published_at')->nullable();
            $table->unsignedBigInteger('published_by')->nullable();
            $table->unsignedBigInteger('pdf_file_id')->nullable();
            $table->text('notes')->nullable();
            // Kebijakan timestamp §4: TIMESTAMP nullable tanpa default database.
            $table->timestamps();

            // Unique & index eksplisit baseline (nama & urutan kolom persis).
            $table->unique(['cash_account_id', 'period_start', 'period_end'], 'uq_cash_reports_account_period');
            $table->index(['report_status', 'published_at'], 'idx_cash_reports_status');

            // FK baseline (index pendukung dibiarkan pada MySQL).
            $table->foreign('cash_account_id', 'fk_cash_reports_account')->references('id')->on('cash_accounts')->restrictOnDelete();
            $table->foreign('published_by', 'fk_cash_reports_publisher')->references('id')->on('users')->nullOnDelete();
            $table->foreign('pdf_file_id', 'fk_cash_reports_pdf')->references('id')->on('stored_files')->nullOnDelete();
        });

        // CHECK constraint ditegakkan MySQL 8.0.16+ (MIGRATION_STRATEGY §2),
        // mengikuti pola migration cash_accounts (guard driver MySQL).
        if (DB::connection()->getDriverName() === 'mysql') {
            DB::statement('ALTER TABLE `cash_reports` ADD CONSTRAINT `chk_cash_report_dates` CHECK (`period_end` >= `period_start`)');
            DB::statement("ALTER TABLE `cash_reports` ADD CONSTRAINT `chk_cash_report_status` CHECK (`report_status` IN ('draft','published','archived'))");
        }
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        // cash_report_lines (migration 400013) di-rollback SEBELUM migration
        // ini (urutan terbalik), sehingga FK-nya ke cash_reports sudah
        // dilepas — tidak ada FK yatim.
        Schema::dropIfExists('cash_reports');
    }
};
