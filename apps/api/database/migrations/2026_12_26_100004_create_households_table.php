<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Phase 1A.1 — tabel `households` (KK), sesuai schema_mysql_v1.5.sql.
 *
 * Foreign key sirkular `fk_households_head_resident` (head_resident_id → residents.id)
 * SENGAJA belum dibuat di sini; ditambahkan pada migration 100006 setelah tabel
 * `residents` tersedia.
 */
return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::create('households', function (Blueprint $table) {
            $table->engine = 'InnoDB';
            $table->charset = 'utf8mb4';
            $table->collation = 'utf8mb4_unicode_ci';

            $table->id();
            $table->unsignedBigInteger('rw_id');
            $table->unsignedBigInteger('rt_id');
            $table->unsignedBigInteger('house_id')->nullable();
            // Kolom identitas sensitif: ciphertext + HMAC blind index (algoritma di Phase 1B).
            $table->text('kk_number_ciphertext')->nullable();
            $table->binary('kk_number_hmac', 32, true)->nullable();
            // FK fk_households_head_resident ditambahkan di migration 100006 (setelah residents).
            $table->unsignedBigInteger('head_resident_id')->nullable();
            $table->string('household_status', 30)->default('active');
            $table->text('address_override')->nullable();
            $table->date('moved_in_at')->nullable();
            $table->date('moved_out_at')->nullable();
            $table->text('notes')->nullable();
            $table->timestamps();
            $table->softDeletes();

            $table->unique(['rw_id', 'kk_number_hmac'], 'uq_households_rw_kk_hmac');
            $table->index(['rt_id', 'household_status'], 'idx_households_rt_status');
            $table->index('house_id', 'idx_households_house');
            $table->index('head_resident_id', 'idx_households_head');

            $table->foreign('rw_id', 'fk_households_rw')->references('id')->on('rws')->restrictOnDelete();
            $table->foreign('rt_id', 'fk_households_rt')->references('id')->on('rts')->restrictOnDelete();
            $table->foreign('house_id', 'fk_households_house')->references('id')->on('houses')->nullOnDelete();
        });

        // CHECK constraint ditegakkan MySQL 8.0.16+ (MIGRATION_STRATEGY §2).
        if (DB::connection()->getDriverName() === 'mysql') {
            DB::statement("ALTER TABLE `households` ADD CONSTRAINT `chk_households_status` CHECK (`household_status` IN ('active','inactive','moved_out','archived'))");
        }
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('households');
    }
};
