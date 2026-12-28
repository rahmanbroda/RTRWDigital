<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Phase 1A.4c — tabel `cash_transfers` (transfer kas antar-akun), sesuai
 * schema_mysql_v1.5.sql. Dibuat SEBELUM `cash_entries` (migration 400008)
 * karena cash_entries memiliki FK fk_cash_entries_transfer →
 * cash_transfers.id. Dua FK sirkular cash_transfers.source_entry_id /
 * destination_entry_id → cash_entries.id ditambahkan pada migration terpisah
 * (400009) setelah `cash_entries` tersedia (MIGRATION_STRATEGY §2 — pola FK
 * sirkular, analog fk_households_head_resident).
 *
 * Kebijakan timestamp (MIGRATION_STRATEGY §4): `created_at`/`updated_at`
 * memakai `$table->timestamps()` → TIMESTAMP NULL tanpa default database
 * (Eloquent yang mengelola nilai). Perbedaan yang disengaja terhadap DDL
 * baseline v1.5 (DEFAULT CURRENT_TIMESTAMP / ON UPDATE CURRENT_TIMESTAMP) —
 * kebijakan migration yang sudah ditetapkan, bukan perubahan SQL sumber.
 *
 * Dua CHECK constraint baseline (MySQL 8.0.16+, MIGRATION_STRATEGY §2):
 *  - `chk_cash_transfer_accounts`: kas sumber dan tujuan harus berbeda
 *    (`source_cash_account_id <> destination_cash_account_id`);
 *  - `chk_cash_transfer_status`: status ∈ {draft, sent, received, rejected,
 *    cancelled}.
 *
 * Tujuh FK baseline: fk_cash_transfers_rw, _source, _destination, _creator
 * (RESTRICT) serta fk_cash_transfers_sender, _receiver, _proof (SET NULL).
 * `proof_file_id` → `stored_files` aman karena stored_files sudah tersedia
 * sejak Phase 1A.3. Index pendukung FK dibiarkan pada MySQL (tidak dibuat
 * manual agar tidak duplikat).
 *
 * `source_entry_id` dan `destination_entry_id` dibuat nullable TANPA FK;
 * unique constraint baseline uq_cash_transfers_source_entry dan
 * uq_cash_transfers_destination_entry tetap dipasang bersama tabel (unique
 * tidak memerlukan tabel referensi).
 *
 * Catatan amount: BIGINT UNSIGNED sesuai baseline (bukan FLOAT/DOUBLE/
 * DECIMAL); tidak ada aturan amount > 0 di baseline sehingga tidak
 * ditambahkan. Catatan scope fase: aturan bisnis lintas tabel (kesesuaian
 * RW kas sumber/tujuan, kewenangan pengguna, validasi saldo, transisi
 * status, konsistensi pasangan entri transfer, dan reversal) BUKAN
 * tanggung jawab constraint database di subfase ini — akan ditangani
 * Service/Policy pada fase bisnis berikutnya.
 */
return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::create('cash_transfers', function (Blueprint $table) {
            $table->engine = 'InnoDB';
            $table->charset = 'utf8mb4';
            $table->collation = 'utf8mb4_unicode_ci';

            $table->id();
            $table->unsignedBigInteger('rw_id');
            $table->string('transfer_number', 60);
            $table->unsignedBigInteger('source_cash_account_id');
            $table->unsignedBigInteger('destination_cash_account_id');
            // Baseline: BIGINT UNSIGNED (jangan FLOAT/DOUBLE/DECIMAL).
            $table->unsignedBigInteger('amount');
            $table->string('status', 20)->default('draft');
            $table->date('transfer_date');
            $table->dateTime('sent_at')->nullable();
            $table->dateTime('received_at')->nullable();
            $table->unsignedBigInteger('created_by');
            $table->unsignedBigInteger('sent_by')->nullable();
            $table->unsignedBigInteger('received_by')->nullable();
            // Kolom FK sirkular: nullable tanpa FK (ditambahkan migration
            // 400009 setelah cash_entries tersedia).
            $table->unsignedBigInteger('source_entry_id')->nullable();
            $table->unsignedBigInteger('destination_entry_id')->nullable();
            $table->unsignedBigInteger('proof_file_id')->nullable();
            $table->text('notes')->nullable();
            // Kebijakan timestamp §4: TIMESTAMP nullable tanpa default database.
            $table->timestamps();

            // Index eksplisit baseline (nama & urutan kolom persis).
            $table->unique(['rw_id', 'transfer_number'], 'uq_cash_transfers_number');
            $table->unique(['source_entry_id'], 'uq_cash_transfers_source_entry');
            $table->unique(['destination_entry_id'], 'uq_cash_transfers_destination_entry');
            $table->index(['rw_id', 'status', 'transfer_date'], 'idx_cash_transfers_status');

            // FK baseline (index pendukung dibiarkan pada MySQL).
            $table->foreign('rw_id', 'fk_cash_transfers_rw')->references('id')->on('rws')->restrictOnDelete();
            $table->foreign('source_cash_account_id', 'fk_cash_transfers_source')->references('id')->on('cash_accounts')->restrictOnDelete();
            $table->foreign('destination_cash_account_id', 'fk_cash_transfers_destination')->references('id')->on('cash_accounts')->restrictOnDelete();
            $table->foreign('created_by', 'fk_cash_transfers_creator')->references('id')->on('users')->restrictOnDelete();
            $table->foreign('sent_by', 'fk_cash_transfers_sender')->references('id')->on('users')->nullOnDelete();
            $table->foreign('received_by', 'fk_cash_transfers_receiver')->references('id')->on('users')->nullOnDelete();
            $table->foreign('proof_file_id', 'fk_cash_transfers_proof')->references('id')->on('stored_files')->nullOnDelete();
        });

        // CHECK constraint ditegakkan MySQL 8.0.16+ (MIGRATION_STRATEGY §2),
        // mengikuti pola migration cash_accounts (guard driver MySQL).
        if (DB::connection()->getDriverName() === 'mysql') {
            DB::statement('ALTER TABLE `cash_transfers` ADD CONSTRAINT `chk_cash_transfer_accounts` CHECK (`source_cash_account_id` <> `destination_cash_account_id`)');
            DB::statement("ALTER TABLE `cash_transfers` ADD CONSTRAINT `chk_cash_transfer_status` CHECK (`status` IN ('draft','sent','received','rejected','cancelled'))");
        }
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('cash_transfers');
    }
};
