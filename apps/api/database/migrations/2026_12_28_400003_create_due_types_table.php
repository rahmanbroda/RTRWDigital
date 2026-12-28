<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Phase 1A.4b — tabel `due_types` (master konfigurasi jenis iuran
 * recurring/incidental), sesuai schema_mysql_v1.5.sql. Dibuat SEBELUM tiga
 * tabel target (due_type_rt_targets, due_type_household_targets,
 * due_type_cash_accounts) yang memiliki FK ke due_types.id.
 *
 * Kebijakan timestamp (MIGRATION_STRATEGY §4): `created_at`/`updated_at`
 * memakai `$table->timestamps()` → TIMESTAMP NULL tanpa default database
 * (Eloquent yang mengelola nilai). Ini perbedaan yang disengaja terhadap DDL
 * baseline v1.5 (DEFAULT CURRENT_TIMESTAMP / ON UPDATE CURRENT_TIMESTAMP) —
 * kebijakan migration yang sudah ditetapkan, bukan perubahan SQL sumber.
 *
 * Lima CHECK constraint baseline (MySQL 8.0.16+, MIGRATION_STRATEGY §2):
 *  - `chk_due_types_billing`: billing_type ∈ {recurring, incidental};
 *  - `chk_due_types_frequency`: frequency ∈ {monthly, once};
 *  - `chk_due_types_target`: target_mode ∈ {all_active, selected_rts, selected_households};
 *  - `chk_due_types_due_day`: due_day IS NULL atau BETWEEN 1 AND 31;
 *  - `chk_due_types_advance`: max_advance_months <= 3.
 *
 * Dua FK baseline: fk_due_types_rw (RESTRICT), fk_due_types_creator
 * (SET NULL). Index pendukung FK dibiarkan pada MySQL (tidak dibuat manual
 * agar tidak duplikat).
 *
 * Catatan amount: BIGINT UNSIGNED sesuai baseline (bukan FLOAT/DOUBLE/
 * DECIMAL); tidak ada aturan amount > 0 di baseline sehingga tidak ditambahkan.
 *
 * Catatan scope fase: aturan lintas tabel (target RT/KK harus dalam RW yang
 * sama, kesesuaian target_mode dengan isi tabel target, kesesuaian
 * billing_type dengan frequency, kesesuaian starts_on dan ends_on,
 * kesesuaian target dengan status aktif warga, kewenangan pengguna
 * berdasarkan scope RT/RW) BUKAN tanggung jawab constraint database di
 * subfase ini — akan ditangani Service/Policy pada fase bisnis berikutnya.
 */
return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::create('due_types', function (Blueprint $table) {
            $table->engine = 'InnoDB';
            $table->charset = 'utf8mb4';
            $table->collation = 'utf8mb4_unicode_ci';

            $table->id();
            $table->unsignedBigInteger('rw_id');
            $table->string('code', 30);
            $table->string('name', 120);
            $table->text('description')->nullable();
            $table->string('billing_type', 15)->default('recurring');
            $table->string('frequency', 20)->default('monthly');
            // Baseline: BIGINT UNSIGNED (jangan FLOAT/DOUBLE/DECIMAL).
            $table->unsignedBigInteger('amount');
            $table->unsignedTinyInteger('due_day')->nullable();
            $table->date('starts_on');
            $table->date('ends_on')->nullable();
            $table->string('target_mode', 20)->default('all_active');
            $table->unsignedTinyInteger('max_advance_months')->default(3);
            $table->boolean('is_active')->default(true);
            $table->unsignedBigInteger('created_by')->nullable();
            // Kebijakan timestamp §4: TIMESTAMP nullable tanpa default database.
            $table->timestamps();

            // Index eksplisit baseline (nama & urutan kolom persis).
            $table->unique(['rw_id', 'code'], 'uq_due_types_rw_code');
            $table->index(['rw_id', 'is_active', 'billing_type'], 'idx_due_types_active');

            // FK baseline (index pendukung dibiarkan pada MySQL).
            $table->foreign('rw_id', 'fk_due_types_rw')->references('id')->on('rws')->restrictOnDelete();
            $table->foreign('created_by', 'fk_due_types_creator')->references('id')->on('users')->nullOnDelete();
        });

        // CHECK constraint ditegakkan MySQL 8.0.16+ (MIGRATION_STRATEGY §2),
        // mengikuti pola migration cash_accounts (guard driver MySQL).
        if (DB::connection()->getDriverName() === 'mysql') {
            DB::statement("ALTER TABLE `due_types` ADD CONSTRAINT `chk_due_types_billing` CHECK (`billing_type` IN ('recurring','incidental'))");
            DB::statement("ALTER TABLE `due_types` ADD CONSTRAINT `chk_due_types_frequency` CHECK (`frequency` IN ('monthly','once'))");
            DB::statement("ALTER TABLE `due_types` ADD CONSTRAINT `chk_due_types_target` CHECK (`target_mode` IN ('all_active','selected_rts','selected_households'))");
            DB::statement('ALTER TABLE `due_types` ADD CONSTRAINT `chk_due_types_due_day` CHECK (`due_day` IS NULL OR (`due_day` BETWEEN 1 AND 31))');
            DB::statement('ALTER TABLE `due_types` ADD CONSTRAINT `chk_due_types_advance` CHECK (`max_advance_months` <= 3)');
        }
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('due_types');
    }
};
