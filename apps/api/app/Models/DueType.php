<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Jenis iuran (tabel `due_types`) — Phase 1A.4b.
 *
 * - Timestamp Eloquent aktif (created_at/updated_at TIMESTAMP nullable tanpa
 *   default database — MIGRATION_STRATEGY §4).
 * - Cast: amount/due_day/max_advance_months → integer, is_active → boolean,
 *   starts_on/ends_on → date. billing_type/frequency/target_mode TIDAK
 *   di-cast otomatis (nilai tetap string apa adanya).
 * - Tanpa accessor/mutator untuk normalisasi otomatis.
 * - Tanpa SoftDeletes (baseline tidak memiliki deleted_at).
 * - Relasi: `rw()`, `creator()` (belongsTo User via `created_by`, FK ON
 *   DELETE SET NULL), `rtTargets()` (hasMany DueTypeRtTarget),
 *   `householdTargets()` (hasMany DueTypeHouseholdTarget),
 *   `cashAccountTargets()` (hasMany DueTypeCashAccount), `dues()` (hasMany
 *   Due via `due_type_id`, FK ON DELETE RESTRICT — Phase 1A.5a, aditif).
 * - Aturan bisnis lintas tabel (kesesuaian target_mode dengan isi tabel
 *   target, billing_type dengan frequency, starts_on dengan ends_on, target
 *   dengan status aktif warga, kewenangan pengguna per scope RT/RW) bukan
 *   tanggung jawab model — akan ditangani Service/Policy pada fase bisnis
 *   berikutnya.
 */
class DueType extends Model
{
    protected $table = 'due_types';

    protected $fillable = [
        'rw_id',
        'code',
        'name',
        'description',
        'billing_type',
        'frequency',
        'amount',
        'due_day',
        'starts_on',
        'ends_on',
        'target_mode',
        'max_advance_months',
        'is_active',
        'created_by',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'amount' => 'integer',
            'due_day' => 'integer',
            'max_advance_months' => 'integer',
            'is_active' => 'boolean',
            'starts_on' => 'date',
            'ends_on' => 'date',
        ];
    }

    public function rw(): BelongsTo
    {
        return $this->belongsTo(Rw::class, 'rw_id');
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function rtTargets(): HasMany
    {
        return $this->hasMany(DueTypeRtTarget::class, 'due_type_id');
    }

    public function householdTargets(): HasMany
    {
        return $this->hasMany(DueTypeHouseholdTarget::class, 'due_type_id');
    }

    public function cashAccountTargets(): HasMany
    {
        return $this->hasMany(DueTypeCashAccount::class, 'due_type_id');
    }

    public function dues(): HasMany
    {
        return $this->hasMany(Due::class, 'due_type_id');
    }
}
