<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Phase 1A.2.2 — tabel `kk_claims` (klaim KK: pindah KK existing / KK baru),
 * sesuai schema_mysql_v1.5.sql.
 *
 * Catatan keterbatasan MySQL (didokumentasikan, TIDAK mengubah baseline schema):
 * `uq_kk_claims_active_household` (active_household_id) dan
 * `uq_kk_claims_active_hmac` (active_claim_hmac) adalah unique index pada kolom
 * nullable. MySQL menganggap NULL berbeda, sehingga baris dengan nilai NULL
 * (klaim yang sudah selesai/ditolak) boleh berulang — perilaku yang memang
 * diinginkan. Duplikasi klaim aktif (nilai NOT NULL) tetap ditolak index.
 *
 * Workflow klaim (approval, pengisian active_household_id/active_claim_hmac,
 * enkripsi identitas) BELUM diimplementasikan pada fase ini (Service Layer 1C).
 */
return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::create('kk_claims', function (Blueprint $table) {
            $table->engine = 'InnoDB';
            $table->charset = 'utf8mb4';
            $table->collation = 'utf8mb4_unicode_ci';

            $table->id();
            $table->unsignedBigInteger('user_id');
            $table->string('claim_type', 20)->default('existing');
            $table->unsignedBigInteger('requested_household_id')->nullable();
            $table->unsignedBigInteger('requested_house_id')->nullable();
            // Unique lock klaim KK existing; dikosongkan saat rejected/withdrawn.
            $table->unsignedBigInteger('active_household_id')->nullable();
            // Unique HMAC lock identitas KK pada klaim aktif (pindah KK / KK baru).
            $table->binary('active_claim_hmac', 32, true)->nullable();
            $table->unsignedBigInteger('requested_rt_id');
            // Identitas sensitif: ciphertext + HMAC blind index (algoritma di Phase 1B).
            $table->text('requested_kk_ciphertext')->nullable();
            $table->binary('requested_kk_hmac', 32, true)->nullable();
            $table->string('claimant_name', 160);
            $table->text('proposed_address')->nullable();
            $table->text('claimant_nik_ciphertext')->nullable();
            $table->binary('claimant_nik_hmac', 32, true)->nullable();
            $table->string('status', 30)->default('pending');
            $table->text('review_notes')->nullable();
            $table->unsignedBigInteger('reviewed_by')->nullable();
            $table->dateTime('reviewed_at')->nullable();
            $table->unsignedBigInteger('approved_household_id')->nullable();
            $table->timestamps();

            $table->unique('active_household_id', 'uq_kk_claims_active_household');
            $table->unique('active_claim_hmac', 'uq_kk_claims_active_hmac');
            $table->index(['user_id', 'status'], 'idx_kk_claims_user_status');
            $table->index(['requested_rt_id', 'status'], 'idx_kk_claims_rt_status');
            $table->index('requested_kk_hmac', 'idx_kk_claims_kk_hmac');

            $table->foreign('user_id', 'fk_kk_claims_user')->references('id')->on('users')->restrictOnDelete();
            $table->foreign('requested_household_id', 'fk_kk_claims_requested_household')->references('id')->on('households')->restrictOnDelete();
            $table->foreign('requested_house_id', 'fk_kk_claims_requested_house')->references('id')->on('houses')->nullOnDelete();
            $table->foreign('active_household_id', 'fk_kk_claims_active_household')->references('id')->on('households')->restrictOnDelete();
            $table->foreign('requested_rt_id', 'fk_kk_claims_requested_rt')->references('id')->on('rts')->restrictOnDelete();
            $table->foreign('approved_household_id', 'fk_kk_claims_approved_household')->references('id')->on('households')->restrictOnDelete();
            $table->foreign('reviewed_by', 'fk_kk_claims_reviewed_by')->references('id')->on('users')->nullOnDelete();
        });

        // CHECK constraint ditegakkan MySQL 8.0.16+ (MIGRATION_STRATEGY §2).
        if (DB::connection()->getDriverName() === 'mysql') {
            DB::statement("ALTER TABLE `kk_claims` ADD CONSTRAINT `chk_kk_claim_type` CHECK (`claim_type` IN ('existing','new_household'))");
            DB::statement("ALTER TABLE `kk_claims` ADD CONSTRAINT `chk_kk_claim_status` CHECK (`status` IN ('pending','needs_revision','approved','rejected','withdrawn'))");
        }
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('kk_claims');
    }
};
