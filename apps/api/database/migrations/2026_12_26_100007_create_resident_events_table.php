<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Phase 1A.1 — tabel `resident_events` (kelahiran/kematian/pindah), sesuai schema_mysql_v1.5.sql.
 *
 * Foreign key yang DITUNDA: `fk_resident_events_recorder` (recorded_by → users.id)
 * → ditambahkan pada Phase 1A.2 setelah tabel `users` skema v1.5 dibuat.
 */
return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::create('resident_events', function (Blueprint $table) {
            $table->engine = 'InnoDB';
            $table->charset = 'utf8mb4';
            $table->collation = 'utf8mb4_unicode_ci';

            $table->id();
            $table->unsignedBigInteger('resident_id');
            $table->string('event_type', 20);
            $table->date('event_date');
            $table->text('origin_address')->nullable();
            $table->text('destination_address')->nullable();
            $table->unsignedBigInteger('destination_rt_id')->nullable();
            $table->text('notes')->nullable();
            // FK fk_resident_events_recorder ditunda ke Phase 1A.2 (users v1.5).
            $table->unsignedBigInteger('recorded_by');
            // Tanpa updated_at di SQL v1.5 → created_at memakai default CURRENT_TIMESTAMP.
            $table->timestamp('created_at')->useCurrent();

            $table->index(['resident_id', 'event_date'], 'idx_resident_events_resident_date');
            $table->index(['event_type', 'event_date'], 'idx_resident_events_type_date');

            $table->foreign('resident_id', 'fk_resident_events_resident')->references('id')->on('residents')->restrictOnDelete();
            $table->foreign('destination_rt_id', 'fk_resident_events_destination_rt')->references('id')->on('rts')->restrictOnDelete();
        });

        // CHECK constraint ditegakkan MySQL 8.0.16+ (MIGRATION_STRATEGY §2).
        if (DB::connection()->getDriverName() === 'mysql') {
            DB::statement("ALTER TABLE `resident_events` ADD CONSTRAINT `chk_resident_events_type` CHECK (`event_type` IN ('birth','death','move_in','move_out'))");
        }
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('resident_events');
    }
};
