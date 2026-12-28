<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * RT di bawah satu RW (tabel `rts`) — Phase 1A.1.
 */
class Rt extends Model
{
    protected $table = 'rts';

    protected $fillable = [
        'rw_id',
        'rt_number',
        'name',
        'address_description',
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

    public function rw(): BelongsTo
    {
        return $this->belongsTo(Rw::class);
    }

    public function houses(): HasMany
    {
        return $this->hasMany(House::class);
    }

    public function households(): HasMany
    {
        return $this->hasMany(Household::class);
    }

    public function kkClaimsAsRequested(): HasMany
    {
        return $this->hasMany(KkClaim::class, 'requested_rt_id');
    }

    public function organizationPositions(): HasMany
    {
        return $this->hasMany(OrganizationPosition::class, 'rt_id');
    }

    public function auditLogs(): HasMany
    {
        return $this->hasMany(AuditLog::class, 'rt_id');
    }

    public function cashAccounts(): HasMany
    {
        return $this->hasMany(CashAccount::class, 'rt_id');
    }

    public function dueTypeTargets(): HasMany
    {
        return $this->hasMany(DueTypeRtTarget::class, 'rt_id');
    }
}
