<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Pembayaran iuran (tabel `payments`) — Phase 1A.5b.
 *
 * - Timestamp Eloquent aktif (created_at/updated_at TIMESTAMP nullable tanpa
 *   default database — MIGRATION_STRATEGY §4).
 * - Cast: amount → integer, paid_at/verified_at → datetime.
 * - Tanpa SoftDeletes (baseline tidak memiliki deleted_at).
 * - `$fillable` eksplisit: id tidak termasuk (AUTO_INCREMENT),
 *   created_at/updated_at tidak dimasukkan user.
 * - Cast nominal sebagai integer (rupiah, bilangan bulat positif).
 * - Cast paid_at dan verified_at sesuai tipe datetime.
 * - Relasi belongsTo: Rw, Household, CashAccount, User (payer),
 *   User (receiver), User (verifier), StoredFile (proof), CashEntry.
 * - HasMany PaymentLog.
 *
 * Aturan bisnis yang SENGAJA tidak dijadikan constraint di sini (lihat
 * MIGRATION_STRATEGY §9, DATABASE_DESIGN §7.2):
 * - Status default pending_verification belum boleh menciptakan cash entry.
 * - Histori pembayaran tidak boleh dihapus.
 * - Perubahan status nantinya harus memiliki histori di payment_logs.
 * - Pembayaran terverifikasi nantinya harus masuk ke kas yang benar-benar
 *   menerima dana — validasi service layer fase berikutnya.
 *
 * Aturan lintas kolom yang wajib dicek service layer:
 * - `cash_entry_id` UNIQUE → satu entri kas tidak dipakai oleh beberapa pembayaran.
 * - `idempotency_key` UNIQUE → mencegah pengajuan pembayaran ganda.
 * - Status default pending_verification → pembayaran belum diverifikasi.
 */
class Payment extends Model
{
    protected $table = 'payments';

    protected $fillable = [
        'rw_id',
        'household_id',
        'cash_account_id',
        'payment_number',
        'payment_method',
        'amount',
        'paid_at',
        'status',
        'payer_user_id',
        'received_by',
        'verified_by',
        'verified_at',
        'rejected_reason',
        'proof_file_id',
        'cash_entry_id',
        'idempotency_key',
        'notes',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'amount' => 'integer',
            'paid_at' => 'datetime',
            'verified_at' => 'datetime',
        ];
    }

    public function rw(): BelongsTo
    {
        return $this->belongsTo(Rw::class, 'rw_id');
    }

    public function household(): BelongsTo
    {
        return $this->belongsTo(Household::class, 'household_id');
    }

    public function cashAccount(): BelongsTo
    {
        return $this->belongsTo(CashAccount::class, 'cash_account_id');
    }

    public function payer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'payer_user_id');
    }

    public function receiver(): BelongsTo
    {
        return $this->belongsTo(User::class, 'received_by');
    }

    public function verifier(): BelongsTo
    {
        return $this->belongsTo(User::class, 'verified_by');
    }

    public function proof(): BelongsTo
    {
        return $this->belongsTo(StoredFile::class, 'proof_file_id');
    }

    public function cashEntry(): BelongsTo
    {
        return $this->belongsTo(CashEntry::class, 'cash_entry_id');
    }

    public function paymentLogs(): HasMany
    {
        return $this->hasMany(PaymentLog::class, 'payment_id');
    }

    public function paymentAllocations(): HasMany
    {
        return $this->hasMany(PaymentAllocation::class, 'payment_id');
    }

    public function creditLedgerEntries(): HasMany
    {
        return $this->hasMany(HouseholdCreditLedger::class, 'payment_id');
    }
}
