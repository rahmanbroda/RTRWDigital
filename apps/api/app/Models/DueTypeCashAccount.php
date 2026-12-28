<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Kas penerimaan yang diizinkan per jenis iuran (tabel
 * `due_type_cash_accounts`) — Phase 1A.4b.
 *
 * - Timestamp Eloquent aktif dengan `UPDATED_AT = null` (tabel tidak memiliki
 *   kolom updated_at; created_at TIMESTAMP nullable DEFAULT CURRENT_TIMESTAMP
 *   — MIGRATION_STRATEGY §4). Eloquent tetap mengelola created_at.
 * - Cast: `is_default` → boolean.
 * - Tanpa SoftDeletes (baseline tidak memiliki deleted_at).
 * - `id` dan `created_at` tidak fillable.
 * - Relasi: `dueType()` (belongsTo DueType via `due_type_id`, FK ON DELETE
 *   RESTRICT), `cashAccount()` (belongsTo CashAccount via `cash_account_id`,
 *   FK ON DELETE RESTRICT).
 * - Aturan bisnis lintas tabel (kas harus dalam RW yang sama dengan due
 *   type, pembatasan jumlah is_default = 1) bukan tanggung jawab
 *   model/constraint database di subfase ini — akan ditangani Service/Policy
 *   pada fase bisnis berikutnya.
 */
class DueTypeCashAccount extends Model
{
    protected $table = 'due_type_cash_accounts';

    /**
     * Tabel target tidak memiliki kolom updated_at (baseline v1.5) —
     * Eloquent hanya mengelola created_at.
     */
    public const UPDATED_AT = null;

    protected $fillable = [
        'due_type_id',
        'cash_account_id',
        'is_default',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'is_default' => 'boolean',
        ];
    }

    public function dueType(): BelongsTo
    {
        return $this->belongsTo(DueType::class, 'due_type_id');
    }

    public function cashAccount(): BelongsTo
    {
        return $this->belongsTo(CashAccount::class, 'cash_account_id');
    }
}
