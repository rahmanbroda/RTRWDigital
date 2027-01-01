<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Phase 1D — tabel `data_import_batches` (WRG-04), sesuai schema_mysql_v1.5.sql.
 *
 * Tabel tidak memiliki `updated_at`; `created_at` memakai default
 * CURRENT_TIMESTAMP (diisi database) dan `completed_at` diisi saat batch
 * selesai diproses.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('data_import_batches', function (Blueprint $table) {
            $table->engine = 'InnoDB';
            $table->charset = 'utf8mb4';
            $table->collation = 'utf8mb4_unicode_ci';

            $table->id();
            $table->unsignedBigInteger('rw_id');
            $table->unsignedBigInteger('rt_id')->nullable();
            $table->string('import_type', 40);
            $table->string('source_filename', 255);
            $table->unsignedInteger('total_rows')->default(0);
            $table->unsignedInteger('valid_rows')->default(0);
            $table->unsignedInteger('invalid_rows')->default(0);
            $table->unsignedInteger('imported_rows')->default(0);
            $table->string('status', 20)->default('uploaded');
            $table->unsignedBigInteger('created_by');
            $table->timestamp('created_at')->nullable()->useCurrent();
            $table->dateTime('completed_at')->nullable();

            $table->index(['rw_id', 'rt_id', 'status', 'created_at'], 'idx_import_batches_scope');

            $table->foreign('rw_id', 'fk_import_batches_rw')->references('id')->on('rws')->restrictOnDelete();
            $table->foreign('rt_id', 'fk_import_batches_rt')->references('id')->on('rts')->restrictOnDelete();
            $table->foreign('created_by', 'fk_import_batches_creator')->references('id')->on('users')->restrictOnDelete();
        });

        if (DB::connection()->getDriverName() === 'mysql') {
            DB::statement("ALTER TABLE `data_import_batches` ADD CONSTRAINT `chk_import_batch_status` CHECK (`status` IN ('uploaded','validating','ready','imported','failed','cancelled'))");
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('data_import_batches');
    }
};
