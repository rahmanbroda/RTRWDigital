<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Baris impor data warga (WRG-04) — Phase 1D.
 *
 * `row_payload` hanya memuat data non-sensitif + ciphertext identitas;
 * plaintext NIK/KK/nomor HP tidak pernah disimpan di kolom ini.
 */
class DataImportRow extends Model
{
    public const STATUS_PENDING = 'pending';

    public const STATUS_VALID = 'valid';

    public const STATUS_INVALID = 'invalid';

    public const STATUS_IMPORTED = 'imported';

    public const STATUS_SKIPPED = 'skipped';

    public $timestamps = false;

    protected $table = 'data_import_rows';

    protected $fillable = [
        'batch_id',
        'row_number',
        'row_payload',
        'validation_status',
        'validation_errors',
        'imported_entity_type',
        'imported_entity_id',
        'imported_at',
    ];

    /**
     * Jangan pernah serialisasi langsung; payload berisi ciphertext identitas.
     *
     * @var list<string>
     */
    protected $hidden = [
        'row_payload',
        'validation_errors',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'row_number' => 'integer',
            'row_payload' => 'array',
            'validation_errors' => 'array',
            'imported_entity_id' => 'integer',
            'imported_at' => 'datetime',
        ];
    }

    public function batch(): BelongsTo
    {
        return $this->belongsTo(DataImportBatch::class, 'batch_id');
    }
}
