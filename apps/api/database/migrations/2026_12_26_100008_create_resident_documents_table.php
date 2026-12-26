<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Phase 1A.1 — tabel `resident_documents` (dokumen penduduk/peristiwa), sesuai schema_mysql_v1.5.sql.
 *
 * Kolom `resident_event_id` di SQL v1.5 ditambahkan via ALTER TABLE; di sini
 * kolom langsung dibuat berurutan setelah `resident_id` (posisi kolom final sama)
 * dan FK-nya langsung dibentuk karena `resident_events` sudah tersedia.
 *
 * Foreign key yang DITUNDA:
 *  - `fk_resident_documents_file` (file_id → stored_files.id) → Phase 1A.3.
 *  - `fk_resident_documents_uploader` (uploaded_by → users.id) → Phase 1A.2.
 */
return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::create('resident_documents', function (Blueprint $table) {
            $table->engine = 'InnoDB';
            $table->charset = 'utf8mb4';
            $table->collation = 'utf8mb4_unicode_ci';

            $table->id();
            $table->unsignedBigInteger('resident_id');
            $table->unsignedBigInteger('resident_event_id')->nullable();
            $table->string('document_type', 50);
            // FK fk_resident_documents_file ditunda ke Phase 1A.3 (stored_files).
            $table->unsignedBigInteger('file_id');
            $table->date('document_date')->nullable();
            $table->text('notes')->nullable();
            // FK fk_resident_documents_uploader ditunda ke Phase 1A.2 (users v1.5).
            $table->unsignedBigInteger('uploaded_by')->nullable();
            // Tanpa updated_at di SQL v1.5 → created_at memakai default CURRENT_TIMESTAMP.
            $table->timestamp('created_at')->useCurrent();

            $table->index(['resident_id', 'document_type'], 'idx_resident_documents_resident');
            $table->index('resident_event_id', 'idx_resident_documents_event');

            $table->foreign('resident_id', 'fk_resident_documents_resident')->references('id')->on('residents')->restrictOnDelete();
            $table->foreign('resident_event_id', 'fk_resident_documents_event')->references('id')->on('resident_events')->restrictOnDelete();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('resident_documents');
    }
};
