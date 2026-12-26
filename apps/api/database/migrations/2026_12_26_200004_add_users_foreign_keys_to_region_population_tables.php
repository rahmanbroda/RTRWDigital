<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Phase 1A.2.1 — menyelesaikan dua foreign key yang DITUNDA dari Phase 1A.1
 * setelah tabel `users` v1.5 tersedia (MIGRATION_STRATEGY §7):
 *
 *  - resident_events.recorded_by        → users.id (fk_resident_events_recorder, RESTRICT)
 *  - resident_documents.uploaded_by     → users.id (fk_resident_documents_uploader, SET NULL)
 *
 * FK menuju `stored_files` (rws.logo_file_id, resident_documents.file_id) TETAP ditunda
 * hingga Phase 1A.3.
 */
return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::table('resident_events', function (Blueprint $table) {
            $table->foreign('recorded_by', 'fk_resident_events_recorder')
                ->references('id')->on('users')->restrictOnDelete();
        });

        Schema::table('resident_documents', function (Blueprint $table) {
            $table->foreign('uploaded_by', 'fk_resident_documents_uploader')
                ->references('id')->on('users')->nullOnDelete();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('resident_events', function (Blueprint $table) {
            $table->dropForeign('fk_resident_events_recorder');
            // MySQL otomatis membuat index bernama sama dengan constraint FK; ikut dilepas
            // agar rollback kembali persis ke bentuk Phase 1A.1.
            $table->dropIndex('fk_resident_events_recorder');
        });

        Schema::table('resident_documents', function (Blueprint $table) {
            $table->dropForeign('fk_resident_documents_uploader');
            $table->dropIndex('fk_resident_documents_uploader');
        });
    }
};
