<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Unit/alamat rumah pada satu RT (tabel `houses`) — Phase 1A.1.
 */
class House extends Model
{
    protected $table = 'houses';

    protected $fillable = [
        'rt_id',
        'house_code',
        'street_name',
        'house_number',
        'block_name',
        'address_detail',
        'occupancy_status',
        'notes',
    ];

    public function rt(): BelongsTo
    {
        return $this->belongsTo(Rt::class);
    }

    public function households(): HasMany
    {
        return $this->hasMany(Household::class);
    }

    public function kkClaimsAsRequested(): HasMany
    {
        return $this->hasMany(KkClaim::class, 'requested_house_id');
    }
}
