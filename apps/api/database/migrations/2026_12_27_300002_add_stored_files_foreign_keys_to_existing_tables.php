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
 * Fail-closed kepemilikan nama index: sebelum DDL apa pun, migrasi memeriksa
 * apakah nama index yang dicadangkan (`idx_<tabel>_<kolom>`) sudah dipakai
 * index yang sudah ada sebelum migrasi. Bila konflik, migrasi berhenti dengan
 * exception berisi tabel + nama index yang konflik — index lama tidak dihapus
 * maupun diubah karena bukan dibuat oleh migrasi ini.
 *
 * Soft-deleted `stored_files` (deleted_at terisi) tetap dihitung sebagai target
 * FK yang valid karena baris fisiknya masih ada.
 *
 * Kepemilikan index pendukung deterministik: `up()` memakai index yang sudah
 * ada bila kolom FK menjadi kolom pertamanya (seq_in_index = 1), jika tidak
 * membuat index dengan nama eksplisit milik migrasi ini (`idx_<tabel>_<kolom>`)
 * — sehingga tidak ada index duplikat. `down()` hanya melepas index atas nama
 * eksplisit milik migrasi ini; index lain pada kolom FK (single-column terpisah,
 * komposit, atau milik migration lain) dipertahankan.
 */
return new class extends Migration
{
    /**
     * Tiga hubungan FK Phase 1A.3b. `index` adalah nama index pendukung
     * eksplisit milik migrasi ini; `delete` adalah aturan ON DELETE baseline.
     *
     * @var list<array{table: string, column: string, constraint: string, index: string, delete: string}>
     */
    private const RELATIONS = [
        ['table' => 'rws', 'column' => 'logo_file_id', 'constraint' => 'fk_rws_logo_file', 'index' => 'idx_rws_logo_file_id', 'delete' => 'SET NULL'],
        ['table' => 'resident_documents', 'column' => 'file_id', 'constraint' => 'fk_resident_documents_file', 'index' => 'idx_resident_documents_file_id', 'delete' => 'RESTRICT'],
        ['table' => 'officer_terms', 'column' => 'photo_file_id', 'constraint' => 'fk_officer_terms_photo', 'index' => 'idx_officer_terms_photo_file_id', 'delete' => 'SET NULL'],
    ];

    /**
     * Run the migrations.
     */
    public function up(): void
    {
        if (! Schema::hasTable('stored_files')) {
            throw new RuntimeException('Migrasi FK Phase 1A.3b gagal: tabel `stored_files` belum tersedia (Phase 1A.3a).');
        }

        // Preflight 1 — konflik nama index (fail-closed, tanpa DDL maupun
        // perubahan data): nama index yang dicadangkan migrasi belum boleh
        // sudah dipakai index yang sudah ada sebelum migrasi dijalankan.
        $conflicts = $this->reservedIndexNameConflicts();

        if ($conflicts !== []) {
            throw new RuntimeException(
                'Migrasi FK Phase 1A.3b GAGAL (fail-closed) — nama index yang dicadangkan migrasi sudah dipakai index yang sudah ada: '.implode('; ', $conflicts).
                '. Index tsb tidak dihapus atau diubah oleh migrasi; ganti nama index yang konflik (atau lepas index tsb) lalu jalankan ulang migrasi.'
            );
        }

        // Preflight 2 — fail-closed: hitung referensi yatim sebelum DDL apa pun.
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

        foreach (self::RELATIONS as $relation) {
            $this->ensureSupportingIndex($relation);

            Schema::table($relation['table'], function (Blueprint $table) use ($relation): void {
                $foreign = $table->foreign($relation['column'], $relation['constraint'])
                    ->references('id')->on('stored_files');

                if ($relation['delete'] === 'SET NULL') {
                    $foreign->nullOnDelete();
                } else {
                    $foreign->restrictOnDelete();
                }
            });
        }
    }

    /**
     * Reverse the migrations.
     *
     * Rollback deterministik dan aman kepemilikan: FK dilepas berdasarkan nama
     * constraint, lalu HANYA index pendukung atas nama eksplisit milik migrasi
     * ini (`idx_<tabel>_<kolom>`) yang dihapus. Index lain pada kolom FK — index
     * single-column terpisah, index komposit, atau index milik migration lain —
     * dipertahankan. Karena `up()` fail-closed terhadap konflik nama index,
     * index atas nama eksplisit yang ada setelah `up()` sukses pasti dibuat oleh
     * migrasi ini. Kompatibel dengan MySQL 8.4.
     */
    public function down(): void
    {
        foreach (self::RELATIONS as $relation) {
            Schema::table($relation['table'], function (Blueprint $table) use ($relation): void {
                $table->dropForeign($relation['constraint']);
            });

            if ($this->hasIndexNamed($relation['table'], $relation['index'])) {
                Schema::table($relation['table'], function (Blueprint $table) use ($relation): void {
                    $table->dropIndex($relation['index']);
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
     * Pastikan index pendukung FK ada tanpa membuat duplikat: gunakan index
     * yang sudah ada bila kolom FK menjadi kolom pertamanya, jika tidak buat
     * index dengan nama eksplisit milik migrasi ini.
     *
     * @param  array{table: string, column: string, index: string}  $relation
     */
    private function ensureSupportingIndex(array $relation): void
    {
        if ($this->hasSupportingIndex($relation['table'], $relation['column'])) {
            return;
        }

        $tableName = $relation['table'];
        $columnName = $relation['column'];
        $indexName = $relation['index'];

        Schema::table($tableName, function (Blueprint $table) use ($columnName, $indexName): void {
            $table->index($columnName, $indexName);
        });
    }

    /**
     * Apakah sudah ada index (non-PRIMARY) yang kolom pertamanya adalah kolom FK?
     */
    private function hasSupportingIndex(string $tableName, string $columnName): bool
    {
        $rows = DB::select(
            'SELECT index_name FROM information_schema.statistics WHERE table_schema = DATABASE() AND table_name = ? AND column_name = ? AND seq_in_index = 1 AND index_name <> ?',
            [$tableName, $columnName, 'PRIMARY']
        );

        return $rows !== [];
    }

    /**
     * Apakah index dengan nama tertentu ada di tabel?
     */
    private function hasIndexNamed(string $tableName, string $indexName): bool
    {
        $rows = DB::select(
            'SELECT index_name FROM information_schema.statistics WHERE table_schema = DATABASE() AND table_name = ? AND index_name = ?',
            [$tableName, $indexName]
        );

        return $rows !== [];
    }

    /**
     * Nama index yang dicadangkan migrasi yang sudah dipakai index lain di
     * tabel target sebelum migrasi dijalankan (konflik kepemilikan nama).
     * Pemeriksaan read-only ini dijalankan sebelum DDL apa pun di `up()`.
     *
     * @return list<string>
     */
    private function reservedIndexNameConflicts(): array
    {
        $conflicts = [];

        foreach (self::RELATIONS as $relation) {
            if ($this->hasIndexNamed($relation['table'], $relation['index'])) {
                $conflicts[] = "{$relation['table']}.{$relation['index']}";
            }
        }

        return $conflicts;
    }
};
