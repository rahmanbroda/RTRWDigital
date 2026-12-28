<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Phase 1A.4c — menyelesaikan FK SIRKULAR antara `cash_transfers` dan
 * `cash_entries` sesuai ALTER TABLE baseline schema_mysql_v1.5.sql dan
 * MIGRATION_STRATEGY §2 (pola FK sirkular, analog
 * 2026_12_26_100006_add_households_head_resident_foreign_key):
 *
 *  - fk_cash_transfers_source_entry:      source_entry_id      → cash_entries.id (RESTRICT)
 *  - fk_cash_transfers_destination_entry: destination_entry_id → cash_entries.id (RESTRICT)
 *
 * Kedua kolom sudah dibuat nullable tanpa FK pada migration 400007 beserta
 * unique constraint baseline uq_cash_transfers_source_entry dan
 * uq_cash_transfers_destination_entry (yang sekaligus menjadi index
 * pendukung FK — MySQL memakai index yang kolom pertamanya kolom FK,
 * sehingga tidak dibuat index duplikat).
 *
 * Keamanan rollback: migration ini di-rollback SEBELUM `cash_entries`
 * (400008) dan `cash_transfer_logs` (400010) dihapus karena rollback
 * Laravel berjalan dalam urutan terbalik — FK sirkular dilepas sebelum
 * tabel yang direferensikannya (cash_entries) dihapus, sehingga rollback
 * berurutan 400010 → 400009 → 400008 → 400007 tidak pernah meninggalkan
 * FK yatim.
 */
return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::table('cash_transfers', function (Blueprint $table) {
            $table->foreign('source_entry_id', 'fk_cash_transfers_source_entry')
                ->references('id')->on('cash_entries')->restrictOnDelete();
            $table->foreign('destination_entry_id', 'fk_cash_transfers_destination_entry')
                ->references('id')->on('cash_entries')->restrictOnDelete();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('cash_transfers', function (Blueprint $table) {
            $table->dropForeign('fk_cash_transfers_source_entry');
            $table->dropForeign('fk_cash_transfers_destination_entry');
        });
    }
};
