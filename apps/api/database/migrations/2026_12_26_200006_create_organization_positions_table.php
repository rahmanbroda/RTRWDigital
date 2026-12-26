<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Phase 1A.2.2 — tabel `organization_positions` (jabatan organisasi RW/RT),
 * sesuai schema_mysql_v1.5.sql.
 *
 * `chk_positions_scope` menegakkan bentuk scope: scope `rw` wajib `rt_id IS NULL`,
 * scope `rt` wajib `rt_id IS NOT NULL` (kombinasi lain ditolak).
 */
return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::create('organization_positions', function (Blueprint $table) {
            $table->engine = 'InnoDB';
            $table->charset = 'utf8mb4';
            $table->collation = 'utf8mb4_unicode_ci';

            $table->id();
            $table->unsignedBigInteger('rw_id');
            $table->unsignedBigInteger('rt_id')->nullable();
            $table->string('position_name', 120);
            $table->string('scope_type', 10);
            $table->smallInteger('sort_order')->default(0);
            $table->boolean('is_public')->default(true);
            $table->timestamps();

            $table->index(['rw_id', 'scope_type', 'rt_id', 'sort_order'], 'idx_positions_scope');

            $table->foreign('rw_id', 'fk_positions_rw')->references('id')->on('rws')->restrictOnDelete();
            $table->foreign('rt_id', 'fk_positions_rt')->references('id')->on('rts')->restrictOnDelete();
        });

        // CHECK constraint ditegakkan MySQL 8.0.16+ (MIGRATION_STRATEGY §2).
        if (DB::connection()->getDriverName() === 'mysql') {
            DB::statement("ALTER TABLE `organization_positions` ADD CONSTRAINT `chk_positions_scope` CHECK ((`scope_type` = 'rw' AND `rt_id` IS NULL) OR (`scope_type` = 'rt' AND `rt_id` IS NOT NULL))");
        }
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('organization_positions');
    }
};
