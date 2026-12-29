<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Profil RW (tabel `rws`) — Phase 1A.1.
 *
 * Phase 1A.3b: FK `fk_rws_logo_file` (`logo_file_id` → `stored_files.id`,
 * ON DELETE SET NULL) terpasang; relasi `logoFile()` tersedia.
 * Phase 1A.5a: relasi balik `dues()` (hasMany Due via `rw_id`, FK ON DELETE
 * RESTRICT) ditambahkan secara aditif.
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

    public function logoFile(): BelongsTo
    {
        return $this->belongsTo(StoredFile::class, 'logo_file_id');
    }

    public function auditLogs(): HasMany
    {
        return $this->hasMany(AuditLog::class, 'rw_id');
    }

    public function cashAccounts(): HasMany
    {
        return $this->hasMany(CashAccount::class, 'rw_id');
    }

    public function cashCategories(): HasMany
    {
        return $this->hasMany(CashCategory::class, 'rw_id');
    }

    public function dueTypes(): HasMany
    {
        return $this->hasMany(DueType::class, 'rw_id');
    }

    public function cashTransfers(): HasMany
    {
        return $this->hasMany(CashTransfer::class, 'rw_id');
    }

    public function dues(): HasMany
    {
        return $this->hasMany(Due::class, 'rw_id');
    }
}
