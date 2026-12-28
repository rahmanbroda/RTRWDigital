<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Transfer kas antar-akun (tabel `cash_transfers`) — Phase 1A.4c.
 *
 * - Timestamp Eloquent aktif (created_at/updated_at TIMESTAMP nullable tanpa
 *   default database — MIGRATION_STRATEGY §4).
 * - Cast: amount → integer; transfer_date → date; sent_at/received_at →
 *   datetime. status/transfer_number TIDAK di-cast otomatis (nilai tetap
 *   string apa adanya — normalisasi adalah pekerjaan Service Layer).
 * - Tanpa SoftDeletes (baseline tidak memiliki deleted_at).
 * - Relasi maju: `rw()`, `sourceCashAccount()`, `destinationCashAccount()`,
 *   `creator()` (belongsTo User via `created_by`, FK RESTRICT), `sender()`
 *   dan `receiver()` (belongsTo User via `sent_by`/`received_by`, FK SET
 *   NULL), `proofFile()` (belongsTo StoredFile via `proof_file_id`, FK SET
 *   NULL), `sourceEntry()` dan `destinationEntry()` (belongsTo CashEntry via
 *   FK sirkular source_entry_id/destination_entry_id, RESTRICT), `entries()`
 *   (hasMany CashEntry via `transfer_id`), `transferLogs()` (hasMany
 *   CashTransferLog via `cash_transfer_id`).
 * - Aturan bisnis (kesesuaian RW kas sumber/tujuan, kewenangan pengguna,
 *   validasi saldo, transisi status draft→sent→received, konsistensi pasangan
 *   entri transfer, reversal) bukan tanggung jawab model — akan ditangani
 *   Service/Policy pada fase bisnis berikutnya.
 */
class CashTransfer extends Model
{
    protected $table = 'cash_transfers';

    protected $fillable = [
        'rw_id',
        'transfer_number',
        'source_cash_account_id',
        'destination_cash_account_id',
        'amount',
        'status',
        'transfer_date',
        'sent_at',
        'received_at',
        'created_by',
        'sent_by',
        'received_by',
        'source_entry_id',
        'destination_entry_id',
        'proof_file_id',
        'notes',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'amount' => 'integer',
            'transfer_date' => 'date',
            'sent_at' => 'datetime',
            'received_at' => 'datetime',
        ];
    }

    public function rw(): BelongsTo
    {
        return $this->belongsTo(Rw::class, 'rw_id');
    }

    public function sourceCashAccount(): BelongsTo
    {
        return $this->belongsTo(CashAccount::class, 'source_cash_account_id');
    }

    public function destinationCashAccount(): BelongsTo
    {
        return $this->belongsTo(CashAccount::class, 'destination_cash_account_id');
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function sender(): BelongsTo
    {
        return $this->belongsTo(User::class, 'sent_by');
    }

    public function receiver(): BelongsTo
    {
        return $this->belongsTo(User::class, 'received_by');
    }

    public function proofFile(): BelongsTo
    {
        return $this->belongsTo(StoredFile::class, 'proof_file_id');
    }

    public function sourceEntry(): BelongsTo
    {
        return $this->belongsTo(CashEntry::class, 'source_entry_id');
    }

    public function destinationEntry(): BelongsTo
    {
        return $this->belongsTo(CashEntry::class, 'destination_entry_id');
    }

    public function entries(): HasMany
    {
        return $this->hasMany(CashEntry::class, 'transfer_id');
    }

    public function transferLogs(): HasMany
    {
        return $this->hasMany(CashTransferLog::class, 'cash_transfer_id');
    }
}
