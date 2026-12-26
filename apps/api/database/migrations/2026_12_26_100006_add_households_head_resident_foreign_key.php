<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Phase 1A.1 — menambahkan FK sirkular `fk_households_head_resident`
 * (households.head_resident_id → residents.id, ON DELETE SET NULL) setelah
 * tabel `residents` tersedia. Pola sesuai MIGRATION_STRATEGY §2.
 */
return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::table('households', function (Blueprint $table) {
            $table->foreign('head_resident_id', 'fk_households_head_resident')
                ->references('id')->on('residents')
                ->nullOnDelete();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('households', function (Blueprint $table) {
            $table->dropForeign('fk_households_head_resident');
        });
    }
};
