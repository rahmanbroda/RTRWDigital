<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Penggunaan saldo kredit KK untuk tagihan (tabel `credit_allocations`) -
 * Phase 1A.5d.
 *
 * - Timestamp: hanya `created_at` (TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP),
 *   tanpa `updated_at`; `UPDATED_AT = null`, Eloquent tetap mengelola
 *   `created_at` (MIGRATION_STRATEGY 4).
 * - Cast: amount -> integer; created_at -> datetime. Tanpa SoftDeletes.
 * - Relasi belongsTo: HouseholdCreditLedger (`creditLedger()`), Due.
 * - Relasi balik aditif: `HouseholdCreditLedger::creditAllocations()`,
 *   `Due::creditAllocations()`.
 */
class CreditAllocation extends Model
{
    public const UPDATED_AT = null;

    protected $table = 'credit_allocations';

    protected $fillable = [
        'credit_ledger_id',
        'due_id',
        'amount',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'amount' => 'integer',
            'created_at' => 'datetime',
        ];
    }

    public function creditLedger(): BelongsTo
    {
        return $this->belongsTo(HouseholdCreditLedger::class, 'credit_ledger_id');
    }

    public function due(): BelongsTo
    {
        return $this->belongsTo(Due::class, 'due_id');
    }
}
