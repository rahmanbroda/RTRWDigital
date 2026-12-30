<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Buku kredit KK (tabel `household_credit_ledger`) - Phase 1A.5d.
 *
 * - Timestamp: hanya `created_at` (TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP),
 *   tanpa `updated_at`; `UPDATED_AT = null`, Eloquent tetap mengelola
 *   `created_at` (MIGRATION_STRATEGY 4).
 * - Cast: amount -> integer; entry_date -> date; created_at -> datetime.
 *   `entry_type` TIDAK di-cast otomatis (nilai tetap string apa adanya;
 *   normalisasi case adalah tanggung jawab Service Layer).
 * - Tanpa SoftDeletes.
 * - Relasi belongsTo: Household, Payment, CashAccount, CashEntry, User
 *   (creator via `created_by`); hasMany: CreditAllocation
 *   (`creditAllocations()`).
 * - `reference_type`/`reference_id` adalah referensi fleksibel tanpa FK.
 * - Relasi balik aditif: `Household::creditLedgerEntries()`,
 *   `Payment::creditLedgerEntries()`, `CashAccount::creditLedgerEntries()`,
 *   `CashEntry::creditLedgerEntry()`, `User::creditLedgerEntriesCreated()`.
 */
class HouseholdCreditLedger extends Model
{
    public const UPDATED_AT = null;

    protected $table = 'household_credit_ledger';

    protected $fillable = [
        'household_id',
        'payment_id',
        'cash_account_id',
        'cash_entry_id',
        'entry_type',
        'amount',
        'entry_date',
        'reference_type',
        'reference_id',
        'description',
        'created_by',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'amount' => 'integer',
            'entry_date' => 'date',
            'created_at' => 'datetime',
        ];
    }

    public function household(): BelongsTo
    {
        return $this->belongsTo(Household::class, 'household_id');
    }

    public function payment(): BelongsTo
    {
        return $this->belongsTo(Payment::class, 'payment_id');
    }

    public function cashAccount(): BelongsTo
    {
        return $this->belongsTo(CashAccount::class, 'cash_account_id');
    }

    public function cashEntry(): BelongsTo
    {
        return $this->belongsTo(CashEntry::class, 'cash_entry_id');
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function creditAllocations(): HasMany
    {
        return $this->hasMany(CreditAllocation::class, 'credit_ledger_id');
    }
}
