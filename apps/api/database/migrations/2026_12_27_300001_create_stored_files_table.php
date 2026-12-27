<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Phase 1A.3a — tabel `stored_files` (metadata file tersimpan),
 * sesuai schema_mysql_v1.5.sql.
 *
 * Keputusan pemilik produk Phase 1A.3a: kolom waktu mengikuti baseline secara
 * persis — `uploaded_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP, dan
 * `deleted_at` DATETIME NULL (soft delete). Tabel TIDAK memiliki
 * `created_at`/`updated_at`. Ini pengecualian terdokumentasi terhadap konvensi
 * umum MIGRATION_STRATEGY §4; teks baseline v1.5 tidak diubah.
 *
 * FK internal baseline yang dipasang pada fase ini:
 *  - `fk_stored_files_uploader` (uploaded_by → users.id, ON DELETE SET NULL).
 *
 * FK menuju `stored_files` dari tabel lama SENGAJA DITUNDA ke subfase
 * berikutnya (Phase 1A.3b): `fk_rws_logo_file`, `fk_resident_documents_file`,
 * `fk_officer_terms_photo`.
 */
return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::create('stored_files', function (Blueprint $table) {
            $table->engine = 'InnoDB';
            $table->charset = 'utf8mb4';
            $table->collation = 'utf8mb4_unicode_ci';

            $table->id();
            $table->string('disk', 40)->default('private');
            $table->string('storage_path', 500);
            $table->string('original_filename', 255);
            $table->string('generated_filename', 255);
            $table->string('mime_type', 120);
            $table->string('extension', 20)->nullable();
            $table->unsignedBigInteger('size_bytes');
            $table->binary('sha256_hash', 32, true)->nullable();
            $table->string('classification', 30)->default('internal');
            $table->unsignedBigInteger('uploaded_by')->nullable();
            // Baseline v1.5: DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP (diisi database).
            $table->dateTime('uploaded_at')->useCurrent();
            // Soft delete (SoftDeletes pada model StoredFile) — nullable, tanpa default.
            $table->dateTime('deleted_at')->nullable();

            $table->unique(['disk', 'storage_path'], 'uq_stored_files_path');
            $table->index(['classification', 'uploaded_at'], 'idx_stored_files_classification');
            $table->index('uploaded_by', 'idx_stored_files_uploader');

            $table->foreign('uploaded_by', 'fk_stored_files_uploader')->references('id')->on('users')->nullOnDelete();
        });

        // CHECK constraint ditegakkan MySQL 8.0.16+ (MIGRATION_STRATEGY §2).
        if (DB::connection()->getDriverName() === 'mysql') {
            DB::statement("ALTER TABLE `stored_files` ADD CONSTRAINT `chk_stored_files_classification` CHECK (`classification` IN ('public','internal','personal','sensitive'))");
        }
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('stored_files');
    }
};
