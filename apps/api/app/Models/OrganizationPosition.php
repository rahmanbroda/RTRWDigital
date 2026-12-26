<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Jabatan organisasi RW/RT (tabel `organization_positions`) — Phase 1A.2.2.
 *
 * Bentuk scope ditegakkan database lewat `chk_positions_scope`:
 * scope `rw` → `rt_id` NULL; scope `rt` → `rt_id` NOT NULL.
 */
class OrganizationPosition extends Model
{
    protected $table = 'organization_positions';

    protected $fillable = [
        'rw_id',
        'rt_id',
        'position_name',
        'scope_type',
        'sort_order',
        'is_public',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'sort_order' => 'integer',
            'is_public' => 'boolean',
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

    public function officerTerms(): HasMany
    {
        return $this->hasMany(OfficerTerm::class, 'position_id');
    }
}
