<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Batch impor data warga (WRG-04) — Phase 1D.
 */
class DataImportBatch extends Model
{
    public const UPDATED_AT = null;

    public const STATUS_UPLOADED = 'uploaded';

    public const STATUS_VALIDATING = 'validating';

    public const STATUS_READY = 'ready';

    public const STATUS_IMPORTED = 'imported';

    public const STATUS_FAILED = 'failed';

    public const STATUS_CANCELLED = 'cancelled';

    public const TYPE_HOUSES = 'houses';

    public const TYPE_HOUSEHOLDS = 'households';

    public const TYPE_RESIDENTS = 'residents';

    /** @var list<string> */
    public const TYPES = [
        self::TYPE_HOUSES,
        self::TYPE_HOUSEHOLDS,
        self::TYPE_RESIDENTS,
    ];

    protected $table = 'data_import_batches';

    protected $fillable = [
        'rw_id',
        'rt_id',
        'import_type',
        'source_filename',
        'total_rows',
        'valid_rows',
        'invalid_rows',
        'imported_rows',
        'status',
        'created_by',
        'completed_at',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'total_rows' => 'integer',
            'valid_rows' => 'integer',
            'invalid_rows' => 'integer',
            'imported_rows' => 'integer',
            'created_at' => 'datetime',
            'completed_at' => 'datetime',
        ];
    }

    public function rw(): BelongsTo
    {
        return $this->belongsTo(Rw::class);
    }

    public function rt(): BelongsTo
    {
        return $this->belongsTo(Rt::class);
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function rows(): HasMany
    {
        return $this->hasMany(DataImportRow::class, 'batch_id')->orderBy('row_number');
    }
}
