<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * Kepala Keluarga / KK (tabel `households`) — Phase 1A.1.
 *
 * Kolom identitas sensitif `kk_number_ciphertext` + `kk_number_hmac` tidak
 * memiliki accessor/mutator enkripsi di tahap ini (algoritma di Phase 1B).
 * Keduanya disembunyikan dari serialisasi array/JSON.
 *
 * Phase 1A.5a: relasi balik `dues()` (hasMany Due via `household_id`, FK ON
 * DELETE RESTRICT) ditambahkan secara aditif; perilaku existing tidak diubah.
 */
class Household extends Model
{
    use SoftDeletes;

    protected $table = 'households';

    protected $fillable = [
        'rw_id',
        'rt_id',
        'house_id',
        'kk_number_ciphertext',
        'kk_number_hmac',
        'head_resident_id',
        'household_status',
        'address_override',
        'moved_in_at',
        'moved_out_at',
        'notes',
    ];

    /**
     * @var list<string>
     */
    protected $hidden = [
        'kk_number_ciphertext',
        'kk_number_hmac',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'moved_in_at' => 'date',
            'moved_out_at' => 'date',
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

    public function house(): BelongsTo
    {
        return $this->belongsTo(House::class);
    }

    public function headResident(): BelongsTo
    {
        return $this->belongsTo(Resident::class, 'head_resident_id');
    }

    public function residents(): HasMany
    {
        return $this->hasMany(Resident::class);
    }

    public function kkClaimsAsRequested(): HasMany
    {
        return $this->hasMany(KkClaim::class, 'requested_household_id');
    }

    public function kkClaimsAsActive(): HasMany
    {
        return $this->hasMany(KkClaim::class, 'active_household_id');
    }

    public function kkClaimsAsApproved(): HasMany
    {
        return $this->hasMany(KkClaim::class, 'approved_household_id');
    }

    public function dueTypeTargets(): HasMany
    {
        return $this->hasMany(DueTypeHouseholdTarget::class, 'household_id');
    }

    public function dues(): HasMany
    {
        return $this->hasMany(Due::class, 'household_id');
    }

    public function creditLedgerEntries(): HasMany
    {
        return $this->hasMany(HouseholdCreditLedger::class, 'household_id');
    }
}
