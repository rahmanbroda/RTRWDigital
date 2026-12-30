<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Tagihan iuran (tabel `dues`) — Phase 1A.5a.
 *
 * - Timestamp Eloquent aktif (created_at/updated_at TIMESTAMP nullable tanpa
 *   default database — MIGRATION_STRATEGY §4).
 * - Cast: period_start/period_end/issued_at/due_date → date, generated_at →
 *   datetime, amount → integer. `status`, `period_key`, dan `notes` TIDAK
 *   di-cast otomatis (nilai tetap string apa adanya — tanpa enum/mutator
 *   normalisasi; normalisasi huruf besar/kecil adalah tanggung jawab Service
 *   Layer mengingat kolasi utf8mb4_unicode_ci case-insensitive).
 * - Tanpa SoftDeletes (baseline tidak memiliki deleted_at).
 * - Relasi: `rw()` (belongsTo Rw via `rw_id`, FK ON DELETE RESTRICT),
 *   `dueType()` (belongsTo DueType via `due_type_id`, FK ON DELETE RESTRICT),
 *   `household()` (belongsTo Household via `household_id`, FK ON DELETE
 *   RESTRICT). Relasi balik aditif: `Rw::dues()`, `DueType::dues()`,
 *   `Household::dues()`.
 * - Aturan lintas tabel (kesesuaian `rw_id` dengan RW milik due type/household,
 *   perhitungan status tagihan unpaid→partial→paid/credited/cancelled,
 *   nominal positif, konsistensi tanggal periode) bukan tanggung jawab model
 *   — akan ditangani Service/Policy pada fase bisnis berikutnya.
 */
class Due extends Model
{
    protected $table = 'dues';

    protected $fillable = [
        'rw_id',
        'due_type_id',
        'household_id',
        'period_key',
        'period_start',
        'period_end',
        'issued_at',
        'due_date',
        'amount',
        'status',
        'notes',
        'generated_at',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'period_start' => 'date',
            'period_end' => 'date',
            'issued_at' => 'date',
            'due_date' => 'date',
            'generated_at' => 'datetime',
            'amount' => 'integer',
        ];
    }

    public function rw(): BelongsTo
    {
        return $this->belongsTo(Rw::class, 'rw_id');
    }

    public function dueType(): BelongsTo
    {
        return $this->belongsTo(DueType::class, 'due_type_id');
    }

    public function household(): BelongsTo
    {
        return $this->belongsTo(Household::class, 'household_id');
    }

    public function paymentAllocations(): HasMany
    {
        return $this->hasMany(PaymentAllocation::class, 'due_id');
    }

    public function creditAllocations(): HasMany
    {
        return $this->hasMany(CreditAllocation::class, 'due_id');
    }
}
