<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Phase 1A.3c — tabel `settings` (konfigurasi aplikasi), sesuai
 * schema_mysql_v1.5.sql.
 *
 * Keputusan timestamp (MIGRATION_STRATEGY §4): baseline SQL v1.5 menulis
 * `created_at`/`updated_at` DEFAULT CURRENT_TIMESTAMP (dan ON UPDATE untuk
 * `updated_at`), tetapi kebijakan migration Laravel yang disepakati adalah
 * timestamps standar Laravel — nullable, tanpa default database, dikelola
 * Eloquent. Migration ini SENGAJA memakai `$table->timestamps()` agar tidak
 * mencampur mekanisme Eloquent dengan default DB; baseline SQL tidak diubah.
 *
 * Aturan F-04 (MIGRATION_STRATEGY §2.1): tabel ini tidak boleh menyimpan
 * password, token, API key, atau kunci enkripsi; `is_secret` hanya metadata.
 */
return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::create('settings', function (Blueprint $table) {
            $table->engine = 'InnoDB';
            $table->charset = 'utf8mb4';
            $table->collation = 'utf8mb4_unicode_ci';

            $table->id();
            $table->string('setting_key', 120);
            $table->text('setting_value')->nullable();
            $table->string('value_type', 20)->default('string');
            $table->boolean('is_secret')->default(false);
            $table->unsignedBigInteger('updated_by')->nullable();
            $table->timestamps();

            $table->unique('setting_key', 'uq_settings_key');

            $table->foreign('updated_by', 'fk_settings_updated_by')->references('id')->on('users')->nullOnDelete();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('settings');
    }
};
