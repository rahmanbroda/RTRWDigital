<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Phase 1A.2.1 — tabel `roles` (master role aplikasi), sesuai schema_mysql_v1.5.sql.
 *
 * Seed 7 role MVP dilakukan lewat Database\Seeders\RoleSeeder (bukan di migration ini).
 * Role `petugas_keamanan` TIDAK di-seed (keputusan F-02, MIGRATION_STRATEGY §2.2).
 */
return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::create('roles', function (Blueprint $table) {
            $table->engine = 'InnoDB';
            $table->charset = 'utf8mb4';
            $table->collation = 'utf8mb4_unicode_ci';

            $table->id();
            $table->string('code', 50);
            $table->string('name', 100);
            $table->string('description', 255)->nullable();
            $table->boolean('is_system')->default(true);
            $table->timestamps();

            $table->unique('code', 'uq_roles_code');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('roles');
    }
};
