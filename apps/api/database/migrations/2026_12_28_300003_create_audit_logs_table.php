<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Phase 1A.3d — tabel `audit_logs` (jejak audit aktivitas), sesuai
 * schema_mysql_v1.5.sql.
 *
 * Keputusan timestamp (MIGRATION_STRATEGY §4): tabel baseline tidak memiliki
 * `updated_at`, sehingga `created_at` memakai `timestamp('created_at')->useCurrent()`
 * → TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP (diisi database), tanpa
 * ON UPDATE CURRENT_TIMESTAMP. Pola ini konsisten dengan `resident_events` /
 * `resident_documents` (Phase 1A.1).
 *
 * Catatan desain (DATABASE_DESIGN §10.3): migration ini HANYA fondasi
 * penyimpanan audit log. Sanitasi before/after (menghindari password, token,
 * data NIK/KK plaintext, ciphertext rahasia, dan isi berkas sensitif) adalah
 * tanggung jawab Audit Writer/Service pada fase berikutnya. Tidak ada seeder
 * atau data awal di sini.
 *
 * Tiga FK internal baseline (kolom nullable, ON DELETE SET NULL):
 *  - `fk_audit_rw`   (rw_id   → rws.id)
 *  - `fk_audit_rt`   (rt_id   → rts.id)
 *  - `fk_audit_user` (user_id → users.id)
 *
 * `entity_type` + `entity_id` adalah pasangan identitas entitas fleksibel
 * (BUKAN relasi polymorphic Laravel dengan format morph standar) dan SENGAJA
 * tidak diberi foreign key ke tabel bisnis mana pun.
 */
return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::create('audit_logs', function (Blueprint $table) {
            $table->engine = 'InnoDB';
            $table->charset = 'utf8mb4';
            $table->collation = 'utf8mb4_unicode_ci';

            $table->id();
            $table->unsignedBigInteger('rw_id')->nullable();
            $table->unsignedBigInteger('rt_id')->nullable();
            $table->unsignedBigInteger('user_id')->nullable();
            $table->string('action', 80);
            $table->string('entity_type', 100);
            $table->unsignedBigInteger('entity_id')->nullable();
            $table->json('before_data')->nullable();
            $table->json('after_data')->nullable();
            // ip_address: VARBINARY(16) NULL — binary variable-length (fixed = false).
            $table->binary('ip_address', 16, false)->nullable();
            $table->string('user_agent', 500)->nullable();
            $table->string('request_id', 100)->nullable();
            // Tanpa updated_at di baseline → created_at DEFAULT CURRENT_TIMESTAMP (isi database).
            $table->timestamp('created_at')->useCurrent();

            // Tiga index eksplisit baseline (nama & urutan kolom persis).
            $table->index(['user_id', 'created_at'], 'idx_audit_user_time');
            $table->index(['entity_type', 'entity_id', 'created_at'], 'idx_audit_entity');
            $table->index(['rw_id', 'rt_id', 'created_at'], 'idx_audit_scope_time');

            // Tiga FK baseline (nullable, ON DELETE SET NULL). Index pendukung FK
            // dibiarkan pada MySQL (tidak dibuat manual agar tidak duplikat).
            $table->foreign('rw_id', 'fk_audit_rw')->references('id')->on('rws')->nullOnDelete();
            $table->foreign('rt_id', 'fk_audit_rt')->references('id')->on('rts')->nullOnDelete();
            $table->foreign('user_id', 'fk_audit_user')->references('id')->on('users')->nullOnDelete();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('audit_logs');
    }
};
