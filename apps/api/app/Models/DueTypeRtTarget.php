<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Target iuran berdasarkan RT (tabel `due_type_rt_targets`) — Phase 1A.4b.
 *
 * - Timestamp Eloquent aktif dengan `UPDATED_AT = null` (tabel tidak memiliki
 *   kolom updated_at; created_at TIMESTAMP nullable DEFAULT CURRENT_TIMESTAMP
 *   — MIGRATION_STRATEGY §4). Eloquent tetap mengelola created_at.
 * - Tanpa SoftDeletes (baseline tidak memiliki deleted_at).
 * - `id` dan `created_at` tidak fillable.
 * - Relasi: `dueType()` (belongsTo DueType via `due_type_id`, FK ON DELETE
 *   RESTRICT), `rt()` (belongsTo Rt via `rt_id`, FK ON DELETE RESTRICT).
 * - Aturan bisnis lintas tabel (RT target harus dalam RW yang sama dengan
 *   due type) bukan tanggung jawab model/constraint database di subfase ini —
 *   akan ditangani Service/Policy pada fase bisnis berikutnya.
 */
class DueTypeRtTarget extends Model
{
    protected $table = 'due_type_rt_targets';

    /**
     * Tabel target tidak memiliki kolom updated_at (baseline v1.5) —
     * Eloquent hanya mengelola created_at.
     */
    public const UPDATED_AT = null;

    protected $fillable = [
        'due_type_id',
        'rt_id',
    ];

    public function dueType(): BelongsTo
    {
        return $this->belongsTo(DueType::class, 'due_type_id');
    }

    public function rt(): BelongsTo
    {
        return $this->belongsTo(Rt::class, 'rt_id');
    }
}
