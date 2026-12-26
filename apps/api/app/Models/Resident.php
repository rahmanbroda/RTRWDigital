<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * Warga (tabel `residents`) — Phase 1A.1.
 *
 * Kolom identitas sensitif `nik_ciphertext`, `nik_hmac`, `phone_ciphertext`,
 * `phone_hmac` tidak memiliki accessor/mutator enkripsi di tahap ini
 * (algoritma di Phase 1B) dan disembunyikan dari serialisasi array/JSON.
 */
class Resident extends Model
{
    use SoftDeletes;

    protected $table = 'residents';

    protected $fillable = [
        'rw_id',
        'household_id',
        'nik_ciphertext',
        'nik_hmac',
        'full_name',
        'gender',
        'birth_place',
        'birth_date',
        'marital_status',
        'occupation',
        'relationship_to_head',
        'phone_ciphertext',
        'phone_hmac',
        'resident_status',
        'is_household_head',
        'notes',
    ];

    /**
     * @var list<string>
     */
    protected $hidden = [
        'nik_ciphertext',
        'nik_hmac',
        'phone_ciphertext',
        'phone_hmac',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'birth_date' => 'date',
            'is_household_head' => 'boolean',
        ];
    }

    public function rw(): BelongsTo
    {
        return $this->belongsTo(Rw::class);
    }

    public function household(): BelongsTo
    {
        return $this->belongsTo(Household::class);
    }

    public function headOfHousehold(): HasOne
    {
        return $this->hasOne(Household::class, 'head_resident_id');
    }

    public function events(): HasMany
    {
        return $this->hasMany(ResidentEvent::class);
    }

    public function documents(): HasMany
    {
        return $this->hasMany(ResidentDocument::class);
    }
}
