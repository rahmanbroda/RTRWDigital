<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Phase 1A.1 — tabel `houses` (unit/alamat rumah pada satu RT), sesuai schema_mysql_v1.5.sql.
 */
return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::create('houses', function (Blueprint $table) {
            $table->engine = 'InnoDB';
            $table->charset = 'utf8mb4';
            $table->collation = 'utf8mb4_unicode_ci';

            $table->id();
            $table->unsignedBigInteger('rt_id');
            $table->string('house_code', 40)->nullable();
            $table->string('street_name', 150)->nullable();
            $table->string('house_number', 30)->nullable();
            $table->string('block_name', 30)->nullable();
            $table->text('address_detail')->nullable();
            $table->string('occupancy_status', 30)->default('occupied');
            $table->text('notes')->nullable();
            $table->timestamps();

            $table->unique(['rt_id', 'house_code'], 'uq_houses_rt_code');
            $table->index(['rt_id', 'occupancy_status'], 'idx_houses_rt_status');
            $table->foreign('rt_id', 'fk_houses_rt')->references('id')->on('rts')->restrictOnDelete();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('houses');
    }
};
