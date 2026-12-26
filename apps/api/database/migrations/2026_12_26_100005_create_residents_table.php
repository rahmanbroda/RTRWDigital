<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Phase 1A.1 — tabel `residents` (warga), sesuai schema_mysql_v1.5.sql.
 *
 * `household_id` nullable agar data impor/pembersihan dapat dikarantina (DCC).
 */
return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::create('residents', function (Blueprint $table) {
            $table->engine = 'InnoDB';
            $table->charset = 'utf8mb4';
            $table->collation = 'utf8mb4_unicode_ci';

            $table->id();
            $table->unsignedBigInteger('rw_id');
            $table->unsignedBigInteger('household_id')->nullable()
                ->comment('Nullable during import/cleanup so DCC can identify unlinked residents');
            // Kolom identitas sensitif: ciphertext + HMAC blind index (algoritma di Phase 1B).
            $table->text('nik_ciphertext')->nullable();
            $table->binary('nik_hmac', 32, true)->nullable();
            $table->string('full_name', 160);
            $table->char('gender', 1)->nullable();
            $table->string('birth_place', 100)->nullable();
            $table->date('birth_date')->nullable();
            $table->string('marital_status', 30)->nullable();
            $table->string('occupation', 120)->nullable();
            $table->string('relationship_to_head', 40)->nullable();
            $table->text('phone_ciphertext')->nullable();
            $table->binary('phone_hmac', 32, true)->nullable();
            $table->string('resident_status', 30)->default('active');
            $table->boolean('is_household_head')->default(false);
            $table->text('notes')->nullable();
            $table->timestamps();
            $table->softDeletes();

            $table->unique(['rw_id', 'nik_hmac'], 'uq_residents_rw_nik_hmac');
            $table->index('household_id', 'idx_residents_household');
            $table->index('full_name', 'idx_residents_name');
            $table->index('resident_status', 'idx_residents_status');
            $table->index('birth_date', 'idx_residents_birth_date');

            $table->foreign('rw_id', 'fk_residents_rw')->references('id')->on('rws')->restrictOnDelete();
            $table->foreign('household_id', 'fk_residents_household')->references('id')->on('households')->restrictOnDelete();
        });

        // CHECK constraint ditegakkan MySQL 8.0.16+ (MIGRATION_STRATEGY §2).
        if (DB::connection()->getDriverName() === 'mysql') {
            DB::statement("ALTER TABLE `residents` ADD CONSTRAINT `chk_residents_gender` CHECK (`gender` IS NULL OR `gender` IN ('L','P'))");
            DB::statement("ALTER TABLE `residents` ADD CONSTRAINT `chk_residents_status` CHECK (`resident_status` IN ('active','temporary','contract','moved_out','deceased','inactive'))");
        }
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('residents');
    }
};
