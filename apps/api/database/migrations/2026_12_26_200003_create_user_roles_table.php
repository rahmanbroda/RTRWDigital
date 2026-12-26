<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Phase 1A.2.1 — tabel `user_roles` (penugasan role + scope RW/RT), sesuai schema_mysql_v1.5.sql.
 *
 * Catatan keterbatasan MySQL (didokumentasikan, TIDAK mengubah baseline schema):
 * unique index `uq_user_role_scope (user_id, role_id, rw_id, rt_id, assignment_status)`
 * memuat kolom nullable. MySQL menganggap NULL berbeda pada unique index, sehingga
 * penugasan dengan scope NULL (role RW/global) tidak otomatis ter-deduplikasi oleh
 * index ini — aturan duplikasi scope WAJIB ditegakkan di Service Layer (Phase 1C).
 */
return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::create('user_roles', function (Blueprint $table) {
            $table->engine = 'InnoDB';
            $table->charset = 'utf8mb4';
            $table->collation = 'utf8mb4_unicode_ci';

            $table->id();
            $table->unsignedBigInteger('user_id');
            $table->unsignedBigInteger('role_id');
            $table->unsignedBigInteger('rw_id')->nullable();
            $table->unsignedBigInteger('rt_id')->nullable();
            $table->date('valid_from')->nullable();
            $table->date('valid_until')->nullable();
            $table->string('assignment_status', 20)->default('active');
            $table->unsignedBigInteger('assigned_by')->nullable();
            $table->timestamps();

            $table->unique(['user_id', 'role_id', 'rw_id', 'rt_id', 'assignment_status'], 'uq_user_role_scope');
            $table->index(['user_id', 'assignment_status'], 'idx_user_roles_user_status');
            $table->index(['rt_id', 'assignment_status'], 'idx_user_roles_rt');
            $table->index(['rw_id', 'assignment_status'], 'idx_user_roles_rw');

            $table->foreign('user_id', 'fk_user_roles_user')->references('id')->on('users')->restrictOnDelete();
            $table->foreign('role_id', 'fk_user_roles_role')->references('id')->on('roles')->restrictOnDelete();
            $table->foreign('rw_id', 'fk_user_roles_rw')->references('id')->on('rws')->restrictOnDelete();
            $table->foreign('rt_id', 'fk_user_roles_rt')->references('id')->on('rts')->restrictOnDelete();
            $table->foreign('assigned_by', 'fk_user_roles_assigned_by')->references('id')->on('users')->nullOnDelete();
        });

        // CHECK constraint ditegakkan MySQL 8.0.16+ (MIGRATION_STRATEGY §2).
        if (DB::connection()->getDriverName() === 'mysql') {
            DB::statement('ALTER TABLE `user_roles` ADD CONSTRAINT `chk_user_roles_dates` CHECK (`valid_until` IS NULL OR `valid_from` IS NULL OR `valid_until` >= `valid_from`)');
            DB::statement("ALTER TABLE `user_roles` ADD CONSTRAINT `chk_user_roles_status` CHECK (`assignment_status` IN ('active','ended','revoked'))");
        }
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('user_roles');
    }
};
