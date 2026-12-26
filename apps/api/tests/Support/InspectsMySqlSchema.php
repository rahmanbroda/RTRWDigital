<?php

namespace Tests\Support;

use Illuminate\Support\Facades\DB;

/**
 * Helper bersama untuk inspeksi metadata MySQL via information_schema.
 * MySQL 8 mengembalikan nama kolom information_schema dalam HURUF BESAR →
 * dinormalisasi ke huruf kecil agar akses properti konsisten.
 */
trait InspectsMySqlSchema
{
    private function normalizeRow(object $row): object
    {
        $normalized = new \stdClass;
        foreach (array_change_key_case((array) $row, CASE_LOWER) as $key => $value) {
            $normalized->{$key} = $value;
        }

        return $normalized;
    }

    /**
     * @param  array<int, object>  $rows
     * @return list<object>
     */
    private function normalizeRows(array $rows): array
    {
        return array_map(fn (object $row): object => $this->normalizeRow($row), $rows);
    }

    /**
     * @return list<string>
     */
    private function columnNames(string $table): array
    {
        return array_map(
            static fn (object $row): string => (string) $row->column_name,
            $this->normalizeRows(DB::select(
                'SELECT column_name FROM information_schema.columns WHERE table_schema = DATABASE() AND table_name = ? ORDER BY ordinal_position',
                [$table]
            ))
        );
    }

    /**
     * @return array<string, object>
     */
    private function columnsByTable(string $table): array
    {
        $rows = $this->normalizeRows(DB::select(
            'SELECT column_name, column_type, data_type, is_nullable, column_default, extra FROM information_schema.columns WHERE table_schema = DATABASE() AND table_name = ? ORDER BY ordinal_position',
            [$table]
        ));

        $map = [];
        foreach ($rows as $row) {
            $map[(string) $row->column_name] = $row;
        }

        return $map;
    }

    private function findForeignKey(string $constraintName): ?object
    {
        $raw = DB::selectOne(
            'SELECT kcu.table_name, kcu.column_name, kcu.referenced_table_name, kcu.referenced_column_name, rc.delete_rule
               FROM information_schema.key_column_usage kcu
               JOIN information_schema.referential_constraints rc
                 ON rc.constraint_schema = kcu.constraint_schema AND rc.constraint_name = kcu.constraint_name
              WHERE kcu.table_schema = DATABASE() AND kcu.constraint_name = ?',
            [$constraintName]
        );

        return $raw === null ? null : $this->normalizeRow($raw);
    }

    /**
     * @return array<string, list<string>>
     */
    private function indexesByTable(string $table, bool $unique): array
    {
        $rows = $this->normalizeRows(DB::select(
            'SELECT index_name, column_name FROM information_schema.statistics WHERE table_schema = DATABASE() AND table_name = ? AND non_unique = ? AND index_name <> ? ORDER BY index_name, seq_in_index',
            [$table, $unique ? 0 : 1, 'PRIMARY']
        ));

        $map = [];
        foreach ($rows as $row) {
            $map[(string) $row->index_name][] = (string) $row->column_name;
        }

        return $map;
    }
}
