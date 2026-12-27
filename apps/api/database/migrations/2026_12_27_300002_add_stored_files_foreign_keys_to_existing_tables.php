<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Phase 1A.3b — memasang tiga foreign key yang ditunda sejak Phase 1A.1/1A.2.2
 * menuju `stored_files` (MIGRATION_STRATEGY §7 & §10; baseline
 * schema_mysql_v1.5.sql:318, :333, :319):
 *
 *  - rws.logo_file_id            → stored_files.id (fk_rws_logo_file, SET NULL)
 *  - resident_documents.file_id  → stored_files.id (fk_resident_documents_file, RESTRICT)
 *  - officer_terms.photo_file_id → stored_files.id (fk_officer_terms_photo, SET NULL)
 *
 * Tipe data dan nullability kolom TIDAK diubah (ketiganya sudah sesuai baseline).
 *
 * Fail-closed: sebelum constraint dipasang, migrasi memeriksa referensi yatim
 * (nilai FK non-NULL tanpa baris pasangan di `stored_files`). Bila ada, migrasi
 * berhenti dengan pesan berisi tabel, kolom, dan jumlah record — tanpa
 * memperbaiki data secara otomatis (tidak ada UPDATE/DELETE/cleanup, tidak ada
 * perubahan nullability).
 *
 * Soft-deleted `stored_files` (deleted_at terisi) tetap dihitung sebagai target
 * FK yang valid karena baris fisiknya masih ada.
 */
return new class extends Migration
{
    /**
     * Tiga hubungan FK Phase 1A.3b.
     *
     * @var list<array{table: string, column: string, constraint: string, delete: string}>
     */
    private const RELATIONS = [
        ['table' => 'rws', 'column' => 'logo_file_id', 'constraint' => 'fk_rws_logo_file', 'delete' => 'SET NULL'],
        ['table' => 'resident_documents', 'column' => 'file_id', 'constraint' => 'fk_resident_documents_file', 'delete' => 'RESTRICT'],
        ['table' => 'officer_terms', 'column' => 'photo_file_id', 'constraint' => 'fk_officer_terms_photo', 'delete' => 'SET NULL'],
    ];

    /**
     * Run the migrations.
     */
    public function up(): void
    {
        if (! Schema::hasTable('stored_files')) {
            throw new RuntimeException('Migrasi FK Phase 1A.3b gagal: tabel `stored_files` belum tersedia (Phase 1A.3a).');
        }

        // Preflight fail-closed: hitung referensi yatim sebelum DDL apa pun.
        $violations = [];

        foreach (self::RELATIONS as $relation) {
            $orphans = $this->orphanCount($relation['table'], $relation['column']);

            if ($orphans > 0) {
                $violations[] = "{$relation['table']}.{$relation['column']}: {$orphans} record";
            }
        }

        if ($violations !== []) {
            throw new RuntimeException(
                'Migrasi FK Phase 1A.3b GAGAL (fail-closed) — referensi yatim ke stored_files: '.implode('; ', $violations).
                '. Perbaiki data secara manual lalu jalankan ulang migrasi; migrasi tidak mengubah data secara otomatis.'
            );
        }

        Schema::table('rws', function (Blueprint $table) {
            $table->foreign('logo_file_id', 'fk_rws_logo_file')
                ->references('id')->on('stored_files')->nullOnDelete();
        });

        Schema::table('resident_documents', function (Blueprint $table) {
            $table->foreign('file_id', 'fk_resident_documents_file')
                ->references('id')->on('stored_files')->restrictOnDelete();
        });

        Schema::table('officer_terms', function (Blueprint $table) {
            $table->foreign('photo_file_id', 'fk_officer_terms_photo')
                ->references('id')->on('stored_files')->nullOnDelete();
        });
    }

    /**
     * Reverse the migrations.
     *
     * MySQL 8 membuat index pendukung pada kolom FK bila belum ada, lalu
     * foreign key dilepas tanpa ikut menghapus index tersebut. Nama index
     * TIDAK diasumsikan sama dengan nama constraint — nama aktual dibaca dari
     * information_schema lalu dilepas bersama FK.
     */
    public function down(): void
    {
        foreach (self::RELATIONS as $relation) {
            $tableName = $relation['table'];
            $columnName = $relation['column'];

            Schema::table($tableName, function (Blueprint $table) use ($relation): void {
                $table->dropForeign($relation['constraint']);
            });

            foreach ($this->supportingIndexNames($tableName, $columnName) as $indexName) {
                Schema::table($tableName, function (Blueprint $table) use ($indexName): void {
                    $table->dropIndex($indexName);
                });
            }
        }
    }

    /**
     * Jumlah baris yang menunjuk `stored_files.id` tanpa baris pasangan (yatim).
     * `deleted_at` pada stored_files TIDAK diecualikan: soft delete tetap
     * membiarkan baris fisik sebagai target FK yang valid.
     */
    private function orphanCount(string $tableName, string $columnName): int
    {
        return (int) DB::table($tableName.' AS orphan_check')
            ->leftJoin('stored_files AS stored_file', 'stored_file.id', '=', 'orphan_check.'.$columnName)
            ->whereNotNull('orphan_check.'.$columnName)
            ->whereNull('stored_file.id')
            ->count();
    }

    /**
     * @return list<string>
     */
    private function supportingIndexNames(string $tableName, string $columnName): array
    {
        $rows = DB::select(
            'SELECT DISTINCT index_name FROM information_schema.statistics WHERE table_schema = DATABASE() AND table_name = ? AND column_name = ? AND index_name <> ?',
            [$tableName, $columnName, 'PRIMARY']
        );

        // MySQL 8 mengembalikan nama kolom information_schema dalam huruf besar;
        // dinormalisasi agar akses properti konsisten.
        return array_map(
            static fn (object $row): string => (string) array_values(array_change_key_case((array) $row, CASE_LOWER))[0],
            $rows
        );
    }
};
