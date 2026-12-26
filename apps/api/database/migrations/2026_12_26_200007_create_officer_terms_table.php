<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Phase 1A.2.2 — tabel `officer_terms` (masa jabatan pengurus RW/RT),
 * sesuai schema_mysql_v1.5.sql.
 *
 * Foreign key yang SENGAJA DITUNDA: `fk_officer_terms_photo`
 * (photo_file_id → stored_files.id, ON DELETE SET NULL) → ditambahkan pada
 * Phase 1A.3 setelah tabel `stored_files` dibuat. Kolom `photo_file_id` sudah
 * dibuat nullable (tanpa FK) sesuai pola MIGRATION_STRATEGY §2.
 *
 * CHECK `chk_officer_terms_dates` tetap dipasang pada fase ini (sesuai DDL v1.5
 * yang menempatkannya di dalam CREATE TABLE, bukan pada ALTER TABLE terpisah).
 */
return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::create('officer_terms', function (Blueprint $table) {
            $table->engine = 'InnoDB';
            $table->charset = 'utf8mb4';
            $table->collation = 'utf8mb4_unicode_ci';

            $table->id();
            $table->unsignedBigInteger('position_id');
            $table->unsignedBigInteger('user_id')->nullable();
            $table->string('display_name', 160);
            $table->date('term_start');
            $table->date('term_end')->nullable();
            $table->string('public_phone', 30)->nullable();
            // FK fk_officer_terms_photo ditunda ke Phase 1A.3 (stored_files belum ada).
            $table->unsignedBigInteger('photo_file_id')->nullable();
            $table->text('notes')->nullable();
            $table->timestamps();

            $table->index(['position_id', 'term_start', 'term_end'], 'idx_officer_terms_position');
            $table->index('user_id', 'idx_officer_terms_user');

            $table->foreign('position_id', 'fk_officer_terms_position')->references('id')->on('organization_positions')->restrictOnDelete();
            $table->foreign('user_id', 'fk_officer_terms_user')->references('id')->on('users')->nullOnDelete();
        });

        // CHECK constraint ditegakkan MySQL 8.0.16+ (MIGRATION_STRATEGY §2).
        if (DB::connection()->getDriverName() === 'mysql') {
            DB::statement('ALTER TABLE `officer_terms` ADD CONSTRAINT `chk_officer_terms_dates` CHECK (`term_end` IS NULL OR `term_end` >= `term_start`)');
        }
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('officer_terms');
    }
};
