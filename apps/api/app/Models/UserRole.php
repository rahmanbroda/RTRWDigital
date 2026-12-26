<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Penugasan role + scope wilayah (tabel `user_roles`) — Phase 1A.2.1.
 *
 * Scope RW/RT memakai `rw_id`/`rt_id` (nullable untuk role tingkat RW/global).
 * Catatan: unique index `uq_user_role_scope` memuat kolom nullable sehingga MySQL
 * tidak mendeteksi duplikasi baris yang scope-nya NULL — deduplikasi scope WAJIB
 * ditegakkan di Service Layer (lihat MIGRATION_STRATEGY §9).
 */
class UserRole extends Model
{
    protected $table = 'user_roles';

    protected $fillable = [
        'user_id',
        'role_id',
        'rw_id',
        'rt_id',
        'valid_from',
        'valid_until',
        'assignment_status',
        'assigned_by',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'valid_from' => 'date',
            'valid_until' => 'date',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function role(): BelongsTo
    {
        return $this->belongsTo(Role::class);
    }

    public function rw(): BelongsTo
    {
        return $this->belongsTo(Rw::class);
    }

    public function rt(): BelongsTo
    {
        return $this->belongsTo(Rt::class);
    }

    public function assignedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'assigned_by');
    }
}
