<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Peristiwa warga: kelahiran/kematian/pindah masuk-keluar (tabel `resident_events`) — Phase 1A.1.
 *
 * FK ditunda: `recorded_by` → `users.id` (Phase 1A.2) — relasi `recorder()`
 * disiapkan ke model User, tetapi foreign key database belum dipasang.
 * Tabel tidak memiliki kolom `updated_at` di SQL v1.5.
 */
class ResidentEvent extends Model
{
    public const UPDATED_AT = null;

    protected $table = 'resident_events';

    protected $fillable = [
        'resident_id',
        'event_type',
        'event_date',
        'origin_address',
        'destination_address',
        'destination_rt_id',
        'notes',
        'recorded_by',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'event_date' => 'date',
        ];
    }

    public function resident(): BelongsTo
    {
        return $this->belongsTo(Resident::class);
    }

    public function destinationRt(): BelongsTo
    {
        return $this->belongsTo(Rt::class, 'destination_rt_id');
    }

    public function recorder(): BelongsTo
    {
        return $this->belongsTo(User::class, 'recorded_by');
    }

    public function documents(): HasMany
    {
        return $this->hasMany(ResidentDocument::class, 'resident_event_id');
    }
}
