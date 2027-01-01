<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Phase 1D — tabel `data_import_rows` (WRG-04), sesuai schema_mysql_v1.5.sql.
 *
 * `row_payload` tidak pernah menyimpan plaintext NIK/KK/nomor HP; field
 * sensitif disimpan sebagai ciphertext IdentityCipher (tanpa plaintext/log).
 * Tabel tidak memiliki kolom timestamp.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('data_import_rows', function (Blueprint $table) {
            $table->engine = 'InnoDB';
            $table->charset = 'utf8mb4';
            $table->collation = 'utf8mb4_unicode_ci';

            $table->id();
            $table->unsignedBigInteger('batch_id');
            $table->unsignedInteger('row_number');
            $table->json('row_payload');
            $table->string('validation_status', 20)->default('pending');
            $table->json('validation_errors')->nullable();
            $table->string('imported_entity_type', 50)->nullable();
            $table->unsignedBigInteger('imported_entity_id')->nullable();
            $table->dateTime('imported_at')->nullable();

            $table->unique(['batch_id', 'row_number'], 'uq_import_batch_row');
            $table->index(['batch_id', 'validation_status'], 'idx_import_rows_status');

            $table->foreign('batch_id', 'fk_import_rows_batch')->references('id')->on('data_import_batches')->restrictOnDelete();
        });

        if (DB::connection()->getDriverName() === 'mysql') {
            DB::statement("ALTER TABLE `data_import_rows` ADD CONSTRAINT `chk_import_row_status` CHECK (`validation_status` IN ('pending','valid','invalid','imported','skipped'))");
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('data_import_rows');
    }
};
