<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Klaim KK (tabel `kk_claims`) — Phase 1A.2.2.
 *
 * Kolom identitas sensitif (`requested_kk_ciphertext`/`requested_kk_hmac`,
 * `claimant_nik_ciphertext`/`claimant_nik_hmac`, `active_claim_hmac`) tidak
 * memiliki accessor/mutator enkripsi di tahap ini (algoritma di Phase 1B) dan
 * disembunyikan dari serialisasi array/JSON. Nilai HMAC BINARY(32) dibiarkan
 * sebagai byte mentah (tanpa cast) agar tidak rusak.
 *
 * Workflow klaim (approval, penolakan, pengisian `active_*` lock) BELUM
 * diimplementasikan pada fase ini — hanya skema, model, dan test.
 */
class KkClaim extends Model
{
    public const TYPE_EXISTING = 'existing';

    public const TYPE_NEW_HOUSEHOLD = 'new_household';

    public const STATUS_PENDING = 'pending';

    public const STATUS_NEEDS_REVISION = 'needs_revision';

    public const STATUS_APPROVED = 'approved';

    public const STATUS_REJECTED = 'rejected';

    public const STATUS_WITHDRAWN = 'withdrawn';

    /**
     * Status yang masih memegang lock aktif (belum selesai ditolak/ditarik).
     *
     * @var list<string>
     */
    public const ACTIVE_STATUSES = [
        self::STATUS_PENDING,
        self::STATUS_NEEDS_REVISION,
        self::STATUS_APPROVED,
    ];

    protected $table = 'kk_claims';

    protected $fillable = [
        'user_id',
        'claim_type',
        'requested_household_id',
        'requested_house_id',
        'active_household_id',
        'active_claim_hmac',
        'requested_rt_id',
        'requested_kk_ciphertext',
        'requested_kk_hmac',
        'claimant_name',
        'proposed_address',
        'claimant_nik_ciphertext',
        'claimant_nik_hmac',
        'status',
        'review_notes',
        'reviewed_by',
        'reviewed_at',
        'approved_household_id',
    ];

    /**
     * @var list<string>
     */
    protected $hidden = [
        'requested_kk_ciphertext',
        'requested_kk_hmac',
        'claimant_nik_ciphertext',
        'claimant_nik_hmac',
        'active_claim_hmac',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'reviewed_at' => 'datetime',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function requestedHousehold(): BelongsTo
    {
        return $this->belongsTo(Household::class, 'requested_household_id');
    }

    public function requestedHouse(): BelongsTo
    {
        return $this->belongsTo(House::class, 'requested_house_id');
    }

    public function activeHousehold(): BelongsTo
    {
        return $this->belongsTo(Household::class, 'active_household_id');
    }

    public function requestedRt(): BelongsTo
    {
        return $this->belongsTo(Rt::class, 'requested_rt_id');
    }

    public function approvedHousehold(): BelongsTo
    {
        return $this->belongsTo(Household::class, 'approved_household_id');
    }

    public function reviewedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reviewed_by');
    }
}
