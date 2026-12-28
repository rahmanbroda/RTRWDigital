<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Tutup buku periodik bulanan per akun kas (tabel `cash_period_closings`)
 * — Phase 1A.4d.
 *
 * - Timestamp Eloquent aktif (created_at/updated_at TIMESTAMP nullable
 *   tanpa default database — MIGRATION_STRATEGY §4).
 * - Cast: period_year/period_month/opening_balance/total_income/
 *   total_expense/closing_balance → integer; closed_at/reopened_at →
 *   datetime. status TIDAK di-cast otomatis (nilai tetap string apa
 *   adanya — tanpa accessor/mutator normalisasi).
 * - Tanpa SoftDeletes (baseline tidak memiliki deleted_at).
 * - Relasi: `cashAccount()` (belongsTo CashAccount via `cash_account_id`,
 *   FK ON DELETE RESTRICT), `closedBy()` (belongsTo User via `closed_by`,
 *   FK ON DELETE SET NULL), `reopenedBy()` (belongsTo User via
 *   `reopened_by`, FK ON DELETE SET NULL).
 * - Aturan bisnis (workflow tutup buku / buka kembali, perhitungan saldo,
 *   konsistensi opening/closing balance) bukan tanggung jawab model —
 *   akan ditangani Service/Policy pada fase bisnis berikutnya.
 */
class CashPeriodClosing extends Model
{
    protected $table = 'cash_period_closings';

    protected $fillable = [
        'cash_account_id',
        'period_year',
        'period_month',
        'opening_balance',
        'total_income',
        'total_expense',
        'closing_balance',
        'status',
        'closed_by',
        'closed_at',
        'reopened_by',
        'reopened_at',
        'reopen_reason',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'period_year' => 'integer',
            'period_month' => 'integer',
            'opening_balance' => 'integer',
            'total_income' => 'integer',
            'total_expense' => 'integer',
            'closing_balance' => 'integer',
            'closed_at' => 'datetime',
            'reopened_at' => 'datetime',
        ];
    }

    public function cashAccount(): BelongsTo
    {
        return $this->belongsTo(CashAccount::class, 'cash_account_id');
    }

    public function closedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'closed_by');
    }

    public function reopenedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reopened_by');
    }
}
