<?php

namespace Tests\Feature;

use App\Models\StoredFile;
use App\Models\User;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * Phase 1A.3a — pengujian model StoredFile: pemetaan tabel, timestamps
 * dimatikan, fillable, casts, SoftDeletes, relasi uploader + relasi balik
 * User, serta `uploaded_at` yang diisi DEFAULT CURRENT_TIMESTAMP database.
 */
class StoredFileModelTest extends TestCase
{
    use RefreshDatabase;

    public function test_model_maps_to_expected_table_and_disables_timestamps(): void
    {
        $model = new StoredFile;

        $this->assertSame('stored_files', $model->getTable());
        $this->assertFalse($model->usesTimestamps(), 'stored_files tidak memiliki created_at/updated_at → $timestamps harus false.');
    }

    public function test_model_uses_soft_deletes_on_deleted_at_column(): void
    {
        $this->assertContains(SoftDeletes::class, class_uses_recursive(StoredFile::class));
        $this->assertSame('deleted_at', (new StoredFile)->getDeletedAtColumn());
    }

    public function test_model_defines_explicit_fillable_attributes(): void
    {
        $fillable = (new StoredFile)->getFillable();

        $this->assertSame([
            'disk',
            'storage_path',
            'original_filename',
            'generated_filename',
            'mime_type',
            'extension',
            'size_bytes',
            'sha256_hash',
            'classification',
            'uploaded_by',
        ], $fillable);

        // Kolom sistem tidak boleh mass-assignable.
        foreach (['id', 'uploaded_at', 'deleted_at'] as $column) {
            $this->assertNotContains($column, $fillable, "{$column} tidak boleh masuk \$fillable.");
        }
    }

    public function test_model_casts_expected_attributes(): void
    {
        $casts = (new StoredFile)->getCasts();

        $this->assertSame('integer', $casts['size_bytes']);
        $this->assertSame('datetime', $casts['uploaded_at']);
        $this->assertSame('datetime', $casts['deleted_at']);

        // sha256_hash BINARY(32) dibiarkan byte mentah (tanpa cast).
        $this->assertArrayNotHasKey('sha256_hash', $casts, 'sha256_hash tidak boleh memiliki cast.');
    }

    public function test_uploaded_at_is_filled_by_database_default_when_omitted(): void
    {
        $before = (string) DB::selectOne('SELECT NOW() AS n')->n;

        $file = StoredFile::create($this->attributes());

        $after = (string) DB::selectOne('SELECT NOW() AS n')->n;

        // Eloquent tidak mengirim uploaded_at (bukan $fillable, timestamps mati).
        $this->assertArrayNotHasKey('uploaded_at', $file->getAttributes(), 'Eloquent tidak boleh mengisi uploaded_at saat create.');

        $fresh = $file->fresh();

        $this->assertNotNull($fresh->uploaded_at, 'uploaded_at harus diisi DEFAULT CURRENT_TIMESTAMP database.');
        $this->assertInstanceOf(Carbon::class, $fresh->uploaded_at);

        $stored = $fresh->uploaded_at->toDateTimeString();
        $this->assertTrue(
            $stored >= $before && $stored <= $after,
            "uploaded_at ({$stored}) harus berasal dari database antara {$before} dan {$after}."
        );
        $this->assertNull($fresh->deleted_at, 'deleted_at harus NULL untuk record baru.');
    }

    public function test_uploader_relationship_and_reverse_relation_on_user(): void
    {
        $uploader = User::create(['username' => 'pengunggah', 'password' => 'rahasia-uji']);

        $file = StoredFile::create($this->attributes(['uploaded_by' => $uploader->id]));
        $anonymousFile = StoredFile::create($this->attributes([
            'storage_path' => 'private/tanpa-pengunggah.pdf',
            'generated_filename' => 'tanpa-pengunggah.pdf',
            'uploaded_by' => null,
        ]));

        $this->assertSame($uploader->id, $file->fresh()->uploader?->id);
        $this->assertNull($anonymousFile->fresh()->uploader);

        $this->assertTrue($uploader->storedFiles()->whereKey($file->id)->exists());
        $this->assertSame(1, $uploader->storedFiles()->count());
    }

    public function test_soft_delete_sets_deleted_at_hides_from_queries_and_restores(): void
    {
        $file = StoredFile::create($this->attributes());

        $this->assertNull($file->fresh()->deleted_at);

        $file->delete();

        // deleted_at diisi mekanisme SoftDeletes; record hilang dari query normal.
        $this->assertSoftDeleted('stored_files', ['id' => $file->id]);
        $this->assertNotNull(StoredFile::withTrashed()->find($file->id)?->deleted_at);
        $this->assertNull(StoredFile::find($file->id));
        $this->assertFalse(StoredFile::query()->whereKey($file->id)->exists());
        $this->assertSame(1, StoredFile::onlyTrashed()->whereKey($file->id)->count());

        // restore() mengosongkan deleted_at dan mengembalikan record.
        $restored = StoredFile::withTrashed()->findOrFail($file->id);

        $this->assertTrue($restored->restore());

        $fresh = StoredFile::find($file->id);
        $this->assertNotNull($fresh, 'Record harus muncul kembali setelah restore().');
        $this->assertNull($fresh->deleted_at);
    }

    /**
     * @param  array<string, mixed>  $overrides
     * @return array<string, mixed>
     */
    private function attributes(array $overrides = []): array
    {
        return array_merge([
            'disk' => 'private',
            'storage_path' => 'private/2026/01/contoh.pdf',
            'original_filename' => 'contoh.pdf',
            'generated_filename' => 'a1b2c3d4.pdf',
            'mime_type' => 'application/pdf',
            'extension' => 'pdf',
            'size_bytes' => 1024,
            'classification' => 'internal',
        ], $overrides);
    }
}
