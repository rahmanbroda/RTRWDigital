<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Phase 1A.1 — tabel `rws` (profil RW), sesuai schema_mysql_v1.5.sql.
 *
 * Foreign key yang DITUNDA: `fk_rws_logo_file` (logo_file_id → stored_files.id)
 * → ditambahkan pada Phase 1A.3 setelah tabel `stored_files` tersedia.
 */
return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::create('rws', function (Blueprint $table) {
            $table->engine = 'InnoDB';
            $table->charset = 'utf8mb4';
            $table->collation = 'utf8mb4_unicode_ci';

            $table->id();
            $table->string('code', 20);
            $table->string('name', 100);
            $table->string('village_name', 120)->nullable();
            $table->string('subdistrict_name', 120)->nullable();
            $table->string('regency_name', 120)->nullable();
            $table->string('province_name', 120)->nullable();
            $table->text('address')->nullable();
            $table->string('phone', 30)->nullable();
            $table->string('email', 190)->nullable();
            // FK fk_rws_logo_file ditunda ke Phase 1A.3 (stored_files).
            $table->unsignedBigInteger('logo_file_id')->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestamps();

            $table->unique('code', 'uq_rws_code');
            $table->index('is_active', 'idx_rws_active');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('rws');
    }
};
