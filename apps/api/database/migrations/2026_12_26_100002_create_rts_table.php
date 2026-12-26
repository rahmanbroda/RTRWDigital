<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Phase 1A.1 — tabel `rts` (RT di bawah satu RW), sesuai schema_mysql_v1.5.sql.
 */
return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::create('rts', function (Blueprint $table) {
            $table->engine = 'InnoDB';
            $table->charset = 'utf8mb4';
            $table->collation = 'utf8mb4_unicode_ci';

            $table->id();
            $table->unsignedBigInteger('rw_id');
            $table->string('rt_number', 10);
            $table->string('name', 100)->nullable();
            $table->text('address_description')->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestamps();

            $table->unique(['rw_id', 'rt_number'], 'uq_rts_rw_number');
            $table->index(['rw_id', 'is_active'], 'idx_rts_rw_active');
            $table->foreign('rw_id', 'fk_rts_rw')->references('id')->on('rws')->restrictOnDelete();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('rts');
    }
};
