<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

/**
 * Journal entry buku kas (tabel `cash_entries`) — Phase 1A.4c.
 *
 * - Timestamp Eloquent aktif (created_at/updated_at TIMESTAMP nullable tanpa
 *   default database — MIGRATION_STRATEGY §4).
 * - Cast: amount → integer; entry_date → date; approved_at/posted_at →
 *   datetime. entry_type/status/source_type TIDAK di-cast otomatis (nilai
 *   tetap string apa adanya — normalisasi adalah pekerjaan Service Layer).
 * - Tanpa SoftDeletes (baseline tidak memiliki deleted_at).
 * - Relasi maju: `cashAccount()`, `category()` (belongsTo CashCategory via
 *   `category_id`, FK RESTRICT, nullable), `transfer()` (belongsTo
 *   CashTransfer via `transfer_id`, FK RESTRICT, nullable), `creator()`
 *   (belongsTo User via `created_by`, FK RESTRICT), `approver()` (belongsTo
 *   User via `approved_by`, FK SET NULL), `attachment()` (belongsTo
 *   StoredFile via `attachment_file_id`, FK SET NULL).
 * - Relasi self-reference reversal: `reversalOf()` (belongsTo CashEntry via
 *   `reversal_of_id`, FK RESTRICT) dan `reversals()` (hasMany CashEntry via
 *   `reversal_of_id`) — entri pembalikan menunjuk entri asal.
 * - Aturan bisnis (konsistensi saldo, pasangan entri transfer_out/
 *   transfer_in dengan transfer_id sama, logika reversal, nominal positif)
 *   bukan tanggung jawab model — akan ditangani Service/Policy pada fase
 *   bisnis berikutnya.
 */
class CashEntry extends Model
{
    protected $table = 'cash_entries';

    protected $fillable = [
        'cash_account_id',
        'category_id',
        'transfer_id',
        'entry_number',
        'entry_date',
        'entry_type',
        'amount',
        'description',
        'source_type',
        'source_id',
        'status',
        'created_by',
        'approved_by',
        'approved_at',
        'posted_at',
        'reversal_of_id',
        'attachment_file_id',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'amount' => 'integer',
            'entry_date' => 'date',
            'approved_at' => 'datetime',
            'posted_at' => 'datetime',
        ];
    }

    public function cashAccount(): BelongsTo
    {
        return $this->belongsTo(CashAccount::class, 'cash_account_id');
    }

    public function category(): BelongsTo
    {
        return $this->belongsTo(CashCategory::class, 'category_id');
    }

    public function transfer(): BelongsTo
    {
        return $this->belongsTo(CashTransfer::class, 'transfer_id');
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function approver(): BelongsTo
    {
        return $this->belongsTo(User::class, 'approved_by');
    }

    public function attachment(): BelongsTo
    {
        return $this->belongsTo(StoredFile::class, 'attachment_file_id');
    }

    public function reversalOf(): BelongsTo
    {
        return $this->belongsTo(CashEntry::class, 'reversal_of_id');
    }

    public function reversals(): HasMany
    {
        return $this->hasMany(CashEntry::class, 'reversal_of_id');
    }

    public function creditLedgerEntry(): HasOne
    {
        return $this->hasOne(HouseholdCreditLedger::class, 'cash_entry_id');
    }
}
