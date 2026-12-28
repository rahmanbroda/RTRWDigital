<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Phase 1A.4d — tabel `cash_report_lines` (baris laporan kas per kategori
 * / tipe entri), sesuai schema_mysql_v1.5.sql. Dibuat SETELAH `cash_reports`
 * (migration 400012) karena memiliki FK fk_cash_report_lines_report →
 * cash_reports.id; `cash_categories` sudah tersedia sejak Phase 1A.4a.
 *
 * Tabel baseline TIDAK memiliki kolom `created_at`/`updated_at` — model
 * CashReportLine menetapkan `$timestamps = false` (pola sama dengan
 * StoredFile, Phase 1A.3a). Tidak ada CHECK constraint baseline pada tabel
 * ini (nilai entry_type tidak dibatasi di level database — aturan bisnis
 * Service Layer pada fase berikutnya).
 *
 * Dua FK baseline: fk_cash_report_lines_report (RESTRICT) dan
 * fk_cash_report_lines_category (SET NULL — category_id nullable sesuai
 * baseline dan tidak diubah menjadi NOT NULL).
 *
 * Tipe kolom baseline: amount BIGINT BERSIGN tanpa default, sort_order
 * SMALLINT default 0, line_label VARCHAR(160), entry_type VARCHAR(20)
 * NOT NULL tanpa default.
 */
return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::create('cash_report_lines', function (Blueprint $table) {
            $table->engine = 'InnoDB';
            $table->charset = 'utf8mb4';
            $table->collation = 'utf8mb4_unicode_ci';

            $table->id();
            $table->unsignedBigInteger('cash_report_id');
            $table->unsignedBigInteger('category_id')->nullable();
            $table->string('entry_type', 20);
            $table->string('line_label', 160);
            $table->bigInteger('amount');
            $table->smallInteger('sort_order')->default(0);
            // Baseline tanpa created_at/updated_at → tidak ada kolom timestamp.

            // Index eksplisit baseline (nama & urutan kolom persis).
            $table->index(['cash_report_id', 'sort_order'], 'idx_cash_report_lines_report');

            // FK baseline (index pendukung dibiarkan pada MySQL;
            // idx_cash_report_lines_report sudah menjadi index pendukung
            // FK cash_report_id).
            $table->foreign('cash_report_id', 'fk_cash_report_lines_report')->references('id')->on('cash_reports')->restrictOnDelete();
            $table->foreign('category_id', 'fk_cash_report_lines_category')->references('id')->on('cash_categories')->nullOnDelete();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('cash_report_lines');
    }
};
