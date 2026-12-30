<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Akun kas (tabel `cash_accounts`) — Phase 1A.4a.
 *
 * - Timestamp Eloquent aktif (created_at/updated_at TIMESTAMP nullable tanpa
 *   default database — MIGRATION_STRATEGY §4).
 * - `is_active` di-cast boolean; `scope_type` dan `account_kind` TIDAK
 *   di-cast otomatis (nilai tetap string apa adanya).
 * - Tanpa SoftDeletes (baseline tidak memiliki deleted_at).
 * - Relasi: `rw()`, `rt()` (nullable, scope RT), `creator()` (belongsTo User
 *   via `created_by`, FK ON DELETE SET NULL), `categories()` (hasMany
 *   CashCategory via `cash_account_id`).
 * - Relasi balik Phase 1A.4c (aditif): `cashEntries()` (hasMany CashEntry
 *   via `cash_account_id`), `transfersAsSource()` dan
 *   `transfersAsDestination()` (hasMany CashTransfer via
 *   `source_cash_account_id`/`destination_cash_account_id`).
 * - Relasi balik Phase 1A.4d (aditif): `periodClosings()` (hasMany
 *   CashPeriodClosing via `cash_account_id`) dan `reports()` (hasMany
 *   CashReport via `cash_account_id`).
 * - Aturan bisnis lintas tabel (rt_id harus satu RW dengan rw_id, kesesuaian
 *   jenis akun/kategori, kewenangan bendahara) bukan tanggung jawab model —
 *   akan ditangani Service/Policy pada fase bisnis berikutnya.
 */
class CashAccount extends Model
{
    protected $table = 'cash_accounts';

    protected $fillable = [
        'rw_id',
        'scope_type',
        'rt_id',
        'account_code',
        'account_name',
        'account_kind',
        'is_active',
        'created_by',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'is_active' => 'boolean',
        ];
    }

    public function rw(): BelongsTo
    {
        return $this->belongsTo(Rw::class, 'rw_id');
    }

    public function rt(): BelongsTo
    {
        return $this->belongsTo(Rt::class, 'rt_id');
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function categories(): HasMany
    {
        return $this->hasMany(CashCategory::class, 'cash_account_id');
    }

    public function dueTypeTargets(): HasMany
    {
        return $this->hasMany(DueTypeCashAccount::class, 'cash_account_id');
    }

    public function cashEntries(): HasMany
    {
        return $this->hasMany(CashEntry::class, 'cash_account_id');
    }

    public function transfersAsSource(): HasMany
    {
        return $this->hasMany(CashTransfer::class, 'source_cash_account_id');
    }

    public function transfersAsDestination(): HasMany
    {
        return $this->hasMany(CashTransfer::class, 'destination_cash_account_id');
    }

    public function periodClosings(): HasMany
    {
        return $this->hasMany(CashPeriodClosing::class, 'cash_account_id');
    }

    public function reports(): HasMany
    {
        return $this->hasMany(CashReport::class, 'cash_account_id');
    }

    public function creditLedgerEntries(): HasMany
    {
        return $this->hasMany(HouseholdCreditLedger::class, 'cash_account_id');
    }
}
