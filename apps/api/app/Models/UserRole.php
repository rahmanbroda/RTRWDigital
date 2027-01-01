<?php

namespace App\Models;

use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Builder;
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
    public const STATUS_ACTIVE = 'active';

    public const STATUS_ENDED = 'ended';

    public const STATUS_REVOKED = 'revoked';

    /**
     * @var list<string>
     */
    public const STATUSES = [
        self::STATUS_ACTIVE,
        self::STATUS_ENDED,
        self::STATUS_REVOKED,
    ];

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

    /**
     * Penugasan yang berlaku: status active dan berada dalam rentang tanggal.
     */
    public function scopeActive(Builder $query, ?CarbonInterface $on = null): Builder
    {
        $date = ($on ?? now())->toDateString();

        return $query
            ->where('user_roles.assignment_status', self::STATUS_ACTIVE)
            ->where(function (Builder $inner) use ($date): void {
                $inner->whereNull('user_roles.valid_from')
                    ->orWhereDate('user_roles.valid_from', '<=', $date);
            })
            ->where(function (Builder $inner) use ($date): void {
                $inner->whereNull('user_roles.valid_until')
                    ->orWhereDate('user_roles.valid_until', '>=', $date);
            });
    }

    /**
     * Filter berdasarkan kode role (join via whereHas agar aman dari ambigu).
     *
     * @param  list<string>  $codes
     */
    public function scopeForRoleCodes(Builder $query, array $codes): Builder
    {
        if ($codes === []) {
            return $query->whereRaw('1 = 0');
        }

        return $query->whereHas('role', function (Builder $roleQuery) use ($codes): void {
            $roleQuery->whereIn('code', $codes);
        });
    }

    public function isActiveOn(?CarbonInterface $on = null): bool
    {
        $date = ($on ?? now())->toDateString();

        if ($this->assignment_status !== self::STATUS_ACTIVE) {
            return false;
        }

        if ($this->valid_from !== null && $this->valid_from->toDateString() > $date) {
            return false;
        }

        if ($this->valid_until !== null && $this->valid_until->toDateString() < $date) {
            return false;
        }

        return true;
    }
}
