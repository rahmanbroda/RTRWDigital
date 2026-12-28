<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Phase 1A.4c — tabel `cash_entries` (journal entry buku kas), sesuai
 * schema_mysql_v1.5.sql. Dibuat SETELAH `cash_transfers` (migration 400007)
 * karena memiliki FK fk_cash_entries_transfer → cash_transfers.id;
 * `cash_accounts` dan `cash_categories` sudah tersedia sejak Phase 1A.4a,
 * dan `stored_files` sejak Phase 1A.3.
 *
 * Kebijakan timestamp (MIGRATION_STRATEGY §4): `created_at`/`updated_at`
 * memakai `$table->timestamps()` → TIMESTAMP NULL tanpa default database
 * (Eloquent yang mengelola nilai). Perbedaan yang disengaja terhadap DDL
 * baseline v1.5 (DEFAULT CURRENT_TIMESTAMP / ON UPDATE CURRENT_TIMESTAMP) —
 * kebijakan migration yang sudah ditetapkan, bukan perubahan SQL sumber.
 *
 * Dua CHECK constraint baseline (MySQL 8.0.16+, MIGRATION_STRATEGY §2):
 *  - `chk_cash_entries_type`: entry_type ∈ {income, expense, transfer_out,
 *    transfer_in, opening_balance, adjustment_in, adjustment_out};
 *  - `chk_cash_entries_status`: status ∈ {draft, pending_approval, posted,
 *    reversed, void}.
 *
 * Enam FK baseline pada CREATE TABLE: fk_cash_entries_account, _category,
 * _transfer, _creator (RESTRICT) serta fk_cash_entries_approver,
 * _attachment (SET NULL → stored_files). Self-referencing FK
 * `fk_cash_entries_reversal` (reversal_of_id → cash_entries.id, RESTRICT)
 * ditambahkan via `Schema::table` SETELAH tabel tersedia sesuai
 * MIGRATION_STRATEGY §2 (pola self-FK).
 *
 * Catatan scope fase: aturan bisnis seperti konsistensi saldo, pasangan
 * entri dengan transfer_id sama (PRD KAS-08), logika reversal, dan nominal
 * positif BUKAN tanggung jawab constraint database di subfase ini — akan
 * ditangani Service/Policy pada fase bisnis berikutnya. Baseline tidak
 * memuat CHECK amount > 0 sehingga tidak ditambahkan. entry_type pada
 * baseline NOT NULL TANPA default database.
 */
return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::create('cash_entries', function (Blueprint $table) {
            $table->engine = 'InnoDB';
            $table->charset = 'utf8mb4';
            $table->collation = 'utf8mb4_unicode_ci';

            $table->id();
            $table->unsignedBigInteger('cash_account_id');
            $table->unsignedBigInteger('category_id')->nullable();
            $table->unsignedBigInteger('transfer_id')->nullable();
            $table->string('entry_number', 60);
            $table->date('entry_date');
            // Baseline: NOT NULL TANPA default database.
            $table->string('entry_type', 20);
            // Baseline: BIGINT UNSIGNED (jangan FLOAT/DOUBLE/DECIMAL).
            $table->unsignedBigInteger('amount');
            $table->text('description')->nullable();
            $table->string('source_type', 50)->nullable();
            $table->unsignedBigInteger('source_id')->nullable();
            $table->string('status', 20)->default('draft');
            $table->unsignedBigInteger('created_by');
            $table->unsignedBigInteger('approved_by')->nullable();
            $table->dateTime('approved_at')->nullable();
            $table->dateTime('posted_at')->nullable();
            // Kolom self-FK: nullable, FK ditambahkan via Schema::table di bawah.
            $table->unsignedBigInteger('reversal_of_id')->nullable();
            $table->unsignedBigInteger('attachment_file_id')->nullable();
            // Kebijakan timestamp §4: TIMESTAMP nullable tanpa default database.
            $table->timestamps();

            // Index eksplisit baseline (nama & urutan kolom persis).
            $table->unique(['cash_account_id', 'entry_number'], 'uq_cash_entries_number');
            $table->unique(['source_type', 'source_id'], 'uq_cash_entries_source');
            $table->index(['cash_account_id', 'entry_date', 'status'], 'idx_cash_entries_account_date');
            $table->index(['transfer_id'], 'idx_cash_entries_transfer');
            $table->index(['category_id', 'entry_date'], 'idx_cash_entries_category');

            // FK baseline (index pendukung dibiarkan pada MySQL).
            $table->foreign('cash_account_id', 'fk_cash_entries_account')->references('id')->on('cash_accounts')->restrictOnDelete();
            $table->foreign('category_id', 'fk_cash_entries_category')->references('id')->on('cash_categories')->restrictOnDelete();
            $table->foreign('transfer_id', 'fk_cash_entries_transfer')->references('id')->on('cash_transfers')->restrictOnDelete();
            $table->foreign('created_by', 'fk_cash_entries_creator')->references('id')->on('users')->restrictOnDelete();
            $table->foreign('approved_by', 'fk_cash_entries_approver')->references('id')->on('users')->nullOnDelete();
            $table->foreign('attachment_file_id', 'fk_cash_entries_attachment')->references('id')->on('stored_files')->nullOnDelete();
        });

        // Self-referencing FK ditambahkan via Schema::table setelah tabel
        // tersedia (MIGRATION_STRATEGY §2 — pola self-FK cash_entries).
        Schema::table('cash_entries', function (Blueprint $table) {
            $table->foreign('reversal_of_id', 'fk_cash_entries_reversal')->references('id')->on('cash_entries')->restrictOnDelete();
        });

        // CHECK constraint ditegakkan MySQL 8.0.16+ (MIGRATION_STRATEGY §2),
        // mengikuti pola migration cash_accounts (guard driver MySQL).
        if (DB::connection()->getDriverName() === 'mysql') {
            DB::statement("ALTER TABLE `cash_entries` ADD CONSTRAINT `chk_cash_entries_type` CHECK (`entry_type` IN ('income','expense','transfer_out','transfer_in','opening_balance','adjustment_in','adjustment_out'))");
            DB::statement("ALTER TABLE `cash_entries` ADD CONSTRAINT `chk_cash_entries_status` CHECK (`status` IN ('draft','pending_approval','posted','reversed','void'))");
        }
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        // Self-FK fk_cash_entries_reversal ikut dilepas bersama tabel; FK
        // sirkular pada cash_transfers sudah dilepas lebih dulu oleh
        // migration 400009 (rollback berjalan dalam urutan terbalik).
        Schema::dropIfExists('cash_entries');
    }
};
