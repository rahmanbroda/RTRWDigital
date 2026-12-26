<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Profil RW (tabel `rws`) — Phase 1A.1.
 *
 * FK ditunda: `logo_file_id` → `stored_files.id` (Phase 1A.3) — relasi file belum dibuat.
 */
class Rw extends Model
{
    protected $table = 'rws';

    protected $fillable = [
        'code',
        'name',
        'village_name',
        'subdistrict_name',
        'regency_name',
        'province_name',
        'address',
        'phone',
        'email',
        'logo_file_id',
        'is_active',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'is_active' => 'boolean',
        ];
    }

    public function rts(): HasMany
    {
        return $this->hasMany(Rt::class);
    }

    public function households(): HasMany
    {
        return $this->hasMany(Household::class);
    }

    public function residents(): HasMany
    {
        return $this->hasMany(Resident::class);
    }

    public function organizationPositions(): HasMany
    {
        return $this->hasMany(OrganizationPosition::class, 'rw_id');
    }
}
